<?php
/**
 * Reading a page the way a visitor who is not logged in sees it.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Text is collected while an administrator looks at a page. But an
 * administrator is logged in, and a logged-in reader is shown a different page:
 * no login or registration form (Ultimate Member, bbPress, WooCommerce «My
 * account»), no «You must be logged in to reply», no e-mail field on the
 * review form, no guest-checkout note. Those words were never collected, so on
 * /it/ every visitor saw them in the source language — exactly the visitors
 * they were written for (found with the plugin probes, 29/09/2026).
 *
 * So after an administrator has read a page, the site reads the same page
 * once more by itself, as a guest (a server-side request with no cookies), with
 * a signed, short-lived, page-bound token that lets that one request collect.
 * Once a day per page, in the background: the administrator never waits.
 */
class GuestScan {

	/**
	 * Query parameter carrying the token.
	 */
	const PARAM = 'trr_guest';

	/**
	 * Whether this request is the site reading a page as a guest.
	 *
	 * @var bool|null
	 */
	private static $active = null;

	/**
	 * The token for a path, valid this hour and the next.
	 *
	 * @param string $path Clean path of the page ('/rooms/').
	 * @param int    $hour Hour bucket (default: now).
	 */
	private static function token( string $path, int $hour = 0 ): string {
		$hour = $hour > 0 ? $hour : (int) floor( time() / HOUR_IN_SECONDS );
		return substr( wp_hash( 'trrocket_guest|' . $path . '|' . $hour, 'nonce' ), 0, 20 );
	}

	/**
	 * Is this the site's own guest read of the current page?
	 */
	public static function active(): bool {
		if ( null !== self::$active ) {
			return self::$active;
		}
		self::$active = \TranslateRocket\Publish\Reader::active(); // «Publish when translated» reads an unpublished page the same way
		if ( self::$active ) {
			return true;
		}
		if ( empty( $_GET[ self::PARAM ] ) || is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification -- the value is itself a signed token.
			return false;
		}
		$given = (string) sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$path  = Plugin::instance()->router()->current_clean_path();
		$hour  = (int) floor( time() / HOUR_IN_SECONDS );
		foreach ( array( $hour, $hour - 1 ) as $h ) {
			if ( hash_equals( self::token( $path, $h ), $given ) ) {
				self::$active = true;
				break;
			}
		}
		if ( self::$active && function_exists( 'nocache_headers' ) ) {
			nocache_headers(); // Never let a host cache keep this variant.
		}
		return self::$active;
	}

	/**
	 * The pages «Translate my site» reads, ready for the administrator's browser.
	 *
	 * 1.8.77 (7/12/2026, «Send the error»: «reading found no text, 54 pages listed», Really Simple SSL on the site;
	 * reproduced with the site address on another origin than the dashboard): the browser opens every page, and the
	 * page collects because the reader is logged in. When the site address is on another origin than this dashboard
	 * (http and https, with or without www, another host), the browser sends no login cookie and nothing is collected.
	 * Then each address carries the signed guest token of its page, so that one visit collects without the login,
	 * and an http address is asked over https when the dashboard is on https (the browser would block it).
	 *
	 * @param string[] $urls Addresses on the site.
	 * @return string[]
	 */
	public static function for_reader( array $urls ): array {
		$home  = (string) get_option( 'home' );
		$hp    = wp_parse_url( $home );
		$host  = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';
		$here  = ( is_ssl() ? 'https' : 'http' ) . '://' . $host;
		$there = strtolower( ( $hp['scheme'] ?? 'http' ) . '://' . ( $hp['host'] ?? '' ) . ( isset( $hp['port'] ) ? ':' . $hp['port'] : '' ) );
		if ( '' === $host || $here === $there ) {
			return $urls;
		}
		$base = isset( $hp['path'] ) ? rtrim( (string) $hp['path'], '/' ) : '';
		$out  = array();
		foreach ( $urls as $u ) {
			$u    = (string) $u;
			$path = (string) wp_parse_url( $u, PHP_URL_PATH );
			$path = '' === $path ? '/' : $path;
			if ( '' !== $base && 0 === strpos( $path, $base ) ) {
				$path = substr( $path, strlen( $base ) );
			}
			$path = '/' . ltrim( $path, '/' );
			if ( is_ssl() && 0 === strpos( $u, 'http://' ) ) {
				$u = 'https://' . substr( $u, 7 );
			}
			$out[] = add_query_arg( self::PARAM, self::token( $path ), $u );
		}
		return $out;
	}

	/**
	 * Book the guest read of a page an administrator has just read.
	 *
	 * @param string $path Clean path of the page.
	 */
	public static function schedule( string $path ): void {
		if ( '' === $path || self::active() || ! is_user_logged_in() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		/**
		 * Whether the site should read a page as a guest after an administrator read it.
		 *
		 * @param bool   $do   Default true.
		 * @param string $path The page.
		 */
		if ( ! apply_filters( 'trrocket_guest_scan', true, $path ) ) {
			return;
		}
		$key = 'trrocket_gs_' . md5( $path );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, DAY_IN_SECONDS );
		// The source-language address: home_url() carries /it/ when this runs on a translated page (25/10/2026).
		$url = add_query_arg( self::PARAM, self::token( $path ), rtrim( (string) get_option( 'home' ), '/' ) . '/' . ltrim( $path, '/' ) );
		wp_remote_get(
			$url,
			array(
				'timeout'    => 0.01,
				'blocking'   => false,
				'sslverify'  => apply_filters( 'https_local_ssl_verify', false ), // the site calling itself, as WordPress does for its cron
				'cookies'    => array(),
				'user-agent' => 'TranslateRocket guest scan',
			)
		);
	}
}
