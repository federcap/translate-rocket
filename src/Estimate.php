<?php
/**
 * How long the free engine alone takes for the languages chosen — said before, where the languages are chosen.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Providers\MyMemoryProvider;
use TranslateRocket\Providers\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * 9/12/2026 (uninstall survey: a Romanian site, 7 languages, 1,561 sentences, no key and no engine chosen — 35 sentences
 * translated in 5 days out of about 11,000, the owner still saw the site in Romanian and left). Without a key the engine
 * is MyMemory: about 5,000 characters a day for the whole server address (50,000 with the owner's e-mail). 7 languages ×
 * 1,561 sentences is more than four months of that, and nobody said so when the 7 languages were ticked.
 *
 * So the plugin does the sum before the owner does the waiting: an honest estimate where the languages are chosen (the
 * wizard, the Languages screen, the «Translate my site» card) with the free ways out next to it. Nothing here changes
 * what the free engine does or its limits: it only reads them.
 */
class Estimate {

	/** Up to this many days nothing is said: «it finishes by tomorrow or the day after» is not a problem to announce. */
	const WARN_DAYS = 2;

	/** Pages not read yet (no numbers): from this many languages the owner is told the free engine is shared by all. */
	const UNREAD_LANGS = 3;

	/** Sentences measured for the average length: the newest ones, by primary key — cheap on a site of any size. */
	const SAMPLE = 2000;

	/**
	 * Where the average length is kept (not autoloaded). Named like the other kept counts («trrocket_cn…») on purpose:
	 * uninstall.php already deletes everything that starts so.
	 */
	const AVG = 'trrocket_cn_avg_chars';

	/**
	 * Days the free engine alone needs. Pure: no database, no settings.
	 *
	 * @param int $chars Characters still to translate, all languages together.
	 * @param int $daily Characters the free engine does in a day.
	 */
	public static function days( int $chars, int $daily ): int {
		if ( $chars <= 0 ) {
			return 0;
		}
		return (int) ceil( $chars / max( 1, $daily ) );
	}

	/**
	 * The days in honest words: «about 5 days», «about 3 weeks», «more than 4 months», «more than a year». Never a date,
	 * never a promise: the free engine's day is shared with the other sites on the same server address.
	 *
	 * @param int $days Days, as days() gives them.
	 */
	public static function phrase( int $days ): string {
		if ( $days <= 0 ) {
			return '';
		}
		if ( $days < 14 ) {
			/* translators: %s: number of days. */
			return sprintf( _n( 'about %s day', 'about %s days', $days, 'translate-rocket' ), number_format_i18n( $days ) );
		}
		if ( $days < 60 ) {
			$w = (int) round( $days / 7 );
			/* translators: %s: number of weeks. */
			return sprintf( _n( 'about %s week', 'about %s weeks', $w, 'translate-rocket' ), number_format_i18n( $w ) );
		}
		if ( $days < 360 ) {
			// rounded down and said as «more than»: 4.4 months is «more than 4 months», not «about 4»
			$m = (int) floor( $days / 30 );
			/* translators: %s: number of months. */
			return sprintf( _n( 'more than %s month', 'more than %s months', $m, 'translate-rocket' ), number_format_i18n( $m ) );
		}
		return __( 'more than a year', 'translate-rocket' );
	}

	/**
	 * The whole answer for one choice of languages. Pure: everything it needs is handed in.
	 *
	 * state: 'key' (an engine with a key works: nothing to say), 'none' (no language), 'unread' (the pages were not read
	 * yet: no number is invented), 'small' (done in WARN_DAYS or less), 'slow' (to be said).
	 *
	 * @param array<string,mixed> $in languages (int), chars (int, still to translate, all languages together), daily
	 *                                (int, characters a day), key (bool, an engine with a key is active), read (bool,
	 *                                the site's sentences are known).
	 * @return array{state:string,warn:bool,days:int,phrase:string}
	 */
	public static function calc( array $in ): array {
		$langs = max( 0, (int) ( $in['languages'] ?? 0 ) );
		$out   = array(
			'state'  => 'none',
			'warn'   => false,
			'days'   => 0,
			'phrase' => '',
		);
		if ( ! empty( $in['key'] ) ) {
			$out['state'] = 'key';
			return $out;
		}
		if ( 0 === $langs ) {
			return $out;
		}
		if ( empty( $in['read'] ) ) {
			$out['state'] = 'unread';
			$out['warn']  = $langs >= self::UNREAD_LANGS;
			return $out;
		}
		$out['days']   = self::days( (int) ( $in['chars'] ?? 0 ), (int) ( $in['daily'] ?? MyMemoryProvider::LIMIT ) );
		$out['phrase'] = self::phrase( $out['days'] );
		$out['warn']   = $out['days'] > self::WARN_DAYS;
		$out['state']  = $out['warn'] ? 'slow' : 'small';
		return $out;
	}

	/**
	 * Characters a day the free engine really allows on this site: the same sum as MyMemoryProvider::used_up(), filter
	 * included, so the estimate and the engine can never disagree.
	 *
	 * @param bool|null $email With the owner's e-mail (true), without (false), as it is set now (null).
	 */
	public static function daily( ?bool $email = null ): int {
		if ( null === $email ) {
			$email = '' !== MyMemoryProvider::email();
		}
		return max( 1, (int) apply_filters( 'trrocket_mymemory_limit', $email ? MyMemoryProvider::LIMIT_EMAIL : MyMemoryProvider::LIMIT ) );
	}

	/**
	 * Average length of a sentence of this site, in characters (what MyMemory counts). 0 when nothing was read yet.
	 *
	 * The strings table has no length column and no index on one, and SUM(CHAR_LENGTH()) over a LONGTEXT column of
	 * 100,000 rows is a slow scan on every screen. The newest SAMPLE sentences by primary key are read instead, and the
	 * answer is kept until a day has passed or the site has grown or shrunk by a tenth.
	 */
	public static function avg_chars(): float {
		global $wpdb;
		$n = Strings::total_sources();
		if ( $n <= 0 ) {
			return 0.0;
		}
		$k = get_option( self::AVG );
		if ( is_array( $k ) && isset( $k['v'], $k['n'], $k['at'] ) && ( time() - (int) $k['at'] ) < DAY_IN_SECONDS && abs( $n - (int) $k['n'] ) * 10 <= (int) $k['n'] ) {
			return (float) $k['v'];
		}
		$st = Database::strings_table();
		$v  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(CHAR_LENGTH(x.original)) FROM ( SELECT original FROM {$st} WHERE type <> 'image' ORDER BY id DESC LIMIT %d ) x", self::SAMPLE ) ); // phpcs:ignore WordPress.DB
		update_option(
			self::AVG,
			array(
				'v'  => round( $v, 1 ),
				'n'  => $n,
				'at' => time(),
			),
			false
		);
		return round( $v, 1 );
	}

	/**
	 * The numbers of this site now: real ones from the strings table, or «not read yet».
	 *
	 * @param bool $fresh Counted again in this request (the test bench changes the settings between two questions).
	 * @return array{key:bool,read:bool,sentences:int,avg:float,missing:array<string,int>,saved:string[],source:string,dailyNo:int,dailyMail:int,mail:bool}
	 */
	public static function site( bool $fresh = false ): array {
		static $memo = null; // the Languages screen prints two boxes in one request
		if ( null !== $memo && ! $fresh ) {
			return $memo;
		}
		$s       = Settings::get();
		$source  = (string) ( $s['source_language'] ?? 'en' );
		$saved   = array();
		$missing = array();
		foreach ( (array) ( $s['target_languages'] ?? array() ) as $l ) {
			$l = (string) $l;
			if ( '' !== $l && $l !== $source ) {
				$saved[] = $l;
			}
		}
		$sentences = Strings::detected_count();
		if ( $sentences > 0 ) {
			foreach ( $saved as $l ) {
				$missing[ $l ] = Strings::untranslated_count( $l, true );
			}
		}
		$memo = array(
			// Registry::active() is null only when no engine with a key (the owner's, or one added by another plugin) can
			// work: then, and only then, MyMemory and the browser are all there is.
			'key'       => null !== Registry::active(),
			'read'      => $sentences > 0,
			'sentences' => $sentences,
			'avg'       => $sentences > 0 ? self::avg_chars() : 0.0,
			'missing'   => $missing,
			'saved'     => $saved,
			'source'    => $source,
			'dailyNo'   => self::daily( false ),
			'dailyMail' => self::daily( true ),
			'mail'      => '' !== MyMemoryProvider::email(),
		);
		return $memo;
	}

	/**
	 * The estimate for the languages saved now (the test bench and WP-CLI ask this; the screens do the same sum in
	 * assets/js/estimate.js, live, for the languages ticked).
	 *
	 * @param bool $fresh Counted again in this request.
	 * @return array{state:string,warn:bool,days:int,phrase:string}
	 */
	public static function now( bool $fresh = false ): array {
		$d     = self::site( $fresh );
		$chars = 0;
		foreach ( $d['missing'] as $m ) {
			$chars += (int) round( $m * $d['avg'] );
		}
		return self::calc(
			array(
				'languages' => count( $d['saved'] ),
				'chars'     => $chars,
				'daily'     => $d['mail'] ? $d['dailyMail'] : $d['dailyNo'],
				'key'       => $d['key'],
				'read'      => $d['read'],
			)
		);
	}

	/**
	 * The box, printed hidden: assets/js/estimate.js fills and shows it — it is the one that knows which languages are
	 * ticked right now and whether this browser translates them by itself (then MyMemory is not what will work).
	 * Calm on purpose (blue, not red, nothing blocked): the owner may well want 7 languages and wait.
	 *
	 * @param string $where wizard|languages|oneclick.
	 */
	public static function box( string $where ): void {
		$where = in_array( $where, array( 'wizard', 'languages', 'oneclick' ), true ) ? $where : 'languages';
		$d     = self::site();
		if ( $d['key'] ) {
			return; // an engine with a key translates: nothing to say, nothing loaded
		}
		$ai     = admin_url( 'admin.php?page=translate-rocket-ai' );
		$detail = sprintf(
			/* translators: %s: number of characters, e.g. 5,000. */
			__( 'Without a key the free engine (MyMemory) translates about %s characters a day for the whole site, all languages together: many languages or many pages take long. Faster and still free: start with 1–2 languages, or add a free AI key (Groq, DeepL API Free or Google) in AI Translation. The time is an estimate from the sentences read on your pages so far, for what is still to translate — not a promise.', 'translate-rocket' ),
			number_format_i18n( $d['mail'] ? $d['dailyMail'] : $d['dailyNo'] )
		);
		?>
		<div class="trr-estimate trr-estimate-<?php echo esc_attr( $where ); ?>" id="trr-estimate-<?php echo esc_attr( $where ); ?>" data-trr-estimate="<?php echo esc_attr( $where ); ?>" data-trr-state="" role="status" aria-live="polite" hidden>
			<p class="trr-estimate-line"><span class="trr-estimate-ico" aria-hidden="true">⏳</span> <strong class="trr-estimate-head"></strong> <?php \TranslateRocket\Admin\Admin::info_static( $detail ); ?></p>
			<?php // Simple view: one line and one button, the rest behind the ⓘ. Advanced: the ways, one by one. ?>
			<p class="trr-estimate-simple"><a class="button trr-estimate-key" href="<?php echo esc_url( $ai ); ?>"<?php echo 'languages' === $where ? ' target="_blank" rel="noopener"' : ''; ?>><?php esc_html_e( 'Get a free Groq key: 2 minutes, no card', 'translate-rocket' ); ?></a></p>
			<div class="trr-estimate-ways trr-adv">
				<p class="trr-estimate-lead"><?php esc_html_e( 'Faster, still free:', 'translate-rocket' ); ?></p>
				<ol>
					<li class="trr-estimate-way-few"><?php esc_html_e( 'Start with 1–2 languages and add the others later.', 'translate-rocket' ); ?></li>
					<li class="trr-estimate-way-key"><?php esc_html_e( 'Add a free AI key (Groq, DeepL API Free or Google): it translates many sentences at once.', 'translate-rocket' ); ?> <a class="button button-small trr-estimate-key" href="<?php echo esc_url( $ai ); ?>"<?php echo 'languages' === $where ? ' target="_blank" rel="noopener"' : ''; ?>><?php esc_html_e( 'Get a free Groq key: 2 minutes, no card', 'translate-rocket' ); ?></a></li>
					<li class="trr-estimate-way-browser" hidden><?php esc_html_e( 'Open this page in Chrome or Edge on a computer: the browser translates there, free, with no daily limit.', 'translate-rocket' ); ?></li>
				</ol>
			</div>
			<?php if ( \TranslateRocket\Admin\PremiumNote::shown() ) : ?>
				<p class="trr-estimate-prem"><?php esc_html_e( 'Want it done for you? TranslateRocket Premium has an AI hosted in Europe with no key, double-checked translation, and keeps the site translated by itself.', 'translate-rocket' ); ?> <?php echo \TranslateRocket\Admin\PremiumNote::trial( 'button button-small', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in trial() ?></p>
			<?php endif; ?>
		</div>
		<?php
		self::script( $d );
	}

	/**
	 * estimate.js and its numbers, once a page (the Languages screen prints two boxes: the card and the list).
	 *
	 * @param array<string,mixed> $d What site() gave.
	 */
	private static function script( array $d ): void {
		if ( wp_script_is( 'trrocket-estimate', 'enqueued' ) ) {
			return;
		}
		// The words for every number of days the script can meet, made here: _n() knows the plural of each language
		// (two, five and twenty-one weeks are three different words in Polish), a script without a build step does not.
		$phr = array(
			'd' => array(),
			'w' => array(),
			'm' => array(),
			'y' => self::phrase( 360 ),
		);
		for ( $i = 1; $i < 14; $i++ ) {
			$phr['d'][ $i ] = self::phrase( $i );
		}
		for ( $i = 2; $i <= 8; $i++ ) {
			$phr['w'][ $i ] = self::phrase( 7 * $i );
		}
		for ( $i = 2; $i < 12; $i++ ) {
			$phr['m'][ $i ] = self::phrase( 30 * $i );
		}
		wp_enqueue_script( 'trrocket-estimate', TRROCKET_URL . 'assets/js/estimate.js', array(), Plugin::asset_ver( 'assets/js/estimate.js' ), true );
		wp_localize_script(
			'trrocket-estimate',
			'TRRocketEstimate',
			array(
				'key'         => (bool) $d['key'],
				'read'        => (bool) $d['read'],
				'sentences'   => (int) $d['sentences'],
				'avg'         => (float) $d['avg'],
				'missing'     => (object) $d['missing'],
				'saved'       => array_values( $d['saved'] ),
				'source'      => (string) $d['source'],
				'dailyNo'     => (int) $d['dailyNo'],
				'dailyMail'   => (int) $d['dailyMail'],
				'mail'        => (bool) $d['mail'],
				'warnDays'    => self::WARN_DAYS,
				'unreadLangs' => self::UNREAD_LANGS,
				'locale'      => str_replace( '_', '-', (string) get_user_locale() ),
				'phrases'     => $phr,
				'i18n'        => array(
					/* translators: 1: number of languages, 2: number of sentences on the site, 3: a time, e.g. "about 3 weeks" or "more than 4 months". */
					'slow'       => __( '%1$s languages × %2$s sentences with the free engine alone: %3$s.', 'translate-rocket' ),
					/* translators: 1: number of languages (here always 1), 2: number of sentences on the site, 3: a time, e.g. "about 3 weeks" or "more than 4 months". */
					'slow1'      => __( '%1$s language × %2$s sentences with the free engine alone: %3$s.', 'translate-rocket' ),
					/* translators: 1: number of languages, 2: number of characters, e.g. 5,000. */
					'unread'     => __( '%1$s languages with the free engine alone: about %2$s characters a day, for all the languages together. Your pages have not been read yet, so the time is not known — each language makes it longer.', 'translate-rocket' ),
					/* translators: %s: number of characters, e.g. 5,000. */
					'detail'     => __( 'Without a key the free engine (MyMemory) translates about %s characters a day for the whole site, all languages together: many languages or many pages take long. Faster and still free: start with 1–2 languages, or add a free AI key (Groq, DeepL API Free or Google) in AI Translation. The time is an estimate from the sentences read on your pages so far, for what is still to translate — not a promise.', 'translate-rocket' ),
					'wayBrowser' => __( 'Open this page in Chrome or Edge on a computer: the browser translates there, free, with no daily limit.', 'translate-rocket' ),
				),
			)
		);
	}
}
