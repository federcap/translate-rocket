<?php
/**
 * «Publish when translated»: when is a page complete?
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Publish;

use TranslateRocket\Copies;
use TranslateRocket\Database;
use TranslateRocket\Exclusions;
use TranslateRocket\NoTranslate;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * One definition, one function, the same number everywhere (editor, list, e-mail, notice, publication):
 *
 *   a language is ready when every sentence read on the page has a translation in it.
 *
 * Same rules as the Translations screen (Strings::pages_with_stats): a sentence kept as it is counts as done, an image
 * without its own version does not count at all. With «wait for my review», machine translations must also be approved.
 * A language this page is not translated into (a visibility rule, an independent copy, an address left out of the
 * translation) has nothing to wait for.
 */
class Ready {

	/**
	 * The name a waiting page's sentences are filed under. An unpublished page has no address of its own yet; at
	 * publication they move to the final one (Wait::settle), so nothing is ever translated twice. The leading «[» is
	 * how the plugin already marks what is not a page: no search index, no «open the page» link.
	 *
	 * @param int $post_id Post.
	 */
	public static function key( int $post_id ): string {
		return '[waiting:' . $post_id . ']';
	}

	/**
	 * How complete a waiting page is.
	 *
	 * @param int      $post_id Post.
	 * @param string[] $langs   Languages that must be complete.
	 * @param bool     $review  Machine translations must be approved too.
	 * @return array{langs:array<string,array<string,mixed>>,ready:int,count:int,total:int,all:bool}
	 */
	public static function of( int $post_id, array $langs, bool $review = false ): array {
		global $wpdb;
		$hash  = Strings::url_hash( self::key( $post_id ) );
		$tt    = Database::translations_table();
		$st    = Database::strings_table();
		$oc    = Database::occurrences_table();
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$oc} o INNER JOIN {$st} st ON st.id = o.string_id WHERE o.url_hash = %s AND st.type <> 'image'", $hash ) ); // phpcs:ignore WordPress.DB
		$done  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT tr.language AS l, COUNT(*) AS n, SUM( tr.status < 2 AND ( tr.provider IS NULL OR tr.provider <> %s ) ) AS m FROM {$oc} o INNER JOIN {$st} st ON st.id = o.string_id INNER JOIN {$tt} tr ON tr.string_id = st.id WHERE o.url_hash = %s AND st.type <> 'image' AND tr.status > 0 AND tr.translation IS NOT NULL AND tr.translation <> '' GROUP BY tr.language", Strings::KEPT, $hash ) ) as $r ) { // phpcs:ignore WordPress.DB
			$done[ (string) $r->l ] = array( (int) $r->n, (int) $r->m );
		}
		$ok    = $review ? (array) get_post_meta( $post_id, Wait::APPROVED, true ) : array();
		$out   = array();
		$ready = 0;
		foreach ( $langs as $lang ) {
			$skip      = self::skipped( $post_id, $lang );
			$n         = min( $total, $done[ $lang ][0] ?? 0 );
			$to_review = 0;
			if ( $review && '' === $skip && ! empty( $done[ $lang ][1] ) && ( (string) ( $ok[ $lang ] ?? '' ) !== self::signature( $post_id, $lang ) ) ) {
				$to_review = (int) $done[ $lang ][1];
			}
			$is           = '' !== $skip || ( $total > 0 && $n >= $total && 0 === $to_review );
			$ready       += $is ? 1 : 0;
			$out[ $lang ] = array(
				'total'  => $total,
				'done'   => $n,
				'review' => $to_review,
				'skip'   => $skip,
				'ready'  => $is,
			);
		}
		return array(
			'langs' => $out,
			'ready' => $ready,
			'count' => count( $out ),
			'total' => $total,
			'all'   => count( $out ) > 0 && $ready === count( $out ),
		);
	}

	/**
	 * Why this page is not translated into a language at all ('' = it is).
	 *
	 * @param int    $post_id Post.
	 * @param string $lang    Language.
	 */
	public static function skipped( int $post_id, string $lang ): string {
		if ( Exclusions::is_excluded( $post_id, $lang ) ) {
			return 'rule';
		}
		if ( Copies::is_active( $post_id, $lang ) ) {
			return 'copy';
		}
		static $paths = array();
		if ( ! isset( $paths[ $post_id ] ) ) {
			$paths[ $post_id ] = NoTranslate::paths() ? Wait::final_path( $post_id ) : '';
		}
		return '' !== $paths[ $post_id ] && NoTranslate::path_excluded( $paths[ $post_id ] ) ? 'path' : '';
	}

	/**
	 * What an approval refers to: the translations as they are now. One of them changes, the approval no longer holds.
	 *
	 * @param int    $post_id Post.
	 * @param string $lang    Language.
	 */
	public static function signature( int $post_id, string $lang ): string {
		$all = '';
		foreach ( self::pairs( $post_id, $lang ) as $r ) {
			$all .= $r->string_id . ':' . md5( (string) $r->translation ) . '|';
		}
		return md5( $all );
	}

	/**
	 * Sentences of the waiting page with their translation, images left out.
	 *
	 * @param int    $post_id Post.
	 * @param string $lang    Language.
	 * @return array<int,object>
	 */
	public static function pairs( int $post_id, string $lang ): array {
		return array_values(
			array_filter(
				Strings::for_page_language( Strings::url_hash( self::key( $post_id ) ), $lang ),
				static function ( $r ) {
					return 'image' !== (string) $r->type;
				}
			)
		);
	}
}
