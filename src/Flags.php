<?php
/**
 * Original SVG flags for the language switcher.
 *
 * Emoji flags don't render on Windows (they show as "IT", "GB"…), so we ship
 * our own simple SVGs. National flag designs are public domain; this SVG code is
 * original. Languages without an SVG here fall back to the emoji.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Returns inline SVG markup for a language's flag (viewBox 0 0 30 20).
 */
class Flags {

	/**
	 * Inline SVG for a code, or '' if we don't have one (caller uses the emoji).
	 */
	public static function svg( string $code ): string {
		$code  = strtolower( $code );
		$inner = self::map()[ $code ] ?? '';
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
		return array_keys( self::map() );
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
		);
		$per = array(
			'de'    => array( 'de', 'at', 'ch' ),
			'en'    => array( 'gb', 'us', 'ca', 'au', 'ie', 'nz' ),
			'es'    => array( 'es', 'mx', 'ar', 'co', 'cl', 'us' ),
			'fr'    => array( 'fr', 'be', 'ch', 'ca' ),
			'it'    => array( 'it', 'ch' ),
			'nl'    => array( 'nl', 'be' ),
			'pt'    => array( 'pt', 'br' ),
			'pt-br' => array( 'br', 'pt' ),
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
		$lang  = array(
			'de' => 'de',
			'ch' => 'de-ch',
			'gb' => 'en',
			'ca' => 'fr-ca',
			'ie' => 'ga',
			'es' => 'es',
			'mx' => 'es-mx',
			'fr' => 'fr',
			'it' => 'it',
			'nl' => 'nl',
			'pt' => 'pt',
			'br' => 'pt-br',
		);
		$inner = isset( $lang[ $c ] ) ? ( self::map()[ $lang[ $c ] ] ?? '' ) : ( self::countries()[ $c ] ?? '' );
		if ( '' === $inner ) {
			return '';
		}
		return '<svg class="trrocket-flag-svg" width="21" height="14" viewBox="0 0 30 20" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">' . $inner . '</svg>';
	}

	/**
	 * Country flags that are not the flag of a language code (local coordinates 0..30 wide, 0..20 tall).
	 *
	 * @return array<string,string>
	 */
	private static function countries(): array {
		$us = '<rect width="30" height="20" fill="#fff"/>';
		for ( $i = 0; $i < 13; $i += 2 ) {
			$us .= '<rect y="' . round( $i * 20 / 13, 2 ) . '" width="30" height="1.54" fill="#B22234"/>';
		}
		$us .= '<rect width="12" height="10.77" fill="#3C3B6E"/>';
		$us .= '<polygon points="1,0.6 1.11,0.93 1.46,0.93 1.17,1.13 1.28,1.47 1,1.26 0.72,1.47 0.83,1.13 0.54,0.93 0.89,0.93" fill="#fff"/><polygon points="3,0.6 3.11,0.93 3.46,0.93 3.17,1.13 3.28,1.47 3,1.26 2.72,1.47 2.83,1.13 2.54,0.93 2.89,0.93" fill="#fff"/><polygon points="5,0.6 5.11,0.93 5.46,0.93 5.17,1.13 5.28,1.47 5,1.26 4.72,1.47 4.83,1.13 4.54,0.93 4.89,0.93" fill="#fff"/><polygon points="7,0.6 7.11,0.93 7.46,0.93 7.17,1.13 7.28,1.47 7,1.26 6.72,1.47 6.83,1.13 6.54,0.93 6.89,0.93" fill="#fff"/><polygon points="9,0.6 9.11,0.93 9.46,0.93 9.17,1.13 9.28,1.47 9,1.26 8.72,1.47 8.83,1.13 8.54,0.93 8.89,0.93" fill="#fff"/><polygon points="11,0.6 11.11,0.93 11.46,0.93 11.17,1.13 11.28,1.47 11,1.26 10.72,1.47 10.83,1.13 10.54,0.93 10.89,0.93" fill="#fff"/><polygon points="2,1.67 2.11,2.01 2.46,2.01 2.17,2.21 2.28,2.54 2,2.34 1.72,2.54 1.83,2.21 1.54,2.01 1.89,2.01" fill="#fff"/><polygon points="4,1.67 4.11,2.01 4.46,2.01 4.17,2.21 4.28,2.54 4,2.34 3.72,2.54 3.83,2.21 3.54,2.01 3.89,2.01" fill="#fff"/><polygon points="6,1.67 6.11,2.01 6.46,2.01 6.17,2.21 6.28,2.54 6,2.34 5.72,2.54 5.83,2.21 5.54,2.01 5.89,2.01" fill="#fff"/><polygon points="8,1.67 8.11,2.01 8.46,2.01 8.17,2.21 8.28,2.54 8,2.34 7.72,2.54 7.83,2.21 7.54,2.01 7.89,2.01" fill="#fff"/><polygon points="10,1.67 10.11,2.01 10.46,2.01 10.17,2.21 10.28,2.54 10,2.34 9.72,2.54 9.83,2.21 9.54,2.01 9.89,2.01" fill="#fff"/><polygon points="1,2.75 1.11,3.08 1.46,3.08 1.17,3.29 1.28,3.62 1,3.41 0.72,3.62 0.83,3.29 0.54,3.08 0.89,3.08" fill="#fff"/><polygon points="3,2.75 3.11,3.08 3.46,3.08 3.17,3.29 3.28,3.62 3,3.41 2.72,3.62 2.83,3.29 2.54,3.08 2.89,3.08" fill="#fff"/><polygon points="5,2.75 5.11,3.08 5.46,3.08 5.17,3.29 5.28,3.62 5,3.41 4.72,3.62 4.83,3.29 4.54,3.08 4.89,3.08" fill="#fff"/><polygon points="7,2.75 7.11,3.08 7.46,3.08 7.17,3.29 7.28,3.62 7,3.41 6.72,3.62 6.83,3.29 6.54,3.08 6.89,3.08" fill="#fff"/><polygon points="9,2.75 9.11,3.08 9.46,3.08 9.17,3.29 9.28,3.62 9,3.41 8.72,3.62 8.83,3.29 8.54,3.08 8.89,3.08" fill="#fff"/><polygon points="11,2.75 11.11,3.08 11.46,3.08 11.17,3.29 11.28,3.62 11,3.41 10.72,3.62 10.83,3.29 10.54,3.08 10.89,3.08" fill="#fff"/><polygon points="2,3.83 2.11,4.16 2.46,4.16 2.17,4.36 2.28,4.7 2,4.49 1.72,4.7 1.83,4.36 1.54,4.16 1.89,4.16" fill="#fff"/><polygon points="4,3.83 4.11,4.16 4.46,4.16 4.17,4.36 4.28,4.7 4,4.49 3.72,4.7 3.83,4.36 3.54,4.16 3.89,4.16" fill="#fff"/><polygon points="6,3.83 6.11,4.16 6.46,4.16 6.17,4.36 6.28,4.7 6,4.49 5.72,4.7 5.83,4.36 5.54,4.16 5.89,4.16" fill="#fff"/><polygon points="8,3.83 8.11,4.16 8.46,4.16 8.17,4.36 8.28,4.7 8,4.49 7.72,4.7 7.83,4.36 7.54,4.16 7.89,4.16" fill="#fff"/><polygon points="10,3.83 10.11,4.16 10.46,4.16 10.17,4.36 10.28,4.7 10,4.49 9.72,4.7 9.83,4.36 9.54,4.16 9.89,4.16" fill="#fff"/><polygon points="1,4.9 1.11,5.24 1.46,5.24 1.17,5.44 1.28,5.77 1,5.57 0.72,5.77 0.83,5.44 0.54,5.24 0.89,5.24" fill="#fff"/><polygon points="3,4.9 3.11,5.24 3.46,5.24 3.17,5.44 3.28,5.77 3,5.57 2.72,5.77 2.83,5.44 2.54,5.24 2.89,5.24" fill="#fff"/><polygon points="5,4.9 5.11,5.24 5.46,5.24 5.17,5.44 5.28,5.77 5,5.57 4.72,5.77 4.83,5.44 4.54,5.24 4.89,5.24" fill="#fff"/><polygon points="7,4.9 7.11,5.24 7.46,5.24 7.17,5.44 7.28,5.77 7,5.57 6.72,5.77 6.83,5.44 6.54,5.24 6.89,5.24" fill="#fff"/><polygon points="9,4.9 9.11,5.24 9.46,5.24 9.17,5.44 9.28,5.77 9,5.57 8.72,5.77 8.83,5.44 8.54,5.24 8.89,5.24" fill="#fff"/><polygon points="11,4.9 11.11,5.24 11.46,5.24 11.17,5.44 11.28,5.77 11,5.57 10.72,5.77 10.83,5.44 10.54,5.24 10.89,5.24" fill="#fff"/><polygon points="2,5.98 2.11,6.31 2.46,6.31 2.17,6.52 2.28,6.85 2,6.65 1.72,6.85 1.83,6.52 1.54,6.31 1.89,6.31" fill="#fff"/><polygon points="4,5.98 4.11,6.31 4.46,6.31 4.17,6.52 4.28,6.85 4,6.65 3.72,6.85 3.83,6.52 3.54,6.31 3.89,6.31" fill="#fff"/><polygon points="6,5.98 6.11,6.31 6.46,6.31 6.17,6.52 6.28,6.85 6,6.65 5.72,6.85 5.83,6.52 5.54,6.31 5.89,6.31" fill="#fff"/><polygon points="8,5.98 8.11,6.31 8.46,6.31 8.17,6.52 8.28,6.85 8,6.65 7.72,6.85 7.83,6.52 7.54,6.31 7.89,6.31" fill="#fff"/><polygon points="10,5.98 10.11,6.31 10.46,6.31 10.17,6.52 10.28,6.85 10,6.65 9.72,6.85 9.83,6.52 9.54,6.31 9.89,6.31" fill="#fff"/><polygon points="1,7.06 1.11,7.39 1.46,7.39 1.17,7.6 1.28,7.93 1,7.72 0.72,7.93 0.83,7.6 0.54,7.39 0.89,7.39" fill="#fff"/><polygon points="3,7.06 3.11,7.39 3.46,7.39 3.17,7.6 3.28,7.93 3,7.72 2.72,7.93 2.83,7.6 2.54,7.39 2.89,7.39" fill="#fff"/><polygon points="5,7.06 5.11,7.39 5.46,7.39 5.17,7.6 5.28,7.93 5,7.72 4.72,7.93 4.83,7.6 4.54,7.39 4.89,7.39" fill="#fff"/><polygon points="7,7.06 7.11,7.39 7.46,7.39 7.17,7.6 7.28,7.93 7,7.72 6.72,7.93 6.83,7.6 6.54,7.39 6.89,7.39" fill="#fff"/><polygon points="9,7.06 9.11,7.39 9.46,7.39 9.17,7.6 9.28,7.93 9,7.72 8.72,7.93 8.83,7.6 8.54,7.39 8.89,7.39" fill="#fff"/><polygon points="11,7.06 11.11,7.39 11.46,7.39 11.17,7.6 11.28,7.93 11,7.72 10.72,7.93 10.83,7.6 10.54,7.39 10.89,7.39" fill="#fff"/><polygon points="2,8.14 2.11,8.47 2.46,8.47 2.17,8.67 2.28,9 2,8.8 1.72,9 1.83,8.67 1.54,8.47 1.89,8.47" fill="#fff"/><polygon points="4,8.14 4.11,8.47 4.46,8.47 4.17,8.67 4.28,9 4,8.8 3.72,9 3.83,8.67 3.54,8.47 3.89,8.47" fill="#fff"/><polygon points="6,8.14 6.11,8.47 6.46,8.47 6.17,8.67 6.28,9 6,8.8 5.72,9 5.83,8.67 5.54,8.47 5.89,8.47" fill="#fff"/><polygon points="8,8.14 8.11,8.47 8.46,8.47 8.17,8.67 8.28,9 8,8.8 7.72,9 7.83,8.67 7.54,8.47 7.89,8.47" fill="#fff"/><polygon points="10,8.14 10.11,8.47 10.46,8.47 10.17,8.67 10.28,9 10,8.8 9.72,9 9.83,8.67 9.54,8.47 9.89,8.47" fill="#fff"/><polygon points="1,9.21 1.11,9.54 1.46,9.54 1.17,9.75 1.28,10.08 1,9.88 0.72,10.08 0.83,9.75 0.54,9.54 0.89,9.54" fill="#fff"/><polygon points="3,9.21 3.11,9.54 3.46,9.54 3.17,9.75 3.28,10.08 3,9.88 2.72,10.08 2.83,9.75 2.54,9.54 2.89,9.54" fill="#fff"/><polygon points="5,9.21 5.11,9.54 5.46,9.54 5.17,9.75 5.28,10.08 5,9.88 4.72,10.08 4.83,9.75 4.54,9.54 4.89,9.54" fill="#fff"/><polygon points="7,9.21 7.11,9.54 7.46,9.54 7.17,9.75 7.28,10.08 7,9.88 6.72,10.08 6.83,9.75 6.54,9.54 6.89,9.54" fill="#fff"/><polygon points="9,9.21 9.11,9.54 9.46,9.54 9.17,9.75 9.28,10.08 9,9.88 8.72,10.08 8.83,9.75 8.54,9.54 8.89,9.54" fill="#fff"/><polygon points="11,9.21 11.11,9.54 11.46,9.54 11.17,9.75 11.28,10.08 11,9.88 10.72,10.08 10.83,9.75 10.54,9.54 10.89,9.54" fill="#fff"/>'; // 50 stars, 9 rows of 6 and 5 (ticket #46 round)
		$uk = '<g transform="scale(.5)">' . self::map()['en'] . '</g>';
		$au = '<rect width="30" height="20" fill="#012169"/>' . $uk . '<polygon points="7.5,12.9 7.91,14.14 9.14,13.69 8.43,14.79 9.55,15.47 8.24,15.59 8.41,16.89 7.5,15.95 6.59,16.89 6.76,15.59 5.45,15.47 6.57,14.79 5.86,13.69 7.09,14.14" fill="#fff"/><polygon points="22.5,3 22.7,3.59 23.28,3.38 22.94,3.9 23.47,4.22 22.85,4.28 22.93,4.9 22.5,4.45 22.07,4.9 22.15,4.28 21.53,4.22 22.06,3.9 21.72,3.38 22.3,3.59" fill="#fff"/><polygon points="26,7.5 26.2,8.09 26.78,7.88 26.44,8.4 26.97,8.72 26.35,8.78 26.43,9.4 26,8.95 25.57,9.4 25.65,8.78 25.03,8.72 25.56,8.4 25.22,7.88 25.8,8.09" fill="#fff"/><polygon points="19.5,9 19.7,9.59 20.28,9.38 19.94,9.9 20.47,10.22 19.85,10.28 19.93,10.9 19.5,10.45 19.07,10.9 19.15,10.28 18.53,10.22 19.06,9.9 18.72,9.38 19.3,9.59" fill="#fff"/><polygon points="22.5,15.5 22.7,16.09 23.28,15.88 22.94,16.4 23.47,16.72 22.85,16.78 22.93,17.4 22.5,16.95 22.07,17.4 22.15,16.78 21.53,16.72 22.06,16.4 21.72,15.88 22.3,16.09" fill="#fff"/><polygon points="24.5,11.4 24.63,11.81 25.07,11.81 24.72,12.07 24.85,12.49 24.5,12.23 24.15,12.49 24.28,12.07 23.93,11.81 24.37,11.81" fill="#fff"/>';
		$nz = '<rect width="30" height="20" fill="#012169"/>' . $uk . '<polygon points="22.5,2.75 22.78,3.61 23.69,3.61 22.95,4.15 23.23,5.01 22.5,4.48 21.77,5.01 22.05,4.15 21.31,3.61 22.22,3.61" fill="#fff"/><polygon points="22.5,3.1 22.7,3.72 23.36,3.72 22.83,4.11 23.03,4.73 22.5,4.34 21.97,4.73 22.17,4.11 21.64,3.72 22.3,3.72" fill="#C8102E"/><polygon points="26,7.25 26.28,8.11 27.19,8.11 26.45,8.65 26.73,9.51 26,8.98 25.27,9.51 25.55,8.65 24.81,8.11 25.72,8.11" fill="#fff"/><polygon points="26,7.6 26.2,8.22 26.86,8.22 26.33,8.61 26.53,9.23 26,8.84 25.47,9.23 25.67,8.61 25.14,8.22 25.8,8.22" fill="#C8102E"/><polygon points="19.5,8.35 19.76,9.14 20.59,9.14 19.92,9.64 20.18,10.43 19.5,9.94 18.82,10.43 19.08,9.64 18.41,9.14 19.24,9.14" fill="#fff"/><polygon points="19.5,8.7 19.68,9.25 20.26,9.25 19.79,9.59 19.97,10.15 19.5,9.81 19.03,10.15 19.21,9.59 18.74,9.25 19.32,9.25" fill="#C8102E"/><polygon points="22.5,14.65 22.8,15.58 23.78,15.58 22.99,16.16 23.29,17.09 22.5,16.52 21.71,17.09 22.01,16.16 21.22,15.58 22.2,15.58" fill="#fff"/><polygon points="22.5,15 22.72,15.69 23.45,15.69 22.86,16.12 23.09,16.81 22.5,16.38 21.91,16.81 22.14,16.12 21.55,15.69 22.28,15.69" fill="#C8102E"/>';
		return array(
			'at' => '<rect width="30" height="20" fill="#C8102E"/><rect y="6.67" width="30" height="6.66" fill="#fff"/>',
			'us' => $us,
			'au' => $au,
			'nz' => $nz,
			'ar' => '<rect width="30" height="20" fill="#74ACDF"/><rect y="6.67" width="30" height="6.66" fill="#fff"/><circle cx="15" cy="10" r="1.9" fill="#F6B40E"/>',
			'co' => '<rect width="30" height="20" fill="#CE1126"/><rect width="30" height="15" fill="#003893"/><rect width="30" height="10" fill="#FCD116"/>',
			'cl' => '<rect width="30" height="20" fill="#D52B1E"/><rect width="30" height="10" fill="#fff"/><rect width="10" height="10" fill="#0039A6"/><polygon points="5,2.2 5.66,4.1 7.66,4.1 6.04,5.3 6.66,7.2 5,6 3.34,7.2 3.96,5.3 2.34,4.1 4.34,4.1" fill="#fff"/>',
			'be' => '<rect width="10" height="20" fill="#000"/><rect x="10" width="10" height="20" fill="#FDDA24"/><rect x="20" width="10" height="20" fill="#EF3340"/>',
		);
	}

	/**
	 * code => inner SVG markup (local coordinates 0..30 wide, 0..20 tall).
	 *
	 * @return array<string,string>
	 */
	private static function map(): array {
		return array(
			'en'    => '<rect width="30" height="20" fill="#012169"/><path d="M0,0 L30,20 M30,0 L0,20" stroke="#fff" stroke-width="4" fill="none"/><path d="M0,0 L30,20 M30,0 L0,20" stroke="#C8102E" stroke-width="1.6" fill="none"/><rect x="12" width="6" height="20" fill="#fff"/><rect y="7" width="30" height="6" fill="#fff"/><rect x="13.2" width="3.6" height="20" fill="#C8102E"/><rect y="8.2" width="30" height="3.6" fill="#C8102E"/>',
			'it'    => '<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#009246"/><rect x="20" width="10" height="20" fill="#ce2b37"/>',
			'es'    => '<rect width="30" height="20" fill="#AA151B"/><rect y="5" width="30" height="10" fill="#F1BF00"/>',
			'fr'    => '<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#002395"/><rect x="20" width="10" height="20" fill="#ED2939"/>',
			'de'    => '<rect width="30" height="20" fill="#FFCE00"/><rect width="30" height="6.67" fill="#000"/><rect y="6.67" width="30" height="6.67" fill="#DD0000"/>',
			'pt'    => '<rect width="30" height="20" fill="#DA291C"/><rect width="12" height="20" fill="#046A38"/><circle cx="12" cy="10" r="3.4" fill="none" stroke="#FFE000" stroke-width="0.7"/><path d="M8.7 9h6.6M8.7 11h6.6M12 6.6v6.8" stroke="#FFE000" stroke-width="0.35"/><path d="M10.3 7.9h3.4v2.6q0 1.9-1.7 2.5q-1.7-.6-1.7-2.5z" fill="#fff"/><path d="M10.8 8.4h2.4v2.1q0 1.4-1.2 1.9q-1.2-.5-1.2-1.9z" fill="#DA291C"/><path d="M11.6 8.9h.8v2.1h-.8zM11.1 9.6h1.8v.7h-1.8z" fill="#fff"/>',
			'pt-br' => '<rect width="30" height="20" fill="#009C3B"/><polygon points="15,2.5 27,10 15,17.5 3,10" fill="#FFDF00"/><circle cx="15" cy="10" r="3.6" fill="#002776"/>',
			'nl'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#AE1C28"/><rect y="13.33" width="30" height="6.67" fill="#21468B"/>',
			'ru'    => '<rect width="30" height="20" fill="#fff"/><rect y="6.67" width="30" height="6.67" fill="#0039A6"/><rect y="13.33" width="30" height="6.67" fill="#D52B1E"/>',
			'pl'    => '<rect width="30" height="20" fill="#fff"/><rect y="10" width="30" height="10" fill="#DC143C"/>',
			'uk'    => '<rect width="30" height="20" fill="#FFD500"/><rect width="30" height="10" fill="#005BBB"/>',
			'ja'    => '<rect width="30" height="20" fill="#fff"/><circle cx="15" cy="10" r="5.5" fill="#BC002D"/>',
			'zh'    => '<rect width="30" height="20" fill="#EE1C25"/><polygon points="5.00,2.00 5.67,4.07 7.85,4.07 6.09,5.35 6.76,7.43 5.00,6.15 3.24,7.43 3.91,5.35 2.15,4.07 4.33,4.07" fill="#FFDE00"/><polygon points="9.14,2.51 9.62,1.97 9.25,1.34 9.91,1.63 10.39,1.08 10.33,1.80 11.00,2.09 10.29,2.25 10.22,2.97 9.85,2.35" fill="#FFDE00"/><polygon points="11.01,4.14 11.66,3.82 11.56,3.10 12.07,3.62 12.72,3.30 12.38,3.95 12.88,4.47 12.17,4.34 11.83,4.99 11.73,4.27" fill="#FFDE00"/><polygon points="11.04,6.73 11.76,6.70 11.96,6.00 12.21,6.68 12.94,6.66 12.37,7.10 12.62,7.79 12.01,7.38 11.44,7.83 11.64,7.13" fill="#FFDE00"/><polygon points="9.22,8.38 9.90,8.63 10.35,8.06 10.32,8.79 11.00,9.05 10.30,9.24 10.26,9.96 9.87,9.36 9.16,9.55 9.62,8.98" fill="#FFDE00"/>',
			'sv'    => '<rect width="30" height="20" fill="#006AA7"/><rect x="9" width="4" height="20" fill="#FECC00"/><rect y="8" width="30" height="4" fill="#FECC00"/>',
			'da'    => '<rect width="30" height="20" fill="#C8102E"/><rect x="9" width="4" height="20" fill="#fff"/><rect y="8" width="30" height="4" fill="#fff"/>',
			'no'    => '<rect width="30" height="20" fill="#BA0C2F"/><rect x="8" width="6" height="20" fill="#fff"/><rect y="7" width="30" height="6" fill="#fff"/><rect x="9.5" width="3" height="20" fill="#00205B"/><rect y="8.5" width="30" height="3" fill="#00205B"/>',
			'fi'    => '<rect width="30" height="20" fill="#fff"/><rect x="9" width="4" height="20" fill="#003580"/><rect y="8" width="30" height="4" fill="#003580"/>',
			'ro'    => '<rect width="10" height="20" fill="#002B7F"/><rect x="10" width="10" height="20" fill="#FCD116"/><rect x="20" width="10" height="20" fill="#CE1126"/>',
			'hu'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#CD2A3E"/><rect y="13.33" width="30" height="6.67" fill="#436F4D"/>',
			'bg'    => '<rect width="30" height="20" fill="#fff"/><rect y="6.67" width="30" height="6.67" fill="#00966E"/><rect y="13.33" width="30" height="6.67" fill="#D62612"/>',
			'id'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="10" fill="#CE1126"/>',
			'th'    => '<rect width="30" height="20" fill="#A51931"/><rect y="3.33" width="30" height="3.34" fill="#fff"/><rect y="6.67" width="30" height="6.66" fill="#2D2A4A"/><rect y="13.33" width="30" height="3.34" fill="#fff"/>',
			'cs'    => '<rect width="30" height="20" fill="#fff"/><rect y="10" width="30" height="10" fill="#D7141A"/><polygon points="0,0 15,10 0,20" fill="#11457E"/>',
			'el'    => '<rect width="30" height="20" fill="#0D5EAF"/><rect y="2.22" width="30" height="2.22" fill="#fff"/><rect y="6.67" width="30" height="2.22" fill="#fff"/><rect y="11.11" width="30" height="2.22" fill="#fff"/><rect y="15.56" width="30" height="2.22" fill="#fff"/><rect width="11.11" height="11.11" fill="#0D5EAF"/><rect x="4.44" width="2.22" height="11.11" fill="#fff"/><rect y="4.44" width="11.11" height="2.22" fill="#fff"/>',
			'tr'    => '<rect width="30" height="20" fill="#E30A17"/><circle cx="11" cy="10" r="5" fill="#fff"/><circle cx="12.6" cy="10" r="4" fill="#E30A17"/><polygon points="18,7.7 18.54,9.26 20.19,9.29 18.87,10.28 19.35,11.86 18,10.92 16.65,11.86 17.12,10.28 15.81,9.29 17.46,9.26" fill="#fff"/>',
			// Arabic deliberately has NO national flag. It is official in more than twenty
			// countries, so no single flag is right; and the one usually chosen for it, Saudi
			// Arabia's, carries the shahada — the Islamic declaration of faith — which should
			// not be redrawn, simplified or used as decoration. A neutral code chip is honest
			// and offends nobody. Site owners who do want a country flag can still set one per
			// language (custom flag: "svg:xx", an emoji, or "url:…").
			'ar'    => '<rect width="30" height="20" rx="3" fill="#334155"/><text x="15" y="14.3" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif" font-size="11.5" font-weight="700" letter-spacing="0.5" fill="#f1f5f9">AR</text>',
			'he'    => '<rect width="30" height="20" fill="#fff"/><rect y="3" width="30" height="2.3" fill="#0038B8"/><rect y="14.7" width="30" height="2.3" fill="#0038B8"/><polygon points="15,6.4 12.1,11.4 17.9,11.4" fill="none" stroke="#0038B8" stroke-width="0.7"/><polygon points="15,13.6 12.1,8.6 17.9,8.6" fill="none" stroke="#0038B8" stroke-width="0.7"/>',
			'hi'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			// 14/12/2026 ticket #46: the full flag, with the four trigrams (geon, gam, ri, gon) — official proportions:
			// taegeuk 1/2 of the height, bars 1/24, gaps 1/48, set on the diagonals (drawn in units of height/48).
			'ko'    => '<rect width="30" height="20" fill="#fff"/><g transform="translate(15,10) scale(0.416667)"><g transform="rotate(-56.3099)"><g fill="#000"><rect x="-6" y="-26" width="12" height="2"/><rect x="-6" y="-23" width="12" height="2"/><rect x="-6" y="-20" width="12" height="2"/><rect x="-6" y="18" width="12" height="2"/><rect x="-6" y="21" width="12" height="2"/><rect x="-6" y="24" width="12" height="2"/></g><rect x="-0.5" y="17" width="1" height="10" fill="#fff"/><circle r="12" fill="#CD2E3A"/><path d="M0,-12A6,6 0 0 0 0,0A6,6 0 0 1 0,12A12,12 0 0 1 0,-12Z" fill="#0047A0"/></g><g transform="rotate(-123.6901)"><g fill="#000"><rect x="-6" y="-26" width="12" height="2"/><rect x="-6" y="-23" width="12" height="2"/><rect x="-6" y="-20" width="12" height="2"/><rect x="-6" y="18" width="12" height="2"/><rect x="-6" y="21" width="12" height="2"/><rect x="-6" y="24" width="12" height="2"/></g><g fill="#fff"><rect x="-0.5" y="-23.5" width="1" height="3"/><rect x="-0.5" y="17.5" width="1" height="3"/><rect x="-0.5" y="23.5" width="1" height="3"/></g></g></g>',
			'zh-tw' => '<rect width="30" height="20" fill="#FE0000"/><rect width="15" height="10" fill="#000095"/><polygon points="7.5,1.25 8.03,3.02 9.38,1.75 8.95,3.55 10.75,3.12 9.48,4.47 11.25,5 9.48,5.53 10.75,6.88 8.95,6.45 9.38,8.25 8.03,6.98 7.5,8.75 6.97,6.98 5.63,8.25 6.05,6.45 4.25,6.88 5.52,5.53 3.75,5 5.52,4.47 4.25,3.12 6.05,3.55 5.62,1.75 6.97,3.02" fill="#fff"/><circle cx="7.5" cy="5" r="2.05" fill="#000095"/><circle cx="7.5" cy="5" r="1.75" fill="#fff"/>',
			'hr'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF0000"/><rect y="13.33" width="30" height="6.67" fill="#171796"/><rect x="12.8" y="6.3" width="4.4" height="4.4" fill="#fff" stroke="#FF0000" stroke-width="0.3"/><rect x="12.8" y="6.3" width="2.2" height="2.2" fill="#FF0000"/><rect x="15" y="8.5" width="2.2" height="2.2" fill="#FF0000"/>',
			'sk'    => '<rect width="30" height="20" fill="#fff"/><rect y="6.67" width="30" height="6.67" fill="#0B4EA2"/><rect y="13.33" width="30" height="6.67" fill="#EE1C25"/><path d="M5,5 h6 v4.5 q0,2.8 -3,3.8 q-3,-1 -3,-3.8 z" fill="#EE1C25" stroke="#fff" stroke-width="0.5"/><path d="M8,6.3V11M6.3,8H9.7" stroke="#fff" stroke-width="0.7"/>',
			'sl'    => '<rect width="30" height="20" fill="#fff"/><rect y="6.67" width="30" height="6.67" fill="#0000C6"/><rect y="13.33" width="30" height="6.67" fill="#FF0000"/><path d="M4,4.5 h6 v4 q0,2.5 -3,3.5 q-3,-1 -3,-3.5 z" fill="#0000C6" stroke="#fff" stroke-width="0.5"/>',
			'vi'    => '<rect width="30" height="20" fill="#DA251D"/><polygon points="15,5 16.23,8.30 19.76,8.46 17.0,10.65 17.94,14.05 15,12.1 12.06,14.05 13.0,10.65 10.24,8.46 13.77,8.30" fill="#FFFF00"/>',
			'ms'    => '<rect width="30" height="20" fill="#CC0001"/><rect y="1.43" width="30" height="1.43" fill="#fff"/><rect y="4.29" width="30" height="1.43" fill="#fff"/><rect y="7.14" width="30" height="1.43" fill="#fff"/><rect y="10" width="30" height="1.43" fill="#fff"/><rect y="12.86" width="30" height="1.43" fill="#fff"/><rect y="15.71" width="30" height="1.43" fill="#fff"/><rect y="18.57" width="30" height="1.43" fill="#fff"/><rect width="15" height="11.43" fill="#010066"/><circle cx="6" cy="5.7" r="3" fill="#FFCC00"/><circle cx="7.3" cy="5.7" r="2.4" fill="#010066"/><polygon points="10.8,4.1 11.18,5.17 12.32,5.21 11.42,5.9 11.74,6.99 10.8,6.35 9.86,6.99 10.18,5.9 9.28,5.21 10.42,5.17" fill="#FFCC00"/>',
			'fa'    => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#239F40"/><rect y="13.33" width="30" height="6.67" fill="#DA0000"/><circle cx="15" cy="10" r="1.3" fill="none" stroke="#DA0000" stroke-width="0.5"/><rect x="14.7" y="8.4" width="0.6" height="3.2" fill="#DA0000"/>',
			'bn'    => '<rect width="30" height="20" fill="#006A4E"/><circle cx="13.5" cy="10" r="5" fill="#F42A41"/>',
			'ca'     => '<rect width="30" height="20" fill="#FCDD09"/><rect y="2.22" width="30" height="2.22" fill="#DA121A"/><rect y="6.67" width="30" height="2.22" fill="#DA121A"/><rect y="11.11" width="30" height="2.22" fill="#DA121A"/><rect y="15.56" width="30" height="2.22" fill="#DA121A"/>',
			'sr'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#C6363C"/><rect y="6.67" width="30" height="6.67" fill="#0C4076"/>',
			'eu'     => '<rect width="30" height="20" fill="#D52B1E"/><path d="M0 0L30 20M30 0L0 20" stroke="#009B48" stroke-width="3"/><path d="M15 0V20M0 10H30" stroke="#fff" stroke-width="2.5"/>',
			'gl'     => '<rect width="30" height="20" fill="#fff"/><path d="M0 0L30 20" stroke="#0099CC" stroke-width="4"/>',
			'lt'     => '<rect width="30" height="20" fill="#C1272D"/><rect width="30" height="6.67" fill="#FDB913"/><rect y="6.67" width="30" height="6.67" fill="#006A44"/>',
			'lv'     => '<rect width="30" height="20" fill="#9E3039"/><rect y="8" width="30" height="4" fill="#fff"/>',
			'et'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#0072CE"/><rect y="6.67" width="30" height="6.67" fill="#000"/>',
			'sq'     => '<rect width="30" height="20" fill="#E41E20"/><path d="M15 4l3 3-1 2 2 2-4 5-4-5 2-2-1-2z" fill="#000"/>',
			'mk'     => '<rect width="30" height="20" fill="#D20000"/><path d="M0 0L30 20M30 0L0 20M15 0V20M0 10H30" stroke="#FFE600" stroke-width="1.6"/><circle cx="15" cy="10" r="3.2" fill="#FFE600" stroke="#D20000" stroke-width="0.8"/>',
			'bs'     => '<rect width="30" height="20" fill="#002395"/><path d="M8 0H23V15z" fill="#FECB00"/><polygon points="4.6,-1.25 4.88,-0.39 5.79,-0.39 5.05,0.15 5.33,1.01 4.6,0.48 3.87,1.01 4.15,0.15 3.41,-0.39 4.32,-0.39" fill="#fff"/><polygon points="7.1,1.25 7.38,2.11 8.29,2.11 7.55,2.65 7.83,3.51 7.1,2.98 6.37,3.51 6.65,2.65 5.91,2.11 6.82,2.11" fill="#fff"/><polygon points="9.6,3.75 9.88,4.61 10.79,4.61 10.05,5.15 10.33,6.01 9.6,5.48 8.87,6.01 9.15,5.15 8.41,4.61 9.32,4.61" fill="#fff"/><polygon points="12.1,6.25 12.38,7.11 13.29,7.11 12.55,7.65 12.83,8.51 12.1,7.98 11.37,8.51 11.65,7.65 10.91,7.11 11.82,7.11" fill="#fff"/><polygon points="14.6,8.75 14.88,9.61 15.79,9.61 15.05,10.15 15.33,11.01 14.6,10.48 13.87,11.01 14.15,10.15 13.41,9.61 14.32,9.61" fill="#fff"/><polygon points="17.1,11.25 17.38,12.11 18.29,12.11 17.55,12.65 17.83,13.51 17.1,12.98 16.37,13.51 16.65,12.65 15.91,12.11 16.82,12.11" fill="#fff"/><polygon points="19.6,13.75 19.88,14.61 20.79,14.61 20.05,15.15 20.33,16.01 19.6,15.48 18.87,16.01 19.15,15.15 18.41,14.61 19.32,14.61" fill="#fff"/><polygon points="22.1,16.25 22.38,17.11 23.29,17.11 22.55,17.65 22.83,18.51 22.1,17.98 21.37,18.51 21.65,17.65 20.91,17.11 21.82,17.11" fill="#fff"/><polygon points="24.6,18.75 24.88,19.61 25.79,19.61 25.05,20.15 25.33,21.01 24.6,20.48 23.87,21.01 24.15,20.15 23.41,19.61 24.32,19.61" fill="#fff"/>',
			'ka'     => '<rect width="30" height="20" fill="#fff"/><path d="M15 0V20M0 10H30" stroke="#FF0000" stroke-width="3"/><rect x="6.25" y="2.45" width="1" height="3.6" fill="#FF0000"/><rect x="4.95" y="3.75" width="3.6" height="1" fill="#FF0000"/><rect x="22.75" y="2.45" width="1" height="3.6" fill="#FF0000"/><rect x="21.45" y="3.75" width="3.6" height="1" fill="#FF0000"/><rect x="6.25" y="13.95" width="1" height="3.6" fill="#FF0000"/><rect x="4.95" y="15.25" width="3.6" height="1" fill="#FF0000"/><rect x="22.75" y="13.95" width="1" height="3.6" fill="#FF0000"/><rect x="21.45" y="15.25" width="3.6" height="1" fill="#FF0000"/>',
			'hy'     => '<rect width="30" height="20" fill="#F2A800"/><rect width="30" height="6.67" fill="#D90012"/><rect y="6.67" width="30" height="6.67" fill="#0033A0"/>',
			'az'     => '<rect width="30" height="20" fill="#509E2F"/><rect width="30" height="6.67" fill="#00B5E2"/><rect y="6.67" width="30" height="6.67" fill="#EF3340"/><circle cx="14.2" cy="10" r="2.2" fill="#fff"/><circle cx="14.9" cy="10" r="1.8" fill="#EF3340"/><polygon points="17.1,8.95 17.29,9.54 17.84,9.26 17.56,9.81 18.15,10 17.56,10.19 17.84,10.74 17.29,10.46 17.1,11.05 16.91,10.46 16.36,10.74 16.64,10.19 16.05,10 16.64,9.81 16.36,9.26 16.91,9.54" fill="#fff"/>',
			'kk'     => '<rect width="30" height="20" fill="#00AFCA"/><polygon points="15,4 15.3,4.91 15.78,4.08 15.9,5.03 16.53,4.3 16.46,5.27 17.22,4.67 16.97,5.6 17.83,5.17 17.4,6.03 18.33,5.78 17.73,6.54 18.7,6.47 17.97,7.1 18.92,7.22 18.09,7.7 19,8 18.09,8.3 18.92,8.78 17.97,8.9 18.7,9.53 17.73,9.46 18.33,10.22 17.4,9.97 17.83,10.83 16.97,10.4 17.22,11.33 16.46,10.73 16.53,11.7 15.9,10.97 15.78,11.92 15.3,11.09 15,12 14.7,11.09 14.22,11.92 14.1,10.97 13.47,11.7 13.54,10.73 12.78,11.33 13.03,10.4 12.17,10.83 12.6,9.97 11.67,10.22 12.27,9.46 11.3,9.53 12.03,8.9 11.08,8.78 11.91,8.3 11,8 11.91,7.7 11.08,7.22 12.03,7.1 11.3,6.47 12.27,6.54 11.67,5.78 12.6,6.03 12.17,5.17 13.03,5.6 12.78,4.67 13.54,5.27 13.47,4.3 14.1,5.03 14.22,4.08 14.7,4.91" fill="#FEC50C"/><circle cx="15" cy="8" r="2.8" fill="#FEC50C"/><path d="M8.6 13.2q3.2-1.6 6.4 .6q3.2-2.2 6.4-.6q-2.6 .2-4.2 1.6q-1.2 1-2.2 1q-1 0-2.2-1q-1.6-1.4-4.2-1.6z" fill="#FEC50C"/><path d="M1.6 1.2q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 3.6q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 6q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 8.4q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 10.8q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 13.2q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 15.6q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/><path d="M1.6 18q1 .6 0 1.2q-1 .6 0 1.2" fill="none" stroke="#FEC50C" stroke-width=".45"/>',
			'ur'     => '<rect width="30" height="20" fill="#01411C"/><rect width="7.5" height="20" fill="#fff"/><circle cx="18.5" cy="10" r="4.5" fill="#fff"/><circle cx="19.8" cy="9" r="4" fill="#01411C"/>',
			'ta'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			'te'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			'mr'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			'gu'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			'pa'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#FF9933"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width="0.4"/><path d="M15,10L17.45,10M15,10L17.37,10.63M15,10L17.12,11.22M15,10L16.73,11.73M15,10L16.23,12.12M15,10L15.63,12.37M15,10L15,12.45M15,10L14.37,12.37M15,10L13.78,12.12M15,10L13.27,11.73M15,10L12.88,11.22M15,10L12.63,10.63M15,10L12.55,10M15,10L12.63,9.37M15,10L12.88,8.78M15,10L13.27,8.27M15,10L13.77,7.88M15,10L14.37,7.63M15,10L15,7.55M15,10L15.63,7.63M15,10L16.23,7.88M15,10L16.73,8.27M15,10L17.12,8.77M15,10L17.37,9.37" stroke="#000080" stroke-width="0.15"/><circle cx="15" cy="10" r="0.5" fill="#000080"/>',
			'ne'     => '<rect width="30" height="20" fill="#fff"/><path d="M9 1L21 9H13L21 19H9z" fill="#DC143C" stroke="#003893" stroke-width="1"/><circle cx="12.3" cy="6.3" r="1.7" fill="#fff"/><circle cx="12.3" cy="5.4" r="1.6" fill="#DC143C"/><polygon points="12.6,12.5 12.94,13.34 13.65,12.78 13.52,13.68 14.42,13.55 13.86,14.26 14.7,14.6 13.86,14.94 14.42,15.65 13.52,15.52 13.65,16.42 12.94,15.86 12.6,16.7 12.26,15.86 11.55,16.42 11.68,15.52 10.78,15.65 11.34,14.94 10.5,14.6 11.34,14.26 10.78,13.55 11.68,13.68 11.55,12.78 12.26,13.34" fill="#fff"/><circle cx="12.6" cy="14.6" r="1.25" fill="#fff"/>',
			'si'     => '<rect width="30" height="20" fill="#FFBE29"/><rect x="1.5" y="1.5" width="3.5" height="17" fill="#00534E"/><rect x="5" y="1.5" width="3.5" height="17" fill="#EB7400"/><rect x="10" y="1.5" width="18.5" height="17" fill="#8D153A"/>',
			'sw'     => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6" fill="#000"/><rect y="7" width="30" height="6" fill="#BB0000"/><rect y="14" width="30" height="6" fill="#006600"/><ellipse cx="15" cy="10" rx="2.5" ry="5" fill="#BB0000" stroke="#000" stroke-width="0.6"/>',
			'af'     => '<rect width="30" height="20" fill="#002395"/><rect width="30" height="10" fill="#E03C31"/><path d="M0 0L12 10L0 20" fill="#000" stroke="#FFB612" stroke-width="1.2"/><path d="M0 0L13 10L0 20M13 10H30" fill="none" stroke="#fff" stroke-width="5"/><path d="M0 0L13 10L0 20M13 10H30" fill="none" stroke="#007A4D" stroke-width="3"/>',
			'tl'     => '<rect width="30" height="20" fill="#CE1126"/><rect width="30" height="10" fill="#0038A8"/><path d="M0 0L17.32 10L0 20z" fill="#fff"/><polygon points="5.77,6.4 6.34,8.61 8.32,7.45 7.16,9.43 9.37,10 7.16,10.57 8.32,12.55 6.34,11.39 5.77,13.6 5.2,11.39 3.22,12.55 4.38,10.57 2.17,10 4.38,9.43 3.22,7.45 5.2,8.61" fill="#FCD116"/><circle cx="5.77" cy="10" r="1.6" fill="#FCD116"/><polygon points="2.05,1.32 1.91,1.96 2.48,2.29 1.83,2.36 1.69,3 1.43,2.4 0.78,2.47 1.26,2.03 1,1.43 1.56,1.76" fill="#FCD116"/><polygon points="1.15,17.12 1.64,17.56 2.2,17.23 1.94,17.83 2.42,18.27 1.77,18.2 1.51,18.8 1.37,18.16 0.72,18.09 1.29,17.76" fill="#FCD116"/><polygon points="15.5,10 14.88,10.2 14.88,10.86 14.49,10.33 13.87,10.53 14.26,10 13.87,9.47 14.49,9.67 14.88,9.14 14.88,9.8" fill="#FCD116"/>',
			'is'     => '<rect width="30" height="20" fill="#02529C"/><path d="M11 0V20M0 10H30" stroke="#fff" stroke-width="5"/><path d="M11 0V20M0 10H30" stroke="#DC1E35" stroke-width="2.5"/>',
			'ga'     => '<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#169B62"/><rect x="20" width="10" height="20" fill="#FF883E"/>',
			'cy'     => '<rect width="30" height="20" fill="#00B140"/><rect width="30" height="10" fill="#fff"/><path d="M8 13c2-5 7-6 10-4l3-3 1 3 3 1-3 2c1 3-1 5-4 5H11z" fill="#D30731"/>',
			'mt'     => '<rect width="30" height="20" fill="#CF142B"/><rect width="15" height="20" fill="#fff"/><rect x="2.5" y="2" width="3" height="3" fill="#C8C8C8"/>',
			'be'     => '<rect width="30" height="20" fill="#4AA657"/><rect width="30" height="13.33" fill="#C8313E"/><rect width="3.5" height="20" fill="#fff"/><path d="M1.75 1v18" stroke="#C8313E" stroke-width="1.2" stroke-dasharray="1.5 1"/>',
			'mn'     => '<rect width="30" height="20" fill="#C4272F"/><rect x="10" width="10" height="20" fill="#015197"/><g fill="#F9CF02"><path d="M5 1.6q.7 .9 0 1.8q-.7-.9 0-1.8z"/><circle cx="5" cy="4.6" r=".9"/><path d="M3.8 5.8a1.2 1.2 0 0 0 2.4 0a1.2 .7 0 0 1-2.4 0z"/><path d="M3.8 7.4h2.4l-1.2 1z"/><rect x="3.8" y="8.8" width="2.4" height=".5"/><rect x="3" y="9.6" width=".8" height="6"/><rect x="6.2" y="9.6" width=".8" height="6"/><circle cx="5" cy="12.6" r="1.1"/><rect x="3.8" y="15.9" width="2.4" height=".5"/><path d="M3.8 16.7h2.4l-1.2 1z"/></g><path d="M5 11.5a.55 .55 0 0 1 0 1.1a.55 .55 0 0 0 0 1.1a1.1 1.1 0 0 1 0-2.2z" fill="#C4272F"/>',
			'km'     => '<rect width="30" height="20" fill="#032EA1"/><rect y="5" width="30" height="10" fill="#E00025"/><path d="M10 13h10v-2l-2-1v-2l-3-2-3 2v2l-2 1z" fill="#fff"/>',
			'my'     => '<rect width="30" height="20" fill="#EA2839"/><rect width="30" height="13.33" fill="#34B233"/><rect width="30" height="6.67" fill="#FECB00"/><path d="M15 3.5l2 6.2h6.5l-5.3 3.8 2 6.2-5.2-3.8-5.2 3.8 2-6.2-5.3-3.8H13z" fill="#fff"/>',
			'am'     => '<rect width="30" height="20" fill="#DA121A"/><rect width="30" height="13.33" fill="#FCDD09"/><rect width="30" height="6.67" fill="#078930"/><circle cx="15" cy="10" r="4" fill="#0F47AF"/><polygon points="15,7.1 16.7,12.35 12.24,9.1 17.76,9.1 13.3,12.35" fill="none" stroke="#FCDD09" stroke-width="0.4" stroke-linejoin="round"/><path d="M15.76,8.95L17,7.25M16.24,10.4L18.23,11.05M15,11.3L15,13.4M13.76,10.4L11.77,11.05M14.24,8.95L13,7.25" stroke="#FCDD09" stroke-width="0.3"/>',
			'uz'     => '<rect width="30" height="20" fill="#1EB53A"/><rect width="30" height="13.33" fill="#fff"/><rect width="30" height="6.3" fill="#0099B5"/><rect y="6.3" width="30" height="0.6" fill="#CE1126"/><rect y="13" width="30" height="0.6" fill="#CE1126"/><circle cx="4.6" cy="3.2" r="2" fill="#fff"/><circle cx="5.4" cy="3.2" r="1.7" fill="#0099B5"/><polygon points="13.6,0.75 13.72,1.13 14.12,1.13 13.8,1.36 13.92,1.74 13.6,1.51 13.28,1.74 13.4,1.36 13.08,1.13 13.48,1.13" fill="#fff"/><polygon points="12.15,0.75 12.27,1.13 12.67,1.13 12.35,1.36 12.47,1.74 12.15,1.51 11.83,1.74 11.95,1.36 11.63,1.13 12.03,1.13" fill="#fff"/><polygon points="10.7,0.75 10.82,1.13 11.22,1.13 10.9,1.36 11.02,1.74 10.7,1.51 10.38,1.74 10.5,1.36 10.18,1.13 10.58,1.13" fill="#fff"/><polygon points="13.6,2.6 13.72,2.98 14.12,2.98 13.8,3.21 13.92,3.59 13.6,3.36 13.28,3.59 13.4,3.21 13.08,2.98 13.48,2.98" fill="#fff"/><polygon points="12.15,2.6 12.27,2.98 12.67,2.98 12.35,3.21 12.47,3.59 12.15,3.36 11.83,3.59 11.95,3.21 11.63,2.98 12.03,2.98" fill="#fff"/><polygon points="10.7,2.6 10.82,2.98 11.22,2.98 10.9,3.21 11.02,3.59 10.7,3.36 10.38,3.59 10.5,3.21 10.18,2.98 10.58,2.98" fill="#fff"/><polygon points="9.25,2.6 9.37,2.98 9.77,2.98 9.45,3.21 9.57,3.59 9.25,3.36 8.93,3.59 9.05,3.21 8.73,2.98 9.13,2.98" fill="#fff"/><polygon points="13.6,4.45 13.72,4.83 14.12,4.83 13.8,5.06 13.92,5.44 13.6,5.21 13.28,5.44 13.4,5.06 13.08,4.83 13.48,4.83" fill="#fff"/><polygon points="12.15,4.45 12.27,4.83 12.67,4.83 12.35,5.06 12.47,5.44 12.15,5.21 11.83,5.44 11.95,5.06 11.63,4.83 12.03,4.83" fill="#fff"/><polygon points="10.7,4.45 10.82,4.83 11.22,4.83 10.9,5.06 11.02,5.44 10.7,5.21 10.38,5.44 10.5,5.06 10.18,4.83 10.58,4.83" fill="#fff"/><polygon points="9.25,4.45 9.37,4.83 9.77,4.83 9.45,5.06 9.57,5.44 9.25,5.21 8.93,5.44 9.05,5.06 8.73,4.83 9.13,4.83" fill="#fff"/><polygon points="7.8,4.45 7.92,4.83 8.32,4.83 8,5.06 8.12,5.44 7.8,5.21 7.48,5.44 7.6,5.06 7.28,4.83 7.68,4.83" fill="#fff"/>',
			'lb'     => '<rect width="30" height="20" fill="#00A3E0"/><rect width="30" height="6.67" fill="#EF3340"/><rect y="6.67" width="30" height="6.67" fill="#fff"/>',
			'eo'     => '<rect width="30" height="20" fill="#009900"/><rect width="10" height="10" fill="#fff"/><path d="M5 1.5l1 3h3.2l-2.6 1.9 1 3L5 7.6 2.4 9.4l1-3L.8 4.5H4z" fill="#009900"/>',
			'es-mx'  => '<rect width="30" height="20" fill="#fff"/><rect width="10" height="20" fill="#006847"/><rect x="20" width="10" height="20" fill="#CE1126"/><circle cx="15" cy="10" r="2.5" fill="#8B5A2B"/>',
			'fr-ca'  => '<rect width="30" height="20" fill="#fff"/><rect width="7.5" height="20" fill="#D52B1E"/><rect x="22.5" width="7.5" height="20" fill="#D52B1E"/><path d="M15 4l1.2 2.5 1.8-.6-.6 3.6 2.4-1.5-.3 1.8 1.8.6-3 2.4.6 1.2-3.3-.6V16h-1.2v-2.6l-3.3.6.6-1.2-3-2.4 1.8-.6-.3-1.8 2.4 1.5-.6-3.6 1.8.6z" fill="#D52B1E"/>',
			'de-ch'  => '<rect width="30" height="20" fill="#DA291C"/><path d="M15 4.5V15.5M9.5 10H20.5" stroke="#fff" stroke-width="3.2"/>',
		);
	}
}
