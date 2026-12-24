<?php
/**
 * «Cart Abandonment Recovery for WooCommerce» (CartFlows) on a translated shop.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Integrations;

use TranslateRocket\Frontend\Engine;
use TranslateRocket\Frontend\FormMails;
use TranslateRocket\Plugin;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (compatibility pass, reproduced with 2.2.4): who left a cart on /de/checkout/ got the reminders in the
 * source language, with a link to the source checkout. The reminders leave hours later from a scheduled job, where no
 * page and no language exist: the language is noted with the cart, when the plugin saves it, and read back when it
 * writes the e-mail. Only the plugin's documented filters are used.
 */
class CartAbandonment {

	/** Key of the language inside the plugin's own «other_fields». */
	const FIELD = 'wcf_trr_lang';

	/** Where the reminders' wording is filed: with the shop's other e-mails. */
	const URL = '[woocommerce emails]';

	/** @var string Language of the e-mail being written ('' = source). */
	private static $lang = '';

	public static function boot(): void {
		add_filter( 'woo_ca_session_abandoned_data', array( __CLASS__, 'note_language' ), 20 );
		add_filter( 'woo_ca_recovery_email_data', array( __CLASS__, 'wording' ), 20, 2 );
		add_filter( 'wcf_ca_email_body_before_send', array( __CLASS__, 'body' ), 20 );
	}

	/**
	 * The cart is being saved from a checkout page: its language goes with it.
	 *
	 * @param mixed $row Row about to be written.
	 * @return mixed
	 */
	public static function note_language( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['other_fields'] ) ) {
			return $row;
		}
		$fields = maybe_unserialize( $row['other_fields'] );
		$router = Plugin::instance()->router();
		$lang   = (string) $router->request_language();
		if ( is_array( $fields ) && '' !== $lang && ! $router->is_default( $lang ) && in_array( $lang, $router->secondary_languages(), true ) ) {
			$fields[ self::FIELD ] = $lang;
			$row['other_fields']   = maybe_serialize( $fields );
		}
		return $row;
	}

	/**
	 * Subject and text of the reminder as the owner wrote them, before the {{…}} tags are filled in.
	 *
	 * @param mixed $data    The plugin's e-mail row.
	 * @param mixed $preview The owner is previewing the e-mail.
	 * @return mixed
	 */
	public static function wording( $data, $preview = false ) {
		self::$lang = '';
		if ( ! is_object( $data ) || ! isset( $data->email_subject, $data->email_body ) ) {
			return $data;
		}
		$fields = isset( $data->other_fields ) ? maybe_unserialize( $data->other_fields ) : array();
		$lang   = ! $preview && is_array( $fields ) && isset( $fields[ self::FIELD ] ) ? (string) $fields[ self::FIELD ] : '';
		$lang   = in_array( $lang, Plugin::instance()->router()->secondary_languages(), true ) ? $lang : '';
		$body   = html_entity_decode( (string) $data->email_body, ENT_QUOTES, 'UTF-8' ); // as the plugin does right after
		$own    = array(
			__( 'Don\'t remind me again.', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- the plugin's own words
			__( 'Item', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			__( 'Name', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			__( 'Quantity', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			__( 'Price', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			__( 'Line Subtotal', 'woo-cart-abandonment-recovery' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		);
		$subject = html_entity_decode( (string) $data->email_subject, ENT_QUOTES, 'UTF-8' );
		$out     = FormMails::template_in_language( self::URL, array( $subject, $body ), $lang, $own );
		if ( '' !== $lang ) {
			self::$lang          = $lang;
			$data->email_subject = $out[0];
			$data->email_body    = self::product_names( $out[1], $data, $lang );
		}
		return $data;
	}

	/**
	 * {{cart.product.names}} falls in the middle of a sentence («You left Olive oil in your cart»): filled in here, with
	 * the plugin's own list and each product's translated name.
	 */
	private static function product_names( string $body, object $data, string $lang ): string {
		$tag = '{{cart.product.names}}';
		if ( false === strpos( $body, $tag ) || empty( $data->cart_contents ) || ! is_callable( array( 'Cartflows_Ca_Helper', 'get_instance' ) ) || ! function_exists( 'wc_get_product' ) ) {
			return $body;
		}
		$helper = \Cartflows_Ca_Helper::get_instance();
		if ( ! is_callable( array( $helper, 'get_comma_separated_products' ) ) ) {
			return $body;
		}
		$names = array();
		foreach ( (array) maybe_unserialize( $data->cart_contents ) as $item ) {
			$product = is_array( $item ) ? wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( $item['product_id'] ?? 0 ) ) : null;
			if ( $product ) {
				$names[] = (string) $product->get_name();
			}
		}
		$list = (string) $helper->get_comma_separated_products( $data->cart_contents );
		$map  = array_filter( Strings::translate_texts( array_unique( array_filter( $names ) ), $lang ) );
		return str_replace( $tag, $map ? strtr( $list, $map ) : $list, $body );
	}

	/**
	 * The finished text: the plugin's own words in the products' table, the products' names, the links to the shop.
	 *
	 * @param mixed $html E-mail body.
	 * @return mixed
	 */
	public static function body( $html ) {
		$lang = self::$lang;
		if ( '' === $lang || ! is_string( $html ) ) {
			return $html;
		}
		self::$lang = '';
		$router     = Plugin::instance()->router();
		$home       = (string) get_option( 'home' );
		$host       = (string) wp_parse_url( $home, PHP_URL_HOST );
		$path       = rtrim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
		$html       = FormMails::known_lines_in_language( $html, $lang );
		return (string) preg_replace_callback(
			'/(<a\b[^>]*?\bhref=)(["\'])([^"\']+)\2/i',
			static function ( $m ) use ( $host, $path, $lang, $router ) {
				return $m[1] . $m[2] . Engine::localize_link( $m[3], $host, $path, $lang, $router->secondary_languages() ) . $m[2];
			},
			$html
		);
	}
}
