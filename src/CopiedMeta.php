<?php
/**
 * A page duplicated by another plugin does not take along what belongs to one page only.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/**
 * 24/12/2026 (Duplicate Page, Post Duplicator and Duplicate Post, reproduced): «duplicate this page» copies every meta
 * of a page, ours too. The new page got the SAME translated address as the original — /de/unsere-zimmer/ always opens
 * the original, so the new page could not be reached in German — and the same independent copy: /de/ of the new page
 * showed the original's copy, and «delete the copy» on the new page deleted the original's.
 *
 * While another plugin writes one of those values on a post, it is refused if it still belongs to another post. The new
 * page starts with its own address and the normal translation; what is a setting (languages a page is hidden in…) is
 * copied as before. An import or a restore into a site where the original is not there writes everything.
 */
class CopiedMeta {

	public static function boot(): void {
		add_filter( 'add_post_metadata', array( __CLASS__, 'guard' ), 10, 4 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'guard' ), 10, 4 );
	}

	/**
	 * @param null|bool $check   Null lets WordPress write the value.
	 * @param int       $post_id Post being written.
	 * @param string    $key     Meta key.
	 * @param mixed     $value   Value (slashed or not: ours are addresses, numbers and language codes).
	 * @return null|bool
	 */
	public static function guard( $check, $post_id, $key, $value ) {
		if ( null !== $check || Slugs::$writing || ! is_string( $key ) || 0 !== strpos( $key, '_trrocket_' ) || ! is_scalar( $value ) || '' === (string) $value ) {
			return $check;
		}
		$post_id = (int) $post_id;
		// «made from the title», «copy in use», «copy up to date»: they mean nothing without the value they speak of.
		foreach ( array( AutoSlugs::AUTO => Slugs::META_PREFIX, Copies::META_ACTIVE => Copies::META_COPY, Copies::META_SYNCED => Copies::META_COPY ) as $mark => $of ) {
			if ( 0 === strpos( $key, $mark ) ) {
				return '' === (string) get_post_meta( $post_id, $of . substr( $key, strlen( $mark ) ), true ) ? false : $check;
			}
		}
		if ( Copies::META_SOURCE === $key ) {
			return self::other_copy( $post_id, (int) $value ) ? false : $check;
		}
		if ( ( Copies::META_LANG !== $key && 0 === strpos( $key, Copies::META_COPY ) ) || 0 === strpos( $key, Slugs::META_PREFIX ) || 0 === strpos( $key, Slugs::OLD_PREFIX ) ) {
			return self::taken( $post_id, $key, (string) $value ) ? false : $check;
		}
		return $check;
	}

	/**
	 * Another post of the same type, not in the Trash, already has this very value.
	 */
	private static function taken( int $post_id, string $key, string $value ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND m.post_id <> %d AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND p.post_type = %s LIMIT 1", $key, $value, $post_id, (string) get_post_type( $post_id ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The page this post says it is a copy of has its own copies, and this post is not one of them.
	 */
	private static function other_copy( int $post_id, int $source_id ): bool {
		$altre = false;
		foreach ( (array) get_post_meta( $source_id ) as $k => $v ) {
			if ( preg_match( '/^' . preg_quote( Copies::META_COPY, '/' ) . '(?!active_|synced_|source$|lang$)/', (string) $k ) ) {
				if ( in_array( (string) $post_id, array_map( 'strval', (array) $v ), true ) ) {
					return false;
				}
				$altre = true;
			}
		}
		return $altre;
	}
}
