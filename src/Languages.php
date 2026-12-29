<?php
/**
 * Language catalogue.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * Static catalogue of languages the plugin can translate into.
 * code => array( native name, English name, flag emoji ).
 */
class Languages {

	/**
	 * Full catalogue: built-in languages plus any the site owner added.
	 *
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function all(): array {
		$all = array_merge( self::builtin(), self::custom() );
		// 1.8.36: Serbian in Latin letters calls itself «Srpski» (switcher, menus).
		if ( isset( $all['sr'] ) && Script::LATIN === Script::choice( 'sr' ) ) {
			$all['sr'][0] = 'Srpski';
		}
		return $all;
	}

	/**
	 * Site-owner-defined languages, from settings.
	 * Stored as code => array( native name, English name, flag ).
	 *
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function custom(): array {
		$raw = Settings::get()['custom_languages'] ?? array();
		$out = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $code => $info ) {
				$code = strtolower( (string) $code );
				if ( '' === $code || ! is_array( $info ) ) {
					continue;
				}
				$out[ $code ] = array(
					(string) ( $info[0] ?? $code ),
					(string) ( $info[1] ?? ( $info[0] ?? $code ) ),
					(string) ( $info[2] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Built-in catalogue of selectable languages.
	 *
	 * @return array<string, array{0:string,1:string,2:string}>
	 */
	public static function builtin(): array {
		return array(
			'en'    => array( 'English', 'English', '🇬🇧' ),
			'it'    => array( 'Italiano', 'Italian', '🇮🇹' ),
			'es'    => array( 'Español', 'Spanish', '🇪🇸' ),
			'fr'    => array( 'Français', 'French', '🇫🇷' ),
			'de'    => array( 'Deutsch', 'German', '🇩🇪' ),
			'pt'    => array( 'Português', 'Portuguese', '🇵🇹' ),
			'pt-br' => array( 'Português (BR)', 'Portuguese (Brazil)', '🇧🇷' ),
			'nl'    => array( 'Nederlands', 'Dutch', '🇳🇱' ),
			'ru'    => array( 'Русский', 'Russian', '🇷🇺' ),
			'pl'    => array( 'Polski', 'Polish', '🇵🇱' ),
			'sv'    => array( 'Svenska', 'Swedish', '🇸🇪' ),
			'da'    => array( 'Dansk', 'Danish', '🇩🇰' ),
			'fi'    => array( 'Suomi', 'Finnish', '🇫🇮' ),
			'no'    => array( 'Norsk', 'Norwegian', '🇳🇴' ),
			'cs'    => array( 'Čeština', 'Czech', '🇨🇿' ),
			'el'    => array( 'Ελληνικά', 'Greek', '🇬🇷' ),
			'tr'    => array( 'Türkçe', 'Turkish', '🇹🇷' ),
			'ar'    => array( 'العربية', 'Arabic', '🇸🇦' ),
			'he'    => array( 'עברית', 'Hebrew', '🇮🇱' ),
			'hi'    => array( 'हिन्दी', 'Hindi', '🇮🇳' ),
			'ja'    => array( '日本語', 'Japanese', '🇯🇵' ),
			'ko'    => array( '한국어', 'Korean', '🇰🇷' ),
			'zh'    => array( '简体中文', 'Chinese (Simplified)', '🇨🇳' ),
			'zh-tw' => array( '繁體中文', 'Chinese (Traditional)', '🇹🇼' ),
			'uk'    => array( 'Українська', 'Ukrainian', '🇺🇦' ),
			'ro'    => array( 'Română', 'Romanian', '🇷🇴' ),
			'hu'    => array( 'Magyar', 'Hungarian', '🇭🇺' ),
			'bg'    => array( 'Български', 'Bulgarian', '🇧🇬' ),
			'hr'    => array( 'Hrvatski', 'Croatian', '🇭🇷' ),
			'sk'    => array( 'Slovenčina', 'Slovak', '🇸🇰' ),
			'sl'    => array( 'Slovenščina', 'Slovenian', '🇸🇮' ),
			'th'    => array( 'ไทย', 'Thai', '🇹🇭' ),
			'vi'    => array( 'Tiếng Việt', 'Vietnamese', '🇻🇳' ),
			'id'    => array( 'Bahasa Indonesia', 'Indonesian', '🇮🇩' ),
			'ms'    => array( 'Bahasa Melayu', 'Malay', '🇲🇾' ),
			'fa'    => array( 'فارسی', 'Persian', '🇮🇷' ),
			'bn'    => array( 'বাংলা', 'Bengali', '🇧🇩' ),
			// 5/10/2026: 40 more. Visitors who left on the first day wrote «no Serbian language», «my languages are
			// not available»; a site written in Catalan could not even pick its own language.
			'ca'     => array( 'Català', 'Catalan', '' ),
			'sr'     => array( 'Српски', 'Serbian', '🇷🇸' ),
			'eu'     => array( 'Euskara', 'Basque', '' ),
			'gl'     => array( 'Galego', 'Galician', '' ),
			'lt'     => array( 'Lietuvių', 'Lithuanian', '🇱🇹' ),
			'lv'     => array( 'Latviešu', 'Latvian', '🇱🇻' ),
			'et'     => array( 'Eesti', 'Estonian', '🇪🇪' ),
			'sq'     => array( 'Shqip', 'Albanian', '🇦🇱' ),
			'mk'     => array( 'Македонски', 'Macedonian', '🇲🇰' ),
			'bs'     => array( 'Bosanski', 'Bosnian', '🇧🇦' ),
			'ka'     => array( 'ქართული', 'Georgian', '🇬🇪' ),
			'hy'     => array( 'Հայերեն', 'Armenian', '🇦🇲' ),
			'az'     => array( 'Azərbaycan', 'Azerbaijani', '🇦🇿' ),
			'kk'     => array( 'Қазақ тілі', 'Kazakh', '🇰🇿' ),
			'ur'     => array( 'اردو', 'Urdu', '🇵🇰' ),
			'ta'     => array( 'தமிழ்', 'Tamil', '🇮🇳' ),
			'te'     => array( 'తెలుగు', 'Telugu', '🇮🇳' ),
			'mr'     => array( 'मराठी', 'Marathi', '🇮🇳' ),
			'gu'     => array( 'ગુજરાતી', 'Gujarati', '🇮🇳' ),
			'pa'     => array( 'ਪੰਜਾਬੀ', 'Punjabi', '🇮🇳' ),
			'ne'     => array( 'नेपाली', 'Nepali', '🇳🇵' ),
			'si'     => array( 'සිංහල', 'Sinhala', '🇱🇰' ),
			'sw'     => array( 'Kiswahili', 'Swahili', '🇰🇪' ),
			'af'     => array( 'Afrikaans', 'Afrikaans', '🇿🇦' ),
			'tl'     => array( 'Filipino', 'Filipino', '🇵🇭' ),
			'is'     => array( 'Íslenska', 'Icelandic', '🇮🇸' ),
			'ga'     => array( 'Gaeilge', 'Irish', '🇮🇪' ),
			'cy'     => array( 'Cymraeg', 'Welsh', '' ),
			'mt'     => array( 'Malti', 'Maltese', '🇲🇹' ),
			'be'     => array( 'Беларуская', 'Belarusian', '🇧🇾' ),
			'mn'     => array( 'Монгол', 'Mongolian', '🇲🇳' ),
			'km'     => array( 'ខ្មែរ', 'Khmer', '🇰🇭' ),
			'my'     => array( 'မြန်မာ', 'Burmese', '🇲🇲' ),
			'am'     => array( 'አማርኛ', 'Amharic', '🇪🇹' ),
			'uz'     => array( 'Oʻzbek', 'Uzbek', '🇺🇿' ),
			'lb'     => array( 'Lëtzebuergesch', 'Luxembourgish', '🇱🇺' ),
			'eo'     => array( 'Esperanto', 'Esperanto', '' ),
			'es-mx'  => array( 'Español (México)', 'Spanish (Mexico)', '🇲🇽' ),
			'fr-ca'  => array( 'Français (Canada)', 'French (Canada)', '🇨🇦' ),
			'de-ch'  => array( 'Deutsch (Schweiz)', 'German (Switzerland)', '🇨🇭' ),
		);
	}

	/**
	 * Whether a language code exists in the catalogue.
	 */
	public static function exists( string $code ): bool {
		return isset( self::all()[ strtolower( $code ) ] );
	}

	/**
	 * Whether a language is written right-to-left (so the page needs dir="rtl").
	 */
	public static function is_rtl( string $code ): bool {
		$code = strtolower( $code );
		// Match on the base language (e.g. "ar-eg" -> "ar").
		$base = explode( '-', $code )[0];
		$rtl  = array( 'ar', 'arc', 'az-arab', 'ckb', 'dv', 'fa', 'ha', 'he', 'khw', 'ks', 'ku', 'ps', 'sd', 'ug', 'ur', 'uz-arab', 'yi' );
		return in_array( $code, $rtl, true ) || in_array( $base, $rtl, true );
	}

	/**
	 * Human label for a language code (native name), falling back to the code.
	 */
	public static function label( string $code ): string {
		$code = strtolower( $code );
		$all  = self::all();
		return isset( $all[ $code ] ) ? $all[ $code ][0] : $code;
	}

	/**
	 * English label for a language code, falling back to the code.
	 */
	public static function english_label( string $code ): string {
		$code = strtolower( $code );
		$all  = self::all();
		return isset( $all[ $code ] ) ? $all[ $code ][1] : $code;
	}

	/**
	 * Flag emoji for a language code (empty string if unknown).
	 */
	public static function flag( string $code ): string {
		$code = strtolower( $code );
		$all  = self::all();
		return isset( $all[ $code ] ) ? $all[ $code ][2] : '';
	}

	/**
	 * The locale of the site's own language, as chosen in Settings → General: «Deutsch (Sie)» is de_DE_formal, not the
	 * catalogue's de_DE, and the same goes for en_GB, nl_BE, es_MX… With the catalogue's one, turning the plugin on made
	 * a formal German site address its visitors informally (ticket 56, 29/12/2026).
	 * When WordPress is set to another language than the pages' one, the catalogue's locale stays.
	 *
	 * @param string $code The site's source language.
	 */
	public static function source_locale( string $code ): string {
		// Read from the setting: get_locale() goes through our own filter.
		$site = is_multisite() ? get_option( 'WPLANG', get_site_option( 'WPLANG' ) ) : get_option( 'WPLANG' );
		if ( ! is_string( $site ) || '' === $site ) {
			$site = defined( 'WPLANG' ) && '' !== (string) WPLANG ? (string) WPLANG : 'en_US';
		}
		return Frontend\Engine::language_of_locale( $site ) === strtolower( $code ) ? $site : self::locale( $code );
	}

	/**
	 * Languages with a formal and an informal way to address the reader that DeepL can be asked for.
	 */
	const ADDRESS_FORMS = array( 'de', 'fr', 'it', 'es', 'es-mx', 'nl', 'pl', 'pt', 'pt-br', 'ja', 'ru' );

	/**
	 * How the owner wants visitors addressed in a translated language: «formal», «informal» or '' (not chosen).
	 *
	 * @param string $code Language code.
	 */
	public static function address_form( string $code ): string {
		$code = strtolower( $code );
		$form = Settings::get()['address_form'] ?? array();
		$form = is_array( $form ) ? (string) ( $form[ $code ] ?? '' ) : '';
		return in_array( $code, self::ADDRESS_FORMS, true ) && in_array( $form, array( 'formal', 'informal' ), true ) ? $form : '';
	}

	/**
	 * WordPress' formal language pack of a language ('' = WordPress has none).
	 *
	 * @param string $code Language code.
	 */
	public static function formal_locale( string $code ): string {
		$map = array(
			'de' => 'de_DE_formal',
			'nl' => 'nl_NL_formal',
		);
		return $map[ strtolower( $code ) ] ?? '';
	}

	/**
	 * The locale WordPress' own texts are read in for a language: the one of Settings → General for the site's
	 * language, the formal pack for a translated language the owner wants formal (only once it is installed:
	 * without its files WordPress would fall back to English), the catalogue's otherwise.
	 *
	 * @param string $code Language code.
	 */
	public static function page_locale( string $code ): string {
		if ( Plugin::instance()->router()->is_default( $code ) ) {
			return self::source_locale( $code );
		}
		$formal = 'formal' === self::address_form( $code ) ? self::formal_locale( $code ) : '';
		if ( '' !== $formal && ( is_readable( WP_LANG_DIR . '/' . $formal . '.mo' ) || is_readable( WP_LANG_DIR . '/' . $formal . '.l10n.php' ) ) ) {
			return $formal;
		}
		return self::locale( $code );
	}

	/**
	 * Full WordPress locale for a short language code (e.g. it => it_IT), so we
	 * can load WordPress' own theme/plugin/core translations for that language.
	 */
	public static function locale( string $code ): string {
		$code = strtolower( $code );
		$map  = array(
			'en'    => 'en_US',
			'it'    => 'it_IT',
			'es'    => 'es_ES',
			'fr'    => 'fr_FR',
			'de'    => 'de_DE',
			'pt'    => 'pt_PT',
			'pt-br' => 'pt_BR',
			'nl'    => 'nl_NL',
			'ru'    => 'ru_RU',
			'pl'    => 'pl_PL',
			'sv'    => 'sv_SE',
			'da'    => 'da_DK',
			'fi'    => 'fi',
			'no'    => 'nb_NO',
			'cs'    => 'cs_CZ',
			'el'    => 'el',
			'tr'    => 'tr_TR',
			'ar'    => 'ar',
			'he'    => 'he_IL',
			'hi'    => 'hi_IN',
			'ja'    => 'ja',
			'ko'    => 'ko_KR',
			'zh'    => 'zh_CN',
			'zh-tw' => 'zh_TW',
			'uk'    => 'uk',
			'ro'    => 'ro_RO',
			'hu'    => 'hu_HU',
			'bg'    => 'bg_BG',
			'hr'    => 'hr',
			'sk'    => 'sk_SK',
			'sl'    => 'sl_SI',
			'th'    => 'th',
			'vi'    => 'vi',
			'id'    => 'id_ID',
			'ms'    => 'ms_MY',
			'fa'    => 'fa_IR',
			'bn'    => 'bn_BD',
			'ca'     => 'ca',
			'sr'     => 'sr_RS',
			'eu'     => 'eu',
			'gl'     => 'gl_ES',
			'lt'     => 'lt_LT',
			'lv'     => 'lv',
			'et'     => 'et',
			'sq'     => 'sq',
			'mk'     => 'mk_MK',
			'bs'     => 'bs_BA',
			'ka'     => 'ka_GE',
			'hy'     => 'hy',
			'az'     => 'az',
			'kk'     => 'kk',
			'ur'     => 'ur',
			'ta'     => 'ta_IN',
			'te'     => 'te',
			'mr'     => 'mr',
			'gu'     => 'gu',
			'pa'     => 'pa_IN',
			'ne'     => 'ne_NP',
			'si'     => 'si_LK',
			'sw'     => 'sw',
			'af'     => 'af',
			'tl'     => 'tl',
			'is'     => 'is_IS',
			'ga'     => 'ga',
			'cy'     => 'cy',
			'mt'     => 'mt',
			'be'     => 'bel',
			'mn'     => 'mn',
			'km'     => 'km',
			'my'     => 'my_MM',
			'am'     => 'am',
			'uz'     => 'uz_UZ',
			'lb'     => 'lb_LU',
			'eo'     => 'eo',
			'es-mx'  => 'es_MX',
			'fr-ca'  => 'fr_CA',
			'de-ch'  => 'de_CH',
		);
		return $map[ $code ] ?? $code;
	}
}
