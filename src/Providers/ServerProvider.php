<?php
/**
 * «TranslateRocket server»: the translations come from another WordPress site.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * 5/12/2026 (Federico: «un menu proprio per le agenzie… nel plugin normale spiegare esattamente questa funzione»).
 * An agency runs TranslateRocket Premium on its own WordPress site and gives each client a connection code. The
 * client pastes the code here: the sentences go to the agency's site, which translates them with its own engines
 * and sends them back. The translated pages stay on this site, with their own addresses.
 *
 * The code is a small piece of JSON, {"v":1,"server":"https://…","key":"…","secret":"…"}, kept where the other
 * engines keep their key. Every request is signed with the secret (HMAC-SHA256): the secret itself is never sent.
 * Nothing goes to translaterocket.com.
 */
class ServerProvider extends AbstractProvider {

	const ID = 'trrserver';

	/**
	 * What one request may carry (the server takes up to 100 texts and 60,000 characters).
	 */
	const MAX_TEXTS = 50;
	const MAX_CHARS = 60000;
	const MAX_KEEP  = 200;

	const ROUTE = '/trrprem/v1/hub/';

	/**
	 * The longest wait between two tries while the server stays busy.
	 */
	const MAX_WAIT = 600;

	/**
	 * Set when the server said «busy» during this request: the time to come back. For the screen that is translating.
	 *
	 * @var int
	 */
	public static $busy_until = 0;

	/**
	 * Connections whose month is used up, as the server said during this request.
	 *
	 * @var array<string,bool>
	 */
	private static $no_quota = array();

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return 'TranslateRocket server';
	}

	public function batch_size(): int {
		return self::MAX_TEXTS;
	}

	public function is_configured(): bool {
		return array() !== self::parse( $this->api_key() );
	}

	/**
	 * The pasted connection code, checked: server (https address without a trailing slash), key, secret.
	 * An empty array when it is not a code we can use.
	 *
	 * @return array{server:string,key:string,secret:string}|array{}
	 */
	public static function parse( string $raw ): array {
		$raw = trim( $raw );
		if ( '' === $raw || '{' !== $raw[0] ) {
			return array();
		}
		$d = json_decode( $raw, true );
		if ( ! is_array( $d ) || 1 !== (int) ( $d['v'] ?? 0 ) ) {
			return array();
		}
		$server = untrailingslashit( trim( (string) ( $d['server'] ?? '' ) ) );
		$key    = strtolower( trim( (string) ( $d['key'] ?? '' ) ) );
		$secret = strtolower( trim( (string) ( $d['secret'] ?? '' ) ) );
		$u      = wp_parse_url( $server );
		if ( ! is_array( $u ) || 'https' !== strtolower( (string) ( $u['scheme'] ?? '' ) ) || empty( $u['host'] )
			|| isset( $u['user'] ) || isset( $u['pass'] ) || isset( $u['query'] ) || isset( $u['fragment'] ) ) {
			/**
			 * A server without https, for a test site on the same machine. Never on a real site: the sentences
			 * would travel in clear.
			 *
			 * @param bool   $allow  False.
			 * @param string $server The address in the code.
			 */
			if ( ! is_array( $u ) || empty( $u['host'] ) || 'http' !== strtolower( (string) ( $u['scheme'] ?? '' ) ) || ! apply_filters( 'trrocket_server_allow_http', false, $server ) ) {
				return array();
			}
		}
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) || ! preg_match( '/^[a-f0-9]{64}$/', $secret ) ) {
			return array();
		}
		return array( 'server' => $server, 'key' => $key, 'secret' => $secret );
	}

	/**
	 * The headers that sign one request: the time, the method, the REST path and the exact body.
	 *
	 * @param array{server:string,key:string,secret:string} $c      The connection.
	 * @param string                                        $method GET or POST.
	 * @param string                                        $path   REST path, e.g. /trrprem/v1/hub/translate.
	 * @param string                                        $body   The body as sent ('' for GET).
	 * @return array<string,string>
	 */
	public static function signed( array $c, string $method, string $path, string $body ): array {
		$time = (string) time();
		return array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
			'X-TRR-Key'    => $c['key'],
			'X-TRR-Time'   => $time,
			'X-TRR-Sign'   => hash_hmac( 'sha256', $time . "\n" . $method . "\n" . $path . "\n" . $body, $c['secret'] ),
		);
	}

	/**
	 * This site as the server knows it: scheme and host of the home address.
	 */
	public static function site(): string {
		$u = wp_parse_url( home_url() );
		if ( ! is_array( $u ) || empty( $u['host'] ) ) {
			return '';
		}
		return ( isset( $u['scheme'] ) ? strtolower( (string) $u['scheme'] ) : 'https' ) . '://' . strtolower( (string) $u['host'] ) . ( isset( $u['port'] ) ? ':' . (int) $u['port'] : '' );
	}

	public function translate( array $texts, string $source, string $target ): TranslationResult {
		$texts = array_values( array_map( 'strval', $texts ) );
		if ( empty( $texts ) ) {
			return TranslationResult::ok( array() );
		}
		$c = self::parse( $this->api_key() );
		if ( array() === $c ) {
			return TranslationResult::fail( 'TranslateRocket server: the connection code is missing or not valid.' );
		}

		$id = md5( $c['server'] . '|' . $c['key'] );
		if ( isset( self::$no_quota[ $id ] ) ) {
			return TranslationResult::fail( self::QUOTA );
		}
		// 5/12/2026 (Federico: a busy server is not an error — the site waits and goes on by itself). While the server
		// asked to wait it is not asked again: the sentences stay to translate and the cron comes back (ServerQueue).
		// The «Test» button always asks.
		if ( ! $this->quick && false !== \TranslateRocket\Persistent::get( 'server_wait_' . $id ) ) {
			$until            = \TranslateRocket\Persistent::until( 'server_wait_' . $id );
			self::$busy_until = max( self::$busy_until, $until );
			\TranslateRocket\ServerQueue::later( max( 5, $until - time() ) );
			return TranslationResult::rest( self::busy_words( $until ), $until );
		}

		// The server translates only from the same source language and into the languages it has itself: asking for
		// another one would be refused sentence after sentence. What it offers is asked once and kept for a while.
		$no = $this->not_offered( $source, $target );
		if ( '' !== $no ) {
			return TranslationResult::fail( 'TranslateRocket server: ' . $no );
		}

		// One request never carries more than the server takes: the texts are sent in pieces, in order.
		$pieces = array();
		$piece  = array();
		$chars  = 0;
		foreach ( $texts as $text ) {
			$len = mb_strlen( $text );
			if ( $len > self::MAX_CHARS ) {
				return TranslationResult::fail( 'TranslateRocket server: a text is longer than ' . self::MAX_CHARS . ' characters.' );
			}
			if ( ! empty( $piece ) && ( count( $piece ) >= self::MAX_TEXTS || $chars + $len > self::MAX_CHARS ) ) {
				$pieces[] = $piece;
				$piece    = array();
				$chars    = 0;
			}
			$piece[] = $text;
			$chars  += $len;
		}
		$pieces[] = $piece;

		$out  = array();
		$got  = 0;
		$stop = null; // the answer that stopped the work before the last piece (busy, quota, an error)
		foreach ( $pieces as $piece ) {
			if ( null !== $stop || self::$busy_until > time() || isset( self::$no_quota[ $id ] ) ) {
				// Nothing more is asked in this round: these sentences stay to translate.
				$out = array_merge( $out, array_fill( 0, count( $piece ), '' ) );
				continue;
			}
			$r = $this->ask( $c, $piece, $source, $target );
			if ( ! $r->success ) {
				$stop = $r;
				$out  = array_merge( $out, array_fill( 0, count( $piece ), '' ) );
				continue;
			}
			$out  = array_merge( $out, $r->translations );
			$got += count( array_filter( $r->translations, static function ( $t ) { return '' !== trim( (string) $t ); } ) );
		}
		if ( 0 === $got ) {
			if ( null !== $stop ) {
				return $stop;
			}
			return isset( self::$no_quota[ $id ] ) ? TranslationResult::fail( self::QUOTA ) : TranslationResult::fail( 'TranslateRocket server: no translation came back.' );
		}
		// What arrived is kept; an empty place is a sentence still to translate.
		return TranslationResult::ok( $out );
	}

	const QUOTA = 'TranslateRocket server: HTTP 402 quota: the characters for this month are used up (quota)';

	/**
	 * What the owner reads while the server is busy.
	 */
	private static function busy_words( int $until ): string {
		return 'TranslateRocket server: the server is busy. Nothing is lost: the translation goes on by itself' . ( $until > time() ? ' after ' . wp_date( 'H:i:s', $until ) : '' ) . ', also with this page closed.';
	}

	/**
	 * The server asked to wait (or did not answer): no request until then, each time a little longer while it lasts,
	 * and the cron is told to come back.
	 *
	 * @param string $id    Connection id.
	 * @param int    $retry Seconds the server asked for (0 = it did not say).
	 * @param bool   $moved Something did arrive: the wait starts short again.
	 * @return int Unix time of the next try.
	 */
	private function wait( string $id, int $retry, bool $moved ): int {
		$step = $moved ? 0 : (int) \TranslateRocket\Persistent::get( 'server_step_' . $id );
		$wait = (int) min( self::MAX_WAIT, max( 5, $retry > 0 ? $retry : 30 ) * pow( 2, min( 6, $step ) ) );
		\TranslateRocket\Persistent::set( 'server_step_' . $id, $step + 1, $wait + HOUR_IN_SECONDS );
		if ( ! $this->quick ) {
			\TranslateRocket\Persistent::set( 'server_wait_' . $id, 1, $wait );
			\TranslateRocket\ServerQueue::later( $wait );
		}
		self::$busy_until = time() + $wait;
		return self::$busy_until;
	}

	/**
	 * Why the server cannot do this pair of languages, in plain words; '' when it can, or when it did not say.
	 */
	public function not_offered( string $source, string $target ): string {
		$c = self::parse( $this->api_key() );
		if ( array() === $c ) {
			return '';
		}
		$tk  = 'trrocket_server_langs_' . md5( $c['server'] . '|' . $c['key'] );
		$has = get_transient( $tk );
		if ( ! is_array( $has ) || ! isset( $has['source'], $has['langs'] ) ) {
			$chi = $this->ping();
			if ( ! $chi['ok'] ) {
				return ''; // the request itself will say what is wrong
			}
			$has = array( 'source' => $chi['source'], 'langs' => $chi['langs'] );
			set_transient( $tk, $has, 15 * MINUTE_IN_SECONDS );
		}
		$source = strtolower( $source );
		$target = strtolower( $target );
		if ( ! empty( $has['source'] ) && ! in_array( $source, (array) $has['source'], true ) ) {
			return 'the server translates from ' . implode( ', ', (array) $has['source'] ) . ', and this site is written in ' . $source . '.';
		}
		if ( ! empty( $has['langs'] ) && ! in_array( $target, (array) $has['langs'], true ) ) {
			return 'the server does not offer ' . $target . ' (it offers ' . implode( ', ', (array) $has['langs'] ) . ').';
		}
		return '';
	}

	/**
	 * One signed request with at most MAX_TEXTS texts.
	 *
	 * @param array{server:string,key:string,secret:string} $c     The connection.
	 * @param string[]                                      $texts Texts, as they are (HTML and numbered placeholders included).
	 */
	private function ask( array $c, array $texts, string $source, string $target ): TranslationResult {
		$data = array(
			'site'   => self::site(),
			'source' => strtolower( $source ),
			'target' => strtolower( $target ),
			'texts'  => $texts,
		);
		// The names this site protects («Words & phrases», its own name): the server does not know them.
		$keep = array_slice( KeepTerms::in( $texts ), 0, self::MAX_KEEP );
		if ( ! empty( $keep ) ) {
			$data['keep'] = array_values( $keep );
		}
		$body = wp_json_encode( $data );
		if ( ! is_string( $body ) ) {
			return TranslationResult::fail( 'TranslateRocket server: the texts could not be prepared.' );
		}
		$path = self::ROUTE . 'translate';
		$id   = md5( $c['server'] . '|' . $c['key'] );
		// One request, no quick second tries: a server that is busy is left alone until the time it gave.
		$resp = wp_remote_post(
			$c['server'] . '/wp-json' . $path,
			array(
				'headers' => self::signed( $c, 'POST', $path, $body ),
				'body'    => $body,
				'timeout' => $this->quick ? 25 : 45,
			)
		);
		if ( is_wp_error( $resp ) ) {
			// The network is down or the server did not answer in time: wait, not an error.
			return TranslationResult::rest( self::busy_words( 0 ), $this->wait( $id, 0, false ) );
		}
		$code  = (int) wp_remote_retrieve_response_code( $resp );
		$raw   = (string) wp_remote_retrieve_body( $resp );
		$after = (int) wp_remote_retrieve_header( $resp, 'retry-after' );
		if ( in_array( $code, array( 429, 502, 503, 504 ), true ) ) {
			$until = $this->wait( $id, $after, false );
			return TranslationResult::rest( self::busy_words( $until ), $until );
		}
		if ( $code < 200 || $code >= 300 ) {
			return TranslationResult::fail( 'TranslateRocket server: ' . self::plain( 'HTTP ' . $code . ': ' . substr( $raw, 0, 300 ) ) );
		}
		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) || ! isset( $json['translations'] ) || ! is_array( $json['translations'] ) ) {
			return TranslationResult::fail( $this->unreadable( $raw ) );
		}
		$got = array_values( $json['translations'] );
		if ( count( $got ) !== count( $texts ) ) {
			return TranslationResult::fail( 'TranslateRocket server: item count mismatch.' );
		}
		$out  = array();
		$some = 0;
		foreach ( $got as $t ) {
			// null = no translation for this one (yet): it stays to translate.
			$t = is_string( $t ) ? $t : '';
			if ( '' !== trim( $t ) ) {
				++$some;
			}
			$out[] = $t;
		}
		if ( ! empty( $json['quota'] ) ) {
			// The month is used up: what is missing will not arrive. A real stop, shown as such.
			self::$no_quota[ $id ] = true;
			return $some > 0 ? TranslationResult::ok( $out ) : TranslationResult::fail( self::QUOTA );
		}
		if ( (int) ( $json['pending'] ?? 0 ) > 0 ) {
			// The server is working on the rest: come back when it said. What it already had is kept.
			$until = $this->wait( $id, max( $after, (int) ( $json['retry'] ?? 0 ) ), $some > 0 );
			return $some > 0 ? TranslationResult::ok( $out ) : TranslationResult::rest( self::busy_words( $until ), $until );
		}
		// A full answer: the next wait, if ever, starts short again.
		\TranslateRocket\Persistent::delete( 'server_step_' . $id );
		if ( 0 === $some ) {
			return TranslationResult::fail( 'TranslateRocket server: no translation came back.' );
		}
		return TranslationResult::ok( $out );
	}

	/**
	 * «HTTP 402: {"code":"quota",…}» with the reason next to it. The status stays in the text: it is what tells the
	 * translation to leave this engine for the rest of the run and go on with the next one.
	 */
	private static function plain( string $error ): string {
		if ( ! preg_match( '/^HTTP (\d{3}): (.*)$/s', $error, $m ) ) {
			return $error;
		}
		if ( '404' === $m[1] ) {
			// The server registers its door only with an active licence: no door is a closed door (forbidden).
			return 'HTTP 404 (forbidden): the server does not answer at this address. TranslateRocket Premium may be off there, or its licence has expired.';
		}
		$j    = json_decode( $m[2], true );
		$code = is_array( $j ) ? sanitize_key( (string) ( $j['code'] ?? '' ) ) : '';
		$why  = array(
			'bad_sign'    => 'the connection code was not accepted, or the clock of this site is wrong',
			'off'         => 'this site is paused on the server, or the server\'s licence has expired',
			'site'        => 'the code belongs to another site address',
			'quota'       => 'the characters for this month are used up (quota)',
			'slow'        => 'too many requests, try again in a moment',
			'bad_request' => 'the server did not accept the request',
		);
		return 'HTTP ' . $m[1] . ( isset( $why[ $code ] ) ? ' ' . $code . ': ' . $why[ $code ] : ': ' . substr( trim( wp_strip_all_tags( $m[2] ) ), 0, 200 ) );
	}

	/**
	 * Ask the server who it is and what is left: for the line under the «Test» button.
	 *
	 * @return array{ok:bool,name:string,source:string[],langs:string[],left:int,error:string}
	 */
	public function ping(): array {
		$out = array( 'ok' => false, 'name' => '', 'source' => array(), 'langs' => array(), 'left' => -1, 'error' => '' );
		$c   = self::parse( $this->api_key() );
		if ( array() === $c ) {
			$out['error'] = 'no-code';
			return $out;
		}
		$path = self::ROUTE . 'ping';
		$r    = $this->get( $c['server'] . '/wp-json' . $path, self::signed( $c, 'GET', $path, '' ), 15 );
		if ( isset( $r['error'] ) ) {
			$out['error'] = (string) $r['error'];
			return $out;
		}
		$j = json_decode( (string) ( $r['body'] ?? '' ), true );
		if ( ! is_array( $j ) || empty( $j['ok'] ) ) {
			$out['error'] = 'unreadable';
			return $out;
		}
		$out['ok']    = true;
		$out['name']  = sanitize_text_field( (string) ( $j['name'] ?? '' ) );
		$out['source'] = array_values( array_filter( array_map( 'sanitize_key', (array) ( $j['source'] ?? array() ) ) ) );
		$out['langs'] = array_values( array_filter( array_map( 'sanitize_key', (array) ( $j['langs'] ?? array() ) ) ) );
		$out['left']  = isset( $j['left'] ) ? (int) $j['left'] : -1;
		return $out;
	}
}
