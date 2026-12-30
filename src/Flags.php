<?php
/**
 * Original SVG flags for the language switcher.
 *
 * Emoji flags don't render on Windows (they show as "IT", "GB"…), so we ship
 * SVGs. National flag designs are public domain; the drawings are in the public
 * domain too (CC0, see flags-data.php). Languages without one fall back to the emoji.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Returns inline SVG markup for a language's flag (viewBox 0 0 30 20).
 */
class Flags {

	/** The usual flag of each language: language code => key of flags-data.php. */
	const OF_LANGUAGE = array(
		'en' => 'gb',
		'it' => 'it',
		'fr' => 'fr',
		'de' => 'de',
		'pt' => 'pt',
		'pt-br' => 'br',
		'nl' => 'nl',
		'ru' => 'ru',
		'pl' => 'pl',
		'uk' => 'ua',
		'ja' => 'jp',
		'zh' => 'cn',
		'sv' => 'se',
		'da' => 'dk',
		'no' => 'no',
		'fi' => 'fi',
		'ro' => 'ro',
		'hu' => 'hu',
		'bg' => 'bg',
		'id' => 'id',
		'th' => 'th',
		'cs' => 'cz',
		'el' => 'gr',
		'tr' => 'tr',
		'he' => 'il',
		'hi' => 'in',
		'zh-tw' => 'tw',
		'hr' => 'hr',
		'sk' => 'sk',
		'sl' => 'si',
		'vi' => 'vn',
		'ms' => 'my',
		'fa' => 'ir',
		'bn' => 'bd',
		'ca' => 'es-ct',
		'sr' => 'rs',
		'eu' => 'es-pv',
		'gl' => 'es-ga',
		'lt' => 'lt',
		'lv' => 'lv',
		'et' => 'ee',
		'sq' => 'al',
		'mk' => 'mk',
		'bs' => 'ba',
		'ka' => 'ge',
		'hy' => 'am',
		'az' => 'az',
		'kk' => 'kz',
		'ur' => 'pk',
		'ta' => 'in',
		'te' => 'in',
		'mr' => 'in',
		'gu' => 'in',
		'pa' => 'in',
		'ne' => 'np',
		'si' => 'lk',
		'sw' => 'ke',
		'af' => 'za',
		'tl' => 'ph',
		'is' => 'is',
		'ga' => 'ie',
		'cy' => 'gb-wls',
		'mt' => 'mt',
		'be' => 'by',
		'mn' => 'mn',
		'km' => 'kh',
		'my' => 'mm',
		'am' => 'et',
		'uz' => 'uz',
		'lb' => 'lu',
		'eo' => 'eo-lang',
		'es-mx' => 'mx',
		'fr-ca' => 'ca',
		'de-ch' => 'ch',
	);

	/**
	 * Inline SVG for a code, or '' if we don't have one (caller uses the emoji).
	 */
	public static function svg( string $code ): string {
		$code  = strtolower( $code );
		$inner = 0 === strpos( $code, 'c-' ) ? ( self::data()[ substr( $code, 2 ) ] ?? '' ) : ( self::map()[ $code ] ?? '' );
		if ( '' === $inner ) {
			return '';
		}
		return '<svg class="trrocket-flag-svg" width="21" height="14" viewBox="0 0 30 20" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg>';
	}

	/**
	 * The flag codes we ship an SVG for — used to build the custom-language picker.
	 *
	 * @return string[]
	 */
	public static function codes(): array {
		$codes = array_keys( self::map() );
		// 30/12/2026: the flags of the other countries and regions too («c-so» = Somalia).
		foreach ( array_diff( array_keys( self::data() ), self::OF_LANGUAGE ) as $c ) {
			$codes[] = 'c-' . $c;
		}
		return $codes;
	}

	/**
	 * Ready-to-echo flag HTML for a language: our SVG if we have one for the code,
	 * else the custom value (an "svg:xx" reference picks one of our SVGs). Returns
	 * '' when there is no SVG, so the caller can fall back to an (escaped) emoji.
	 *
	 * @param string $code   Language code (e.g. "it", "la").
	 * @param string $custom Stored custom flag value ("svg:fr", an emoji, or "").
	 */
	public static function markup( string $code, string $custom = '' ): string {
		$scelta = self::chosen( $code );
		if ( '' !== $scelta ) {
			return self::country( $scelta );
		}
		$svg = self::svg( $code );
		if ( '' !== $svg ) {
			return $svg;
		}
		if ( 0 === strpos( $custom, 'svg:' ) ) {
			return self::svg( substr( $custom, 4 ) );
		}
		if ( 0 === strpos( $custom, 'url:' ) ) {
			$url = substr( $custom, 4 );
			if ( '' !== $url ) {
				return '<img class="trrocket-flag-svg trrocket-flag-img" src="' . esc_url( $url ) . '" width="21" height="14" alt="" loading="lazy" />';
			}
		}
		return '';
	}

	/**
	 * Fully escaped, ready-to-echo flag: SVG markup if we have one, otherwise the
	 * custom emoji (escaped) or a globe. Safe to print directly.
	 *
	 * @param string $code   Language code.
	 * @param string $custom Stored custom flag value.
	 */
	public static function html( string $code, string $custom = '' ): string {
		$m = self::markup( $code, $custom );
		if ( '' !== $m ) {
			return $m;
		}
		$emoji = ( '' !== $custom && 0 !== strpos( $custom, 'svg:' ) ) ? $custom : "\xF0\x9F\x8C\x90";
		return esc_html( $emoji );
	}

	/**
	 * 16/11/2026 (Tom, an Austrian site in German: «statt der deutschen Flagge eine österreichische… vielleicht wollen
	 * das auch andere, z.B. Französisch in der Schweiz, oder Spanisch und Englisch in vielen anderen Ländern»). Languages
	 * spoken in several countries: which flags can stand for them. The first one is the usual flag.
	 *
	 * @return array<string,array<string,string>> language code => country code => country name.
	 */
	public static function variants(): array {
		$n = array(
			// Arabic has no flag of its own: the neutral mark stays the usual one.
			'lang' => Languages::builtin()['ar'][0],
			'de' => __( 'Germany', 'translate-rocket' ),
			'at' => __( 'Austria', 'translate-rocket' ),
			'ch' => __( 'Switzerland', 'translate-rocket' ),
			'gb' => __( 'United Kingdom', 'translate-rocket' ),
			'us' => __( 'United States', 'translate-rocket' ),
			'ca' => __( 'Canada', 'translate-rocket' ),
			'au' => __( 'Australia', 'translate-rocket' ),
			'ie' => __( 'Ireland', 'translate-rocket' ),
			'nz' => __( 'New Zealand', 'translate-rocket' ),
			'es' => __( 'Spain', 'translate-rocket' ),
			'mx' => __( 'Mexico', 'translate-rocket' ),
			'ar' => __( 'Argentina', 'translate-rocket' ),
			'co' => __( 'Colombia', 'translate-rocket' ),
			'cl' => __( 'Chile', 'translate-rocket' ),
			'fr' => __( 'France', 'translate-rocket' ),
			'be' => __( 'Belgium', 'translate-rocket' ),
			'it' => __( 'Italy', 'translate-rocket' ),
			'nl' => __( 'Netherlands', 'translate-rocket' ),
			'pt' => __( 'Portugal', 'translate-rocket' ),
			'br' => __( 'Brazil', 'translate-rocket' ),
			'lu' => __( 'Luxembourg', 'translate-rocket' ),
			'za' => __( 'South Africa', 'translate-rocket' ),
			'in' => __( 'India', 'translate-rocket' ),
			'sg' => __( 'Singapore', 'translate-rocket' ),
			'ph' => __( 'Philippines', 'translate-rocket' ),
			'ng' => __( 'Nigeria', 'translate-rocket' ),
			'ke' => __( 'Kenya', 'translate-rocket' ),
			'pe' => __( 'Peru', 'translate-rocket' ),
			've' => __( 'Venezuela', 'translate-rocket' ),
			'ec' => __( 'Ecuador', 'translate-rocket' ),
			'bo' => __( 'Bolivia', 'translate-rocket' ),
			'uy' => __( 'Uruguay', 'translate-rocket' ),
			'cr' => __( 'Costa Rica', 'translate-rocket' ),
			'cu' => __( 'Cuba', 'translate-rocket' ),
			'do' => __( 'Dominican Republic', 'translate-rocket' ),
			'gt' => __( 'Guatemala', 'translate-rocket' ),
			'hn' => __( 'Honduras', 'translate-rocket' ),
			'sv' => __( 'El Salvador', 'translate-rocket' ),
			'pa' => __( 'Panama', 'translate-rocket' ),
			'pr' => __( 'Puerto Rico', 'translate-rocket' ),
			'mc' => __( 'Monaco', 'translate-rocket' ),
			'ci' => __( 'Côte d’Ivoire', 'translate-rocket' ),
			'sn' => __( 'Senegal', 'translate-rocket' ),
			'cm' => __( 'Cameroon', 'translate-rocket' ),
			'cd' => __( 'Congo (DR)', 'translate-rocket' ),
			'dz' => __( 'Algeria', 'translate-rocket' ),
			'ma' => __( 'Morocco', 'translate-rocket' ),
			'tn' => __( 'Tunisia', 'translate-rocket' ),
			'sr' => __( 'Suriname', 'translate-rocket' ),
			'ao' => __( 'Angola', 'translate-rocket' ),
			'mz' => __( 'Mozambique', 'translate-rocket' ),
			'cv' => __( 'Cape Verde', 'translate-rocket' ),
			'sa' => __( 'Saudi Arabia', 'translate-rocket' ),
			'ae' => __( 'United Arab Emirates', 'translate-rocket' ),
			'eg' => __( 'Egypt', 'translate-rocket' ),
			'jo' => __( 'Jordan', 'translate-rocket' ),
			'lb' => __( 'Lebanon', 'translate-rocket' ),
			'iq' => __( 'Iraq', 'translate-rocket' ),
			'kw' => __( 'Kuwait', 'translate-rocket' ),
			'qa' => __( 'Qatar', 'translate-rocket' ),
			'bh' => __( 'Bahrain', 'translate-rocket' ),
			'om' => __( 'Oman', 'translate-rocket' ),
			'ly' => __( 'Libya', 'translate-rocket' ),
			'sd' => __( 'Sudan', 'translate-rocket' ),
			'sy' => __( 'Syria', 'translate-rocket' ),
			'ye' => __( 'Yemen', 'translate-rocket' ),
			'ps' => __( 'Palestine', 'translate-rocket' ),
			'cn' => __( 'China', 'translate-rocket' ),
			'tw' => __( 'Taiwan', 'translate-rocket' ),
			'hk' => __( 'Hong Kong', 'translate-rocket' ),
			'mo' => __( 'Macao', 'translate-rocket' ),
			'ru' => __( 'Russia', 'translate-rocket' ),
			'by' => __( 'Belarus', 'translate-rocket' ),
			'kz' => __( 'Kazakhstan', 'translate-rocket' ),
			'kg' => __( 'Kyrgyzstan', 'translate-rocket' ),
			'rs' => __( 'Serbia', 'translate-rocket' ),
			'ba' => __( 'Bosnia and Herzegovina', 'translate-rocket' ),
			'hr' => __( 'Croatia', 'translate-rocket' ),
			'al' => __( 'Albania', 'translate-rocket' ),
			'mk' => __( 'North Macedonia', 'translate-rocket' ),
			'se' => __( 'Sweden', 'translate-rocket' ),
			'fi' => __( 'Finland', 'translate-rocket' ),
			'gr' => __( 'Greece', 'translate-rocket' ),
			'cy' => __( 'Cyprus', 'translate-rocket' ),
			'pk' => __( 'Pakistan', 'translate-rocket' ),
			'bd' => __( 'Bangladesh', 'translate-rocket' ),
			'lk' => __( 'Sri Lanka', 'translate-rocket' ),
			'my' => __( 'Malaysia', 'translate-rocket' ),
			'bn' => __( 'Brunei', 'translate-rocket' ),
			'tz' => __( 'Tanzania', 'translate-rocket' ),
			'ug' => __( 'Uganda', 'translate-rocket' ),
		);
		$per = array(
			'de' => array( 'de', 'at', 'ch', 'lu', 'be' ),
			'en' => array( 'gb', 'us', 'ca', 'au', 'ie', 'nz', 'za', 'in', 'sg', 'ph', 'ng', 'ke' ),
			'es' => array( 'es', 'mx', 'ar', 'co', 'cl', 'pe', 've', 'ec', 'bo', 'uy', 'cr', 'cu', 'do', 'gt', 'hn', 'sv', 'pa', 'pr', 'us' ),
			'fr' => array( 'fr', 'be', 'ch', 'ca', 'lu', 'mc', 'ci', 'sn', 'cm', 'cd', 'dz', 'ma', 'tn' ),
			'it' => array( 'it', 'ch' ),
			'nl' => array( 'nl', 'be', 'sr' ),
			'pt' => array( 'pt', 'br', 'ao', 'mz', 'cv' ),
			'pt-br' => array( 'br', 'pt' ),
			'ar' => array( 'lang', 'sa', 'ae', 'eg', 'ma', 'dz', 'tn', 'jo', 'lb', 'iq', 'kw', 'qa', 'bh', 'om', 'ly', 'sd', 'sy', 'ye', 'ps' ),
			'zh' => array( 'cn', 'sg' ),
			'zh-tw' => array( 'tw', 'hk', 'mo' ),
			'ru' => array( 'ru', 'by', 'kz', 'kg' ),
			'sr' => array( 'rs', 'ba' ),
			'hr' => array( 'hr', 'ba' ),
			'sq' => array( 'al', 'mk' ),
			'sv' => array( 'se', 'fi' ),
			'el' => array( 'gr', 'cy' ),
			'ur' => array( 'pk', 'in' ),
			'bn' => array( 'bd', 'in' ),
			'ta' => array( 'in', 'lk', 'sg' ),
			'ms' => array( 'my', 'bn', 'sg' ),
			'sw' => array( 'ke', 'tz', 'ug' ),
		);
		$out = array();
		foreach ( $per as $lang => $paesi ) {
			foreach ( $paesi as $c ) {
				$out[ $lang ][ $c ] = $n[ $c ];
			}
		}
		return $out;
	}

	/**
	 * The country flag the owner chose for a language, '' for the usual one.
	 */
	public static function chosen( string $code ): string {
		$code = strtolower( $code );
		$all  = Settings::get()['flag_choice'] ?? array();
		$c    = ( is_array( $all ) && isset( $all[ $code ] ) ) ? (string) $all[ $code ] : '';
		if ( '' === $c ) {
			return '';
		}
		$v = self::variants()[ $code ] ?? array();
		return ( isset( $v[ $c ] ) && array_key_first( $v ) !== $c ) ? $c : '';
	}

	/**
	 * A country's flag (codes of variants()), '' if unknown.
	 */
	public static function country( string $c ): string {
		if ( 'lang' === $c ) {
			return self::svg( 'ar' );
		}
		// Spain is drawn here, with its coat of arms in the official place (ticket 57).
		$inner = 'es' === $c ? self::map()['es'] : ( self::data()[ $c ] ?? '' );
		if ( '' === $inner ) {
			return '';
		}
		return '<svg class="trrocket-flag-svg" width="21" height="14" viewBox="0 0 30 20" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg>';
	}

	/**
	 * The drawings, by country or region (see flags-data.php), read once.
	 *
	 * @return array<string,string>
	 */
	private static function data(): array {
		static $data = null;
		if ( null === $data ) {
			$data = (array) require __DIR__ . '/flags-data.php';
		}
		return $data;
	}

	/**
	 * language code => inner SVG markup (local coordinates 0..30 wide, 0..20 tall).
	 *
	 * @return array<string,string>
	 */
	private static function map(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array(
			'es'    => '<rect width="30" height="20" fill="#AA151B"/><rect y="5" width="30" height="10" fill="#F1BF00"/><rect x="6.6" y="8.7" width="0.8" height="4.6" fill="#fff" stroke="#8A8A8A" stroke-width="0.12"/><path d="M6.35 8.5h1.3M6.35 13.5h1.3" stroke="#7A4B00" stroke-width="0.4"/><path d="M6.30 11.6l1.4 -0.9" stroke="#AA151B" stroke-width="0.5"/><rect x="12.6" y="8.7" width="0.8" height="4.6" fill="#fff" stroke="#8A8A8A" stroke-width="0.12"/><path d="M12.35 8.5h1.3M12.35 13.5h1.3" stroke="#7A4B00" stroke-width="0.4"/><path d="M12.30 11.6l1.4 -0.9" stroke="#AA151B" stroke-width="0.5"/><path d="M7.8 8.4h4.4v3.6q0 2 -2.2 2q-2.2 0 -2.2 -2z" fill="#AA151B"/><path d="M10 8.4h2.2v2.4h-2.2z" fill="#fff"/><path d="M7.8 10.8h2.2v3.2q-2.2 0 -2.2 -2z" fill="#F1BF00"/><path d="M8.25 10.8v2.4M8.85 10.8v3M9.45 10.8v3.2" stroke="#AA151B" stroke-width="0.28"/><path d="M8.2 10.3v-1.3h0.35v0.35h0.2v-0.6h0.4v0.6h0.2v-0.35h0.35v1.3z" fill="#F1BF00"/><path d="M10.6 10.4v-1l0.3 -0.6h0.5l0.3 0.5v1.1h-0.35v-0.5h-0.4v0.5z" fill="#8E3B8A"/><path d="M10.3 11.1h1.6v1.7h-1.6zM10.3 11.1l1.6 1.7M11.9 11.1l-1.6 1.7" fill="none" stroke="#F1BF00" stroke-width="0.2"/><path d="M7.8 8.4h4.4v3.6q0 2 -2.2 2q-2.2 0 -2.2 -2z" fill="none" stroke="#7A4B00" stroke-width="0.18"/><ellipse cx="10" cy="10.8" rx="0.55" ry="0.7" fill="#005BBF" stroke="#AA151B" stroke-width="0.2"/><path d="M8.4 8.1l-0.5 -1.1q0.9 -0.9 2.1 -0.7q1.2 -0.2 2.1 0.7l-0.5 1.1z" fill="#AA151B" stroke="#7A4B00" stroke-width="0.2"/><path d="M8.3 8h3.4M10 6.3v1.7M8.9 6.6l0.3 1.4M11.1 6.6l-0.3 1.4" stroke="#F1BF00" stroke-width="0.3"/><circle cx="10" cy="6" r="0.3" fill="#7A4B00"/>',
			'ko'    => '<rect width="30" height="20" fill="#fff"/><g transform="translate(15,10) scale(0.416667)"><g transform="rotate(-56.3099)"><g fill="#000"><rect x="-6" y="-26" width="12" height="2"/><rect x="-6" y="-23" width="12" height="2"/><rect x="-6" y="-20" width="12" height="2"/><rect x="-6" y="18" width="12" height="2"/><rect x="-6" y="21" width="12" height="2"/><rect x="-6" y="24" width="12" height="2"/></g><rect x="-0.5" y="17" width="1" height="10" fill="#fff"/><circle r="12" fill="#CD2E3A"/><path d="M0,-12A6,6 0 0 0 0,0A6,6 0 0 1 0,12A12,12 0 0 1 0,-12Z" fill="#0047A0"/></g><g transform="rotate(-123.6901)"><g fill="#000"><rect x="-6" y="-26" width="12" height="2"/><rect x="-6" y="-23" width="12" height="2"/><rect x="-6" y="-20" width="12" height="2"/><rect x="-6" y="18" width="12" height="2"/><rect x="-6" y="21" width="12" height="2"/><rect x="-6" y="24" width="12" height="2"/></g><g fill="#fff"><rect x="-0.5" y="-23.5" width="1" height="3"/><rect x="-0.5" y="17.5" width="1" height="3"/><rect x="-0.5" y="23.5" width="1" height="3"/></g></g></g>',
			'ar'    => '<rect width="30" height="20" rx="3" fill="#334155"/><text x="15" y="14.3" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif" font-size="11.5" font-weight="700" letter-spacing="0.5" fill="#f1f5f9">AR</text>',
		);
		$data = self::data();
		foreach ( self::OF_LANGUAGE as $lang => $country ) {
			$map[ $lang ] = $data[ $country ];
		}
		return $map;
	}
}
