<?php
/**
 * The owner's own AI server: Ollama, LM Studio, vLLM, llama.cpp or any other OpenAI-compatible one.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * 24/12/2026. The only engine whose address the owner writes, and the only one that may live on a private network: every
 * request goes to the saved address and nowhere else. No redirect is followed, only http and https, the addresses where
 * clouds keep the secrets of a server are refused (also behind a name: the name is resolved here and the connection is
 * held to what was checked), the answer has a size and a time limit. On a network of sites only a network administrator
 * sets it (can_manage()). What the server answers is never shown as it came, only its short error message.
 */
class OwnServerProvider extends OpenAiCompatProvider {

	const ID = 'ownai';

	/** Seconds a translation may take: a model on a normal computer is slow, more so the first time it is loaded. */
	const WAITS = array( 60, 120, 300 );

	const MAX_ANSWER = 2097152;
	const MAX_LIST   = 1048576;

	/** Characters in one request: many local models start with a small memory and cut what does not fit. */
	const REQUEST_CHARS = 2000;

	/** Names under which clouds serve the secrets of a server. */
	const METADATA = '/(^|\.)(metadata|instance-data)(\.|$)/';

	public function id(): string {
		return self::ID;
	}

	public function label(): string {
		return __( 'Your own AI server', 'translate-rocket' );
	}

	public function batch_size(): int {
		return 5;
	}

	/** Who may write the address: on a network of sites, only who runs the network. */
	public static function can_manage(): bool {
		return current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' );
	}

	/** The saved address, or '' when there is none or it is not allowed. */
	public function address(): string {
		return self::clean_address( (string) ( $this->config['address'] ?? '' ) )['url'];
	}

	public function is_configured(): bool {
		return '' !== $this->model() && '' !== $this->address();
	}

	/** Most of these servers have no key: the base class only wants it not to be empty. */
	protected function api_key(): string {
		$k = parent::api_key();
		return '' !== $k ? $k : 'none';
	}

	protected function base(): string {
		return $this->address();
	}

	protected function default_model(): string {
		return '';
	}

	protected function headers(): array {
		$k = parent::api_key();
		return '' !== $k ? array( 'Authorization' => 'Bearer ' . $k ) : array();
	}

	protected function model_ok( string $id ): bool {
		return ! preg_match( '/embed|rerank|whisper|\btts\b/i', $id );
	}

	/** Seconds to wait for a translation. */
	private function wait(): int {
		$w = (int) ( $this->config['wait'] ?? 0 );
		$w = in_array( $w, self::WAITS, true ) ? $w : self::WAITS[1];
		return $this->quick ? min( 90, $w ) : $w;
	}

	/**
	 * An address as the owner may write it («192.168.1.20:11434», «http://localhost:1234/v1/») made whole, or why not.
	 *
	 * @return array{url:string,error:string} error: '' | empty | address | forbidden
	 */
	public static function clean_address( string $raw ): array {
		$raw = trim( $raw );
		$no  = static function ( string $why ): array {
			return array( 'url' => '', 'error' => $why );
		};
		if ( '' === $raw ) {
			return $no( 'empty' );
		}
		if ( strlen( $raw ) > 300 || preg_match( '/[\s\\\\<>"\'@?#%]/', $raw ) ) {
			return $no( 'address' );
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $raw ) ) {
			$raw = 'http://' . $raw;
		}
		$p = wp_parse_url( $raw );
		if ( ! is_array( $p ) || empty( $p['host'] ) || ! in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || isset( $p['user'] ) ) {
			return $no( 'address' );
		}
		$host = rtrim( strtolower( trim( (string) $p['host'], '[]' ) ), '.' );
		$ip   = (bool) filter_var( $host, FILTER_VALIDATE_IP );
		// «2852039166» or «0xa9fea9fe» are addresses too, written to get past a check.
		if ( ! $ip && ( ! preg_match( '/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/', $host ) || preg_match( '/(^|\.)(0x[0-9a-f]*|\d+)$/', $host ) ) ) {
			return $no( 'address' );
		}
		if ( $ip ? self::ip_refused( $host ) : preg_match( self::METADATA, $host ) ) {
			return $no( 'forbidden' );
		}
		$port = (int) ( $p['port'] ?? 0 );
		$path = (string) preg_replace( '#/+(chat/completions|completions|models)?/*$#', '', '/' . trim( (string) ( $p['path'] ?? '' ), '/' ) );
		if ( ! preg_match( '#^(/[A-Za-z0-9._~-]+)*$#', $path ) || preg_match( '#/\.\.?(/|$)#', $path ) ) {
			return $no( 'address' );
		}
		if ( '' === $path || ( '/api' === $path && 11434 === $port ) ) {
			$path = '/v1'; // where Ollama, LM Studio, vLLM and llama.cpp answer
		}
		$url = strtolower( (string) $p['scheme'] ) . '://' . ( false !== strpos( $host, ':' ) ? '[' . $host . ']' : $host ) . ( $port > 0 ? ':' . $port : '' ) . $path;
		return array( 'url' => $url, 'error' => '' );
	}

	/**
	 * Addresses never asked: where clouds keep the secrets of a server, link-local, multicast, «any».
	 */
	public static function ip_refused( string $ip ): bool {
		$b = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $b ) {
			return true;
		}
		if ( 16 === strlen( $b ) ) {
			if ( inet_pton( '::1' ) === $b ) {
				return false;
			}
			$start = substr( $b, 0, 12 );
			// An IPv4 address inside an IPv6 one: mapped, compatible, NAT64, 6to4.
			if ( in_array( $start, array( str_repeat( "\0", 10 ) . "\xff\xff", str_repeat( "\0", 12 ), "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) ), true ) ) {
				return self::ip_refused( (string) inet_ntop( substr( $b, 12 ) ) );
			}
			if ( "\x20\x02" === substr( $b, 0, 2 ) ) {
				return self::ip_refused( (string) inet_ntop( substr( $b, 2, 4 ) ) );
			}
			return (bool) preg_match( '/^(fe[89ab]|ff|fd000ec2|fd2000ce)/', bin2hex( $b ) );
		}
		$o = array_values( unpack( 'C4', $b ) );
		return 0 === $o[0] || $o[0] >= 224 || ( 169 === $o[0] && 254 === $o[1] )
			|| in_array( $ip, array( '100.100.100.200', '192.0.0.192', '168.63.129.16' ), true );
	}

	/**
	 * The IP addresses behind a host name ([] = the name is not known here).
	 *
	 * @return string[]
	 */
	private static function resolve( string $host ): array {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$ips = gethostbynamel( $host );
		if ( empty( $ips ) && function_exists( 'dns_get_record' ) ) {
			$ips = array_column( (array) @dns_get_record( $host, DNS_AAAA ), 'ipv6' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a name that does not exist raises a warning
		}
		return array_values( array_filter( (array) $ips ) );
	}

	/**
	 * One request to the saved address.
	 *
	 * @param string                   $path '/models' or '/chat/completions'.
	 * @param array<string,mixed>|null $body Null = GET.
	 * @return array{code:int,data:array,raw:string,retry:int,error?:string}
	 */
	private function ask_server( string $path, ?array $body, int $timeout, int $max ): array {
		$out  = array( 'code' => 0, 'data' => array(), 'raw' => '', 'retry' => 0 );
		$fail = static function ( string $mark, string $words, bool $stop = true ) use ( &$out ): array {
			$http         = $out['code'] > 0 ? 'HTTP ' . $out['code'] . ': ' : '';
			$out['error'] = $http . '[own-' . $mark . ']' . ( '' !== $words ? ' ' . $words : '' ) . ( $stop ? ' [engine-stop]' : '' );
			return $out;
		};
		$base = self::clean_address( (string) ( $this->config['address'] ?? '' ) );
		if ( '' === $base['url'] ) {
			return $fail( 'forbidden' === $base['error'] ? 'forbidden' : 'address', '' );
		}
		$host = trim( (string) wp_parse_url( $base['url'], PHP_URL_HOST ), '[]' );
		$ips  = self::resolve( $host );
		if ( empty( $ips ) ) {
			return $fail( 'dns', '' );
		}
		foreach ( $ips as $ip ) {
			if ( self::ip_refused( $ip ) ) {
				return $fail( 'forbidden', '' );
			}
		}
		// The connection goes to the addresses just checked, not to what the name says a moment later.
		$pin = static function ( $handle, $args, $url ) use ( $base, $host, $ips ): void {
			if ( 0 !== strpos( (string) $url, $base['url'] ) || 'localhost' === $host || $host === $ips[0] ) {
				return;
			}
			$port = (int) wp_parse_url( $base['url'], PHP_URL_PORT );
			$port = $port > 0 ? $port : ( 0 === strpos( $base['url'], 'https:' ) ? 443 : 80 );
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $port . ':' . $ips[0] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- hook of the WordPress HTTP API
		};
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( $timeout + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
		}
		$args = array(
			'method'              => null === $body ? 'GET' : 'POST',
			'timeout'             => $timeout,
			'redirection'         => 0,
			'limit_response_size' => $max,
			'headers'             => array_merge( array( 'Accept' => 'application/json', 'User-Agent' => self::USER_AGENT ), $this->headers() ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
		$r = wp_remote_request( $base['url'] . $path, $args );
		remove_action( 'http_api_curl', $pin, PHP_INT_MAX );

		if ( is_wp_error( $r ) ) {
			$e = substr( wp_strip_all_tags( (string) $r->get_error_message() ), 0, 200 );
			if ( 'http_request_not_executed' === $r->get_error_code() ) {
				return $fail( 'wpblock', $e );
			}
			if ( preg_match( '/cURL error (35|51|58|60|77)\b|SSL|certificate/i', $e ) ) {
				return $fail( 'ssl', $e );
			}
			// Connected and then silent: the model is slow, and the job asks again with fewer sentences.
			if ( preg_match( '/timed out/i', $e ) && ! preg_match( '/connection time|failed to connect|resolving time/i', $e ) ) {
				return $fail( 'slow', $e, false );
			}
			// Not a slow answer: nobody is there. In other words than a timeout, which the job would retry smaller.
			return $fail( 'net', (string) preg_replace( array( '/cURL error 28/i', '/timed out/i' ), array( 'cURL 28', 'gave up' ), $e ) );
		}

		$raw          = (string) wp_remote_retrieve_body( $r );
		$data         = json_decode( $raw, true );
		$out['code']  = (int) wp_remote_retrieve_response_code( $r );
		$out['data']  = is_array( $data ) ? $data : array();
		$out['raw']   = $raw;
		$out['retry'] = (int) wp_remote_retrieve_header( $r, 'retry-after' );
		if ( $out['code'] >= 200 && $out['code'] < 300 ) {
			if ( strlen( $raw ) >= $max ) {
				return $fail( 'big', '', false );
			}
			if ( ! is_array( $data ) ) {
				// A web page is another program; anything else may be one answer gone wrong.
				return $fail( 'json', '', (bool) preg_match( '/^\s*</', $raw ) );
			}
			return $out;
		}
		$words = $out['data']['error'] ?? ( $out['data']['message'] ?? '' );
		$words = is_array( $words ) ? ( $words['message'] ?? '' ) : $words;
		$words = is_string( $words ) ? substr( trim( wp_strip_all_tags( $words ) ), 0, 200 ) : '';
		if ( $out['code'] >= 300 && $out['code'] < 400 ) {
			return $fail( 'redirect', '' );
		}
		if ( in_array( $out['code'], array( 401, 403 ), true ) ) {
			return $fail( 'key', $words );
		}
		if ( $out['code'] < 500 && preg_match( '/model/i', $words ) && preg_match( '/not found|does not exist|not loaded|no models? loaded|unknown|invalid/i', $words ) ) {
			return $fail( 'model', $words );
		}
		if ( in_array( $out['code'], array( 404, 405 ), true ) ) {
			return $fail( 'path', $words );
		}
		return $fail( 'http', $words, false );
	}

	protected function post_json( string $url, array $body, array $headers ): array {
		return $this->ask_server( '/chat/completions', $body, $this->wait(), self::MAX_ANSWER );
	}

	/**
	 * Models that «think» take minutes and may run out of room before the answer. Each server has its own switch; the
	 * servers that do not know them ignore them, the few that answer 400 are asked again without, and remembered.
	 */
	protected function extra( string $model ): array {
		return get_transient( $this->plain_key() ) ? array() : array( 'reasoning_effort' => 'none', 'chat_template_kwargs' => array( 'enable_thinking' => false ) );
	}

	private function plain_key(): string {
		return 'trrocket_own_' . substr( md5( $this->address() . '|' . $this->model() ), 0, 12 );
	}

	/** No second try by itself: a slow computer still busy with the first request would get slower. */
	protected function post_patient( string $url, array $body, array $headers ): array {
		$r = $this->post_json( $url, $body, $headers );
		if ( in_array( $r['code'], array( 400, 422 ), true ) && isset( $body['reasoning_effort'] ) && false === strpos( (string) ( $r['error'] ?? '' ), '[own-model]' ) ) {
			unset( $body['reasoning_effort'], $body['chat_template_kwargs'] );
			$r = $this->post_json( $url, $body, $headers );
			if ( ! isset( $r['error'] ) ) {
				set_transient( $this->plain_key(), 1, WEEK_IN_SECONDS );
			}
		}
		return $r;
	}

	/** An answer without text: what the server sent is not repeated, it may be anything. */
	protected function unreadable( string $raw ): string {
		return $this->label() . ': HTTP 200, unreadable answer: [own-empty]';
	}

	/** The models the server has now. */
	public function list_models(): array {
		return $this->look()['models'];
	}

	/**
	 * Ask the server for its models.
	 *
	 * @return array{models:string[],error:string}
	 */
	public function look(): array {
		$this->models_error = '';
		$this->models_raw   = '';
		$r                  = $this->ask_server( '/models', null, 15, self::MAX_LIST );
		if ( ! isset( $r['error'] ) && ! is_array( $r['data']['data'] ?? null ) && 'list' !== ( $r['data']['object'] ?? '' ) ) {
			// JSON, but not a list of models: another program answers there. (Ollama without models says «data: null».)
			$r['error'] = 'HTTP ' . $r['code'] . ': [own-json]';
		}
		if ( isset( $r['error'] ) ) {
			$this->models_error = $r['code'] > 0 ? 'http-' . $r['code'] : 'net';
			$this->models_raw   = $r['error'];
			return array( 'models' => array(), 'error' => $r['error'] );
		}
		$out = array();
		foreach ( (array) ( $r['data']['data'] ?? array() ) as $m ) {
			$id = is_array( $m ) && is_string( $m['id'] ?? null ) ? trim( $m['id'] ) : '';
			if ( '' !== $id && strlen( $id ) <= 200 && sanitize_text_field( $id ) === $id && $this->model_ok( $id ) ) {
				$out[] = $id;
			}
		}
		$out = array_slice( array_values( array_unique( $out ) ), 0, 200 );
		sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return array( 'models' => $out, 'error' => '' );
	}

	/** Texts and key would cross the Internet without encryption. */
	public function in_the_clear(): bool {
		$u = $this->address();
		if ( 0 !== strpos( $u, 'http://' ) ) {
			return false;
		}
		foreach ( self::resolve( trim( (string) wp_parse_url( $u, PHP_URL_HOST ), '[]' ) ) as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What went wrong, in plain words, or '' when the error is not one of this engine.
	 *
	 * @param string $raw The error as this class reports it.
	 */
	public static function plain( string $raw ): string {
		if ( ! preg_match( '/\[own-([a-z]+)\]/', $raw, $m ) ) {
			return '';
		}
		switch ( $m[1] ) {
			case 'address':
				return __( 'The address is not right. Write it like this: http://192.168.1.20:11434/v1 — http or https, no user name, no question mark.', 'translate-rocket' );
			case 'forbidden':
				return __( 'This address is not allowed: it is one of those where cloud servers keep their own secrets, or not the address of a computer. For this same machine write localhost.', 'translate-rocket' );
			case 'dns':
				return __( 'Your website does not know this computer name. Write its IP address instead, for example 192.168.1.20.', 'translate-rocket' );
			case 'wpblock':
				return __( 'This WordPress does not allow requests to other addresses (WP_HTTP_BLOCK_EXTERNAL in wp-config.php). Add the server to WP_ACCESSIBLE_HOSTS.', 'translate-rocket' );
			case 'ssl':
				return __( 'The secure connection failed: the certificate of the server is not valid for your website. On your own network you can use http instead of https.', 'translate-rocket' );
			case 'net':
				return __( 'Your website cannot reach this server. Check that the AI program is running and that its server is switched on, that the address and the port are right, and that no firewall is in between. If your website is at a hosting company, it cannot see a computer at your home or office without extra setup: see the guide.', 'translate-rocket' );
			case 'slow':
				return __( 'The server is there, but the model did not finish in time. The next request will be smaller. You can also choose a longer wait, or a smaller model.', 'translate-rocket' );
			case 'redirect':
				return __( 'This address sends to another one, and TranslateRocket does not follow it. Write the final address of the server.', 'translate-rocket' );
			case 'key':
				return __( 'The server asks for a key, or refuses this one. Write the key you set when you started the server.', 'translate-rocket' );
			case 'model':
				return __( 'The server does not have this model. Press «Test the connection» and choose one from its list.', 'translate-rocket' );
			case 'path':
				return __( 'Something answers at this address, but not where an AI server should. The address usually ends with /v1.', 'translate-rocket' );
			case 'json':
				return __( 'Something answers at this address, but it is not an AI server of the expected type (OpenAI-compatible). Check the address and the port.', 'translate-rocket' );
			case 'empty':
				return __( 'The server answered without a translation. Some models only «think» and never get to the answer: choose another model, or a longer wait.', 'translate-rocket' );
			case 'big':
				return __( 'The answer of the server was far too long and was dropped.', 'translate-rocket' );
			default:
				return __( 'The AI server answered with an error. Look at the window of the AI program: it says why. Often the model is too large for the memory of that computer.', 'translate-rocket' );
		}
	}
}
