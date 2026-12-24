<?php
/**
 * Find and replace in the saved translations: look, preview, replace, undo — in steps.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket;

use TranslateRocket\Frontend\InlineText;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico). Phase 1: the translations already saved.
 *
 * How it works: the translations are read a block at a time by id; each one the rule changes is remembered as «row id +
 * fingerprint», so the preview knows the exact number. Replacing goes through the same list with the same function: a row
 * whose fingerprint is no longer the same was changed by someone in the meantime and is left alone, and counted.
 *
 * What a replaced sentence keeps: its status and its engine. A sentence DeepL translated is still DeepL's work with one
 * word corrected: marking ten thousand of them «by hand» would hide them from the next replacement and falsify «who
 * translated this page». Only the text and the date change. Whoever keeps a history (Premium, Labs) is told
 * that a person did it: «manual» in the announcement, never the engine's name — that would add characters to the
 * month's spending of a paid engine that was not asked anything.
 *
 * Addresses: page addresses live elsewhere and are not touched. A category's address follows its translated name
 * (TermSlugs): the name it was made from is updated together with the sentence, so the address stays.
 *
 * Everything this class remembers is in options of its own, read and written directly: a preview of 100,000 rows in the
 * object cache would throw out everything else, and after an interrupted request the cache could be ahead of the
 * database.
 *
 * Phase 2 (formatted text and HTML, applied to the page) fits beside it: a record of OPS has a «kind» («saved» here), and
 * the rules on the page will be a list of their own, since they are switched on and off instead of being carried out.
 */
final class FindReplace {

	const JOB  = 'trrocket_fr_job';   // the search, replacement or undo in progress (one per site)
	const PICK = 'trrocket_fr_pick';  // which rows of the preview were left out, or the only ones wanted
	const HITS = 'trrocket_fr_hits_'; // <n>: rows of the preview: [ row id, fingerprint ]
	const OPS  = 'trrocket_fr_ops';   // the latest replacements, newest first
	const UNDO = 'trrocket_fr_undo_'; // <operation>_<n>: what the rows were before
	const LOCK = 'trrocket_fr_lock';
	const HOOK = 'trrocket_fr_resume'; // WP-Cron: goes on when the page was closed

	const KIND  = 'saved';
	const CHUNK = 500;    // translations read per query
	const PART  = 500;    // rows per part, at most
	const BYTES = 300000; // text per part, about
	const KEEP  = 5;      // replacements that can be undone
	const PER   = 50;     // rows per page of the preview

	/** @var array<string,array> The translated names the category addresses were made from, read once per step. */
	private static $names_of = array();

	public static function boot(): void {
		add_action( self::HOOK, array( __CLASS__, 'resume' ) );
	}

	/**
	 * The languages a replacement can work on.
	 *
	 * @return string[]
	 */
	public static function languages(): array {
		$s   = Settings::get();
		$src = (string) ( $s['source_language'] ?? '' );
		return array_values(
			array_filter(
				array_map( 'strval', (array) ( $s['target_languages'] ?? array() ) ),
				static function ( $l ) use ( $src ) {
					return '' !== $l && $l !== $src;
				}
			)
		);
	}

	/* ------------------------------------------------------------------------------ the search */

	/**
	 * Start looking. The preview before this one is forgotten; a replacement in progress is not.
	 *
	 * @param array<string,mixed> $in find, replace, case, whole, manual, lang ('' = all), page (url hash, '' = all).
	 * @return string '' or why not: 'busy', 'lang', or a reason of FindText::refuse().
	 */
	public static function start( array $in ): string {
		return self::alone( static fn() => self::start_now( $in ) );
	}

	private static function start_now( array $in ): string {
		global $wpdb;
		$job = self::load( self::JOB );
		if ( is_array( $job ) && in_array( $job['state'], array( 'applying', 'undoing' ), true ) ) {
			return 'busy';
		}
		$rule = FindText::rule( $in );
		$no   = FindText::refuse( $rule );
		if ( '' !== $no ) {
			return $no;
		}
		$all  = self::languages();
		$lang = (string) ( $in['lang'] ?? '' );
		if ( ! $all || ( '' !== $lang && ! in_array( $lang, $all, true ) ) ) {
			return 'lang';
		}
		$page           = preg_match( '/^[0-9a-f]{40}$/', (string) ( $in['page'] ?? '' ) ) ? (string) $in['page'] : '';
		$rule['lang']   = $lang;
		$rule['page']   = $page;
		$rule['manual'] = ! empty( $in['manual'] );
		self::forget_preview();
		self::store(
			self::JOB,
			array(
				'id'       => self::new_id(),
				'state'    => 'scanning',
				'user'     => get_current_user_id(),
				'rule'     => $rule,
				'langs'    => '' !== $lang ? array( $lang ) : $all,
				'after'    => 0,
				'max'      => (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Database::translations_table() ), // phpcs:ignore WordPress.DB
				'read'     => 0,
				'hits'     => array(), // rows per part
				'n'        => array( 'rows' => 0, 'words' => 0, 'manual' => 0, 'split' => 0, 'inside' => 0, 'code' => 0, 'empty' => 0 ),
				'examples' => array(),
				'at'       => time(),
			)
		);
		return '';
	}

	/**
	 * What the rule does to a translation, with everything a saved translation must respect.
	 *
	 * @return array As FindText::change().
	 */
	public static function evaluate( string $text, string $lang, array $rule, string $source ): array {
		$r = FindText::change( $text, $lang, $rule, $source );
		if ( $r['n'] < 1 ) {
			return $r;
		}
		$new = Script::apply( $lang, $r['text'], $source ); // the alphabet chosen for the language, as on every save
		if ( $new === $text ) {
			$r['n'] = 0;
			return $r;
		}
		if ( InlineText::has_parts( $source ) && InlineText::parts_ok( $source, $text ) && ! InlineText::parts_ok( $source, $new ) ) {
			$r['n']   = 0;
			$r['why'] = 'code';
			return $r;
		}
		$r['text'] = $new;
		return $r;
	}

	/**
	 * Look for at most $budget seconds.
	 *
	 * @return array The job.
	 */
	private static function scan_step( array $job, float $budget ): array {
		global $wpdb;
		$tra    = Database::translations_table();
		$str    = Database::strings_table();
		$occ    = Database::occurrences_table();
		$t0     = microtime( true );
		$rule   = $job['rule'];
		$wanted = array_flip( $job['langs'] );
		$where  = 'id > %d AND id <= %d';
		$more   = array();
		if ( '' !== $rule['lang'] ) {
			$where .= ' AND language = %s';
			$more[] = $rule['lang'];
		}
		if ( '' !== $rule['page'] ) {
			$where .= " AND string_id IN ( SELECT o.string_id FROM {$occ} o WHERE o.url_hash = %s )";
			$more[] = $rule['page'];
		}
		$part  = array();
		$bytes = 0;
		$done  = false;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, string_id, language, translation, status FROM {$tra} WHERE {$where} ORDER BY id LIMIT %d", array_merge( array( $job['after'], $job['max'] ), $more, array( self::CHUNK ) ) ) ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one query per block of 500 rows, inside a step of a few seconds
			$maybe = array();
			foreach ( $rows as $t ) {
				$job['after'] = (int) $t->id;
				if ( (int) $t->status < 1 || '' === (string) $t->translation || ! isset( $wanted[ (string) $t->language ] ) ) {
					continue;
				}
				if ( FindText::may( (string) $t->translation, (string) $t->language, $rule ) ) {
					$maybe[] = $t;
				}
			}
			$job['read'] += count( $rows );
			if ( $maybe ) {
				$src = array();
				$ids = array_values( array_unique( array_map( static fn( $t ) => (int) $t->string_id, $maybe ) ) );
				$ph  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, original, type FROM {$str} WHERE id IN ({$ph})", $ids ) ) as $o ) { // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one query per block of 500 rows
					$src[ (int) $o->id ] = $o;
				}
				foreach ( $maybe as $t ) {
					$o = $src[ (int) $t->string_id ] ?? null;
					if ( ! $o || 'image' === $o->type ) {
						continue; // the address of a picture is not text
					}
					$r = self::evaluate( (string) $t->translation, (string) $t->language, $rule, (string) $o->original );
					if ( $r['n'] > 0 ) {
						if ( (int) $t->status >= 2 && ! $rule['manual'] ) {
							++$job['n']['manual'];
							continue;
						}
						$part[]             = array( (int) $t->id, self::print_of( (int) $t->status, (string) $t->translation ) );
						$bytes             += strlen( (string) $t->translation );
						$job['n']['words'] += $r['n'];
						++$job['n']['rows'];
						if ( $r['split'] ) {
							self::example( $job, 'split', $t ); // some changed, one cut by a tag: said, because it stays on the page
						}
						if ( count( $part ) >= self::PART || $bytes >= self::BYTES ) {
							self::add_part( $job, $part );
							$bytes = 0;
						}
						continue;
					}
					$why = '' !== $r['why'] ? $r['why'] : ( $r['split'] ? 'split' : ( $r['inside'] ? 'inside' : '' ) );
					self::example( $job, $why, $t );
				}
			}
			$done = count( $rows ) < self::CHUNK;
		} while ( ! $done && microtime( true ) - $t0 < $budget );
		if ( $part ) {
			self::add_part( $job, $part );
		}
		if ( $done ) {
			$job['state'] = 'ready';
		}
		$job['at'] = time();
		self::store( self::JOB, $job );
		return $job;
	}

	private static function add_part( array &$job, array &$part ): void {
		self::store( self::HITS . count( $job['hits'] ), $part );
		$job['hits'][] = count( $part );
		$part          = array();
	}

	/**
	 * A sentence left alone, and why: counted, and the first few shown.
	 */
	private static function example( array &$job, string $why, $row ): void {
		if ( ! isset( $job['n'][ $why ] ) ) {
			return;
		}
		++$job['n'][ $why ];
		$have = count( array_filter( $job['examples'], static fn( $e ) => $e[0] === $why ) );
		if ( $have < 10 ) {
			$job['examples'][] = array( $why, (int) $row->id );
		}
	}

	/**
	 * The fingerprint of a row: its text, byte by byte, and its status.
	 */
	private static function print_of( int $status, string $text ): string {
		return substr( md5( $status . '|' . $text ), 0, 20 );
	}

	/* ------------------------------------------------------------------------------ the preview */

	/**
	 * Some rows of the preview, with the text before and after.
	 *
	 * @return array<int,array{id:int,lang:string,source:string,before:string,after:string,status:int,changed:bool}>
	 */
	public static function preview( array $job, int $offset, int $limit = self::PER ): array {
		$want = array();
		$at   = 0;
		foreach ( (array) $job['hits'] as $k => $n ) {
			if ( $at + $n > $offset ) {
				foreach ( (array) self::load( self::HITS . $k ) as $i => $h ) {
					if ( $at + $i >= $offset && count( $want ) < $limit ) {
						$want[ (int) $h[0] ] = (string) $h[1];
					}
				}
			}
			$at += $n;
			if ( count( $want ) >= $limit ) {
				break;
			}
		}
		$out = array();
		foreach ( self::rows( array_keys( $want ) ) as $id => $t ) {
			$r        = self::evaluate( (string) $t->translation, (string) $t->language, $job['rule'], (string) $t->original );
			$out[]    = array(
				'id'      => $id,
				'lang'    => (string) $t->language,
				'source'  => (string) $t->original,
				'before'  => $r['n'] ? $r['before'] : (string) $t->translation,
				'after'   => $r['n'] ? $r['after'] : (string) $t->translation,
				'status'  => (int) $t->status,
				'changed' => self::print_of( (int) $t->status, (string) $t->translation ) !== $want[ $id ],
			);
		}
		return $out;
	}

	/**
	 * The rows with these ids, in this order, with their original.
	 *
	 * @param int[] $ids Row ids of the translations table.
	 * @return array<int,object>
	 */
	public static function rows( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$tra = Database::translations_table();
		$str = Database::strings_table();
		$ph  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$by  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT tr.id, tr.string_id, tr.language, tr.translation, tr.status, tr.provider, tr.updated_at, st.original, st.type FROM {$tra} tr INNER JOIN {$str} st ON st.id = tr.string_id WHERE tr.id IN ({$ph})", $ids ) ) as $r ) { // phpcs:ignore WordPress.DB
			$by[ (int) $r->id ] = $r;
		}
		$out = array();
		foreach ( $ids as $id ) {
			if ( isset( $by[ $id ] ) ) {
				$out[ $id ] = $by[ $id ];
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------------------ the replacement */

	/**
	 * Start replacing what the preview showed.
	 *
	 * @param string $id   The preview the person was looking at.
	 * @param string $mode 'except' (all but these rows) or 'only' (these rows).
	 * @param int[]  $ids  Row ids.
	 * @return string '' or why not: 'gone' (another search was made since), 'none'.
	 */
	public static function apply( string $id, string $mode, array $ids ): string {
		return self::alone( static fn() => self::apply_now( $id, $mode, $ids ) );
	}

	private static function apply_now( string $id, string $mode, array $ids ): string {
		$job = self::load( self::JOB );
		if ( ! is_array( $job ) || $id !== $job['id'] || 'ready' !== $job['state'] ) {
			return 'gone';
		}
		$ids = array_fill_keys( array_filter( array_map( 'intval', $ids ) ), 1 );
		if ( $job['n']['rows'] < 1 || ( 'only' === $mode && ! $ids ) ) {
			return 'none';
		}
		self::store( self::PICK, array( 'mode' => 'only' === $mode ? 'only' : 'except', 'ids' => $ids ) );
		$ops = self::operations();
		$ops = array(
			$id => array(
				'id'      => $id,
				'kind'    => self::KIND,
				'rule'    => $job['rule'],
				'when'    => time(),
				'user'    => get_current_user_id(),
				'parts'   => 0,
				'changed' => 0,
				'langs'   => array(),
			),
		) + $ops;
		foreach ( array_slice( $ops, self::KEEP, null, true ) as $old => $info ) {
			self::drop_undo( (string) $old, (int) $info['parts'] );
			unset( $ops[ $old ] );
		}
		self::store( self::OPS, $ops );
		$job['state'] = 'applying';
		$job['user']  = get_current_user_id();
		$job['part']  = 0;
		$job['done']  = array( 'changed' => 0, 'words' => 0, 'skipped' => 0, 'left' => 0 );
		$job['touched'] = array();
		$job['at']    = time();
		self::store( self::JOB, $job );
		self::come_back();
		return '';
	}

	/**
	 * Replace for at most $budget seconds: one part of the preview at a time, all or nothing.
	 */
	private static function apply_step( array $job, float $budget ): array {
		global $wpdb;
		$tra  = Database::translations_table();
		$t0   = microtime( true );
		$pick = self::load( self::PICK );
		$pick = is_array( $pick ) ? $pick : array( 'mode' => 'except', 'ids' => array() );
		$ops  = self::operations();
		$turn = 0;
		while ( $job['part'] < count( $job['hits'] ) && ( 0 === $turn++ || microtime( true ) - $t0 < $budget ) ) {
			$k     = (int) $job['part'];
			$name  = self::UNDO . $job['id'] . '_' . $k;
			$hits  = array();
			foreach ( (array) self::load( self::HITS . $k ) as $h ) {
				if ( ( 'only' === $pick['mode'] ) === isset( $pick['ids'][ (int) $h[0] ] ) ) {
					$hits[ (int) $h[0] ] = (string) $h[1];
				} else {
					++$job['done']['left'];
				}
			}
			// On tables without transactions an interrupted request may have done this part halfway: what it did is written
			// in the undo of the part, and counts as done.
			$undo  = array();
			$prev  = self::load( $name );
			$prev  = is_array( $prev ) ? array_column( $prev, null, 0 ) : array();
			$todo  = array();
			$rows  = self::rows( array_keys( $hits ) );
			foreach ( $hits as $id => $print ) {
				$t = $rows[ $id ] ?? null;
				if ( $t && isset( $prev[ $id ] ) && md5( (string) $t->translation ) === $prev[ $id ][7] ) {
					$undo[ $id ] = $prev[ $id ];
					++$job['done']['changed'];
					$job['touched'][ (string) $t->language ] = 1;
					continue;
				}
				if ( ! $t || self::print_of( (int) $t->status, (string) $t->translation ) !== $print ) {
					++$job['done']['skipped'];
					continue;
				}
				$r = self::evaluate( (string) $t->translation, (string) $t->language, $job['rule'], (string) $t->original );
				if ( $r['n'] < 1 ) {
					++$job['done']['skipped']; // the original sentence was changed meanwhile
					continue;
				}
				$todo[ $id ] = array( $t, $r['text'], $r['n'] );
				$undo[ $id ] = array( $id, (int) $t->string_id, (string) $t->language, (string) $t->translation, (int) $t->status, $t->provider, $t->updated_at, md5( $r['text'] ) );
			}
			$now = current_time( 'mysql' );
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one transaction per part of 500 rows
			try {
				self::store( $name, array_values( $undo ) );
				$names = array();
				$lost  = false;
				foreach ( $todo as $id => list( $t, $new, $words ) ) {
					// Only if it is still the row just read: someone may have saved it in this very moment.
					if ( ! self::write( $t, $new, (int) $t->status, $t->provider, $now, 'find-replace' ) ) {
						++$job['done']['skipped'];
						unset( $undo[ $id ] );
						$lost = true;
						continue;
					}
					++$job['done']['changed'];
					$job['done']['words']                   += $words;
					$job['touched'][ (string) $t->language ] = 1;
					$names[ (string) $t->language ][ (string) $t->translation ] = $new;
				}
				self::addresses_stay( $names );
				if ( $lost ) {
					self::store( $name, array_values( $undo ) );
				}
				$job['part'] = $k + 1;
				$job['at']   = time();
				if ( isset( $ops[ $job['id'] ] ) ) {
					$ops[ $job['id'] ]['parts']   = $k + 1;
					$ops[ $job['id'] ]['changed'] = $job['done']['changed'];
					$ops[ $job['id'] ]['langs']   = array_keys( $job['touched'] );
					self::store( self::OPS, $ops );
				}
				self::store( self::JOB, $job );
				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one transaction per part
			} catch ( \Throwable $e ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: leaves the loop
				throw $e;
			}
		}
		return $job['part'] >= count( $job['hits'] ) ? self::finish( $job ) : $job;
	}

	/**
	 * One row written, only if it is still as it was read; whoever keeps a history is told.
	 *
	 * @param object      $t        The row as it was read.
	 * @param string      $new      Text.
	 * @param int         $status   Status.
	 * @param string|null $provider Engine.
	 * @param string|null $date     Date.
	 * @param string      $what     find-replace | find-replace-undo.
	 */
	private static function write( $t, string $new, int $status, $provider, $date, string $what ): bool {
		global $wpdb;
		$set  = 'translation = %s, status = %d';
		$args = array( $new, $status );
		foreach ( array( 'provider' => $provider, 'updated_at' => $date ) as $col => $v ) {
			if ( null === $v ) {
				$set .= ", {$col} = NULL";
			} else {
				$set   .= ", {$col} = %s";
				$args[] = (string) $v;
			}
		}
		$where = 'id = %d AND status = %d AND translation = %s';
		array_push( $args, (int) $t->id, (int) $t->status, (string) $t->translation );
		if ( null === $t->updated_at ) {
			$where .= ' AND updated_at IS NULL';
		} else {
			$where .= ' AND updated_at = %s';
			$args[] = (string) $t->updated_at;
		}
		$ok = $wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::translations_table() . " SET {$set} WHERE {$where}", $args ) ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one write per changed row, 500 per transaction
		if ( 1 !== (int) $ok ) {
			return false;
		}
		if ( has_action( 'trrocket_translation_changed' ) ) {
			/** This action is documented in src/Strings.php. */
			do_action(
				'trrocket_translation_changed',
				(int) $t->string_id,
				(string) $t->language,
				array( 'translation' => (string) $t->translation, 'status' => (int) $t->status, 'provider' => (string) $t->provider ),
				// «manual»: a person did it, no engine was asked (see the top of this class). The row keeps «row_provider».
				array( 'translation' => $new, 'status' => $status, 'provider' => 'manual', 'row_provider' => (string) $provider, 'action' => $what )
			);
		}
		return true;
	}

	/**
	 * The address of a category follows the translated name it was made from: here only the words change, so the name is
	 * updated too and the address stays the one search engines know.
	 *
	 * @param array<string,array<string,string>> $names Language => text before => text now.
	 */
	private static function addresses_stay( array $names ): void {
		global $wpdb;
		foreach ( $names as $lang => $list ) {
			$lang = (string) $lang;
			if ( ! isset( self::$names_of[ $lang ] ) ) {
				self::$names_of[ $lang ] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s", TermSlugs::FROM_PREFIX . $lang ) ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: once per language in a step
			}
			foreach ( self::$names_of[ $lang ] as $m ) {
				if ( isset( $list[ $m->meta_value ] ) ) {
					$m->meta_value = $list[ $m->meta_value ];
					$wpdb->update( $wpdb->termmeta, array( 'meta_value' => $m->meta_value ), array( 'meta_id' => (int) $m->meta_id ) ); // phpcs:ignore WordPress.DB
					wp_cache_delete( (int) $m->term_id, 'term_meta' );
				}
			}
		}
	}

	/* ------------------------------------------------------------------------------ the way back */

	/**
	 * Start putting a replacement back.
	 *
	 * @return string '' or why not: 'busy', 'gone'.
	 */
	public static function undo( string $id ): string {
		return self::alone( static fn() => self::undo_now( $id ) );
	}

	private static function undo_now( string $id ): string {
		$job = self::load( self::JOB );
		if ( is_array( $job ) && in_array( $job['state'], array( 'applying', 'undoing' ), true ) ) {
			return 'busy';
		}
		$ops = self::operations();
		if ( ! isset( $ops[ $id ] ) || self::KIND !== $ops[ $id ]['kind'] ) {
			return 'gone';
		}
		self::forget_preview();
		self::store(
			self::JOB,
			array(
				'id'      => $id,
				'state'   => 'undoing',
				'user'    => get_current_user_id(),
				'rule'    => $ops[ $id ]['rule'],
				'part'    => 0,
				'parts'   => (int) $ops[ $id ]['parts'],
				'done'    => array( 'changed' => 0, 'skipped' => 0 ),
				'touched' => array(),
				'at'      => time(),
			)
		);
		self::come_back();
		return '';
	}

	/**
	 * Put back for at most $budget seconds. A row someone changed after the replacement stays as it is.
	 */
	private static function undo_step( array $job, float $budget ): array {
		global $wpdb;
		$t0   = microtime( true );
		$turn = 0;
		while ( $job['part'] < $job['parts'] && ( 0 === $turn++ || microtime( true ) - $t0 < $budget ) ) {
			$name  = self::UNDO . $job['id'] . '_' . (int) $job['part'];
			$list  = (array) self::load( $name );
			$rows  = self::rows( array_map( static fn( $u ) => is_array( $u ) ? (int) $u[0] : 0, $list ) );
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one transaction per part
			try {
				$names = array();
				foreach ( $list as $u ) {
					if ( ! is_array( $u ) ) {
						continue;
					}
					$t = $rows[ (int) $u[0] ] ?? null;
					if ( $t && (string) $t->translation === (string) $u[3] && (int) $t->status === (int) $u[4] && (string) $t->updated_at === (string) $u[6] ) {
						++$job['done']['changed']; // put back by a request that was interrupted
						$job['touched'][ (string) $t->language ] = 1;
						continue;
					}
					$ours = $t && md5( (string) $t->translation ) === $u[7] && (int) $t->status === (int) $u[4] && (string) $t->provider === (string) $u[5];
					if ( ! $ours || ! self::write( $t, (string) $u[3], (int) $u[4], $u[5], $u[6], 'find-replace-undo' ) ) {
						++$job['done']['skipped'];
						continue;
					}
					++$job['done']['changed'];
					$job['touched'][ (string) $t->language ] = 1;
					$names[ (string) $t->language ][ (string) $t->translation ] = (string) $u[3];
				}
				self::addresses_stay( $names );
				++$job['part'];
				$job['at'] = time();
				self::store( self::JOB, $job );
				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one transaction per part
			} catch ( \Throwable $e ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: leaves the loop
				throw $e;
			}
		}
		return $job['part'] >= $job['parts'] ? self::finish( $job ) : $job;
	}

	/* ------------------------------------------------------------------------------ steps, end, locks */

	/**
	 * The work in progress, or its outcome.
	 */
	public static function job(): ?array {
		$job = self::load( self::JOB );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * The latest replacements, newest first.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function operations(): array {
		$ops = self::load( self::OPS );
		return is_array( $ops ) ? $ops : array();
	}

	/**
	 * Go on with whatever is in progress, for at most $budget seconds.
	 *
	 * @return array|null The job; null when there is none. With 'wait' when another request is working on it.
	 */
	public static function step( float $budget = 5.0 ): ?array {
		$mine = self::lock();
		if ( '' === $mine ) {
			$job = self::job();
			return $job ? array_merge( $job, array( 'wait' => true ) ) : null;
		}
		self::$names_of = array();
		try {
			$job = self::job();
			if ( $job && 'scanning' === $job['state'] ) {
				$job = self::scan_step( $job, $budget );
			} elseif ( $job && 'applying' === $job['state'] ) {
				$job = self::apply_step( $job, $budget );
			} elseif ( $job && 'undoing' === $job['state'] ) {
				$job = self::undo_step( $job, $budget );
			}
			return $job;
		} finally {
			self::unlock( $mine );
		}
	}

	/**
	 * Everything in one go (WP-CLI, checks).
	 */
	public static function run(): ?array {
		do {
			$job = self::step( 30 );
		} while ( $job && empty( $job['wait'] ) && in_array( $job['state'], array( 'scanning', 'applying', 'undoing' ), true ) );
		return $job;
	}

	/**
	 * Stop: a search is dropped; a replacement ends here, and what it changed can be undone. An undo is not stopped.
	 */
	public static function stop(): bool {
		$mine = self::lock();
		if ( '' === $mine ) {
			return false;
		}
		try {
			$job = self::job();
			if ( $job && 'applying' === $job['state'] ) {
				$job['stopped'] = true;
				self::finish( $job );
			} elseif ( $job && 'undoing' !== $job['state'] ) {
				self::forget_preview();
				self::drop( array( self::JOB ) );
			}
			return true;
		} finally {
			self::unlock( $mine );
		}
	}

	/**
	 * The end: the maps of the languages touched and the page caches are emptied, once.
	 */
	private static function finish( array $job ): array {
		$undone = 'undoing' === $job['state'];
		foreach ( array_keys( $job['touched'] ) as $lang ) {
			Strings::flush_maps( (string) $lang );
		}
		if ( $job['touched'] ) {
			Cache::flush();
		}
		$ops = self::operations();
		if ( $undone || $job['done']['changed'] < 1 ) {
			self::drop_undo( $job['id'], $undone ? (int) $job['parts'] : (int) $job['part'] );
			unset( $ops[ $job['id'] ] );
			self::store( self::OPS, $ops );
		}
		$end = array(
			'id'      => $job['id'],
			'state'   => 'done',
			'user'    => (int) $job['user'],
			'undone'  => $undone,
			'stopped' => ! empty( $job['stopped'] ),
			'rule'    => $job['rule'],
			'done'    => $job['done'],
			'at'      => time(),
		);
		self::store( self::JOB, $end );
		self::forget_preview();
		wp_clear_scheduled_hook( self::HOOK );
		return $end;
	}

	/** The page may be closed: in two minutes WP-Cron looks whether there is work left. */
	private static function come_back(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * WP-Cron: a replacement the person confirmed is finished even with the page closed. A search is not: nobody is
	 * waiting for it.
	 */
	public static function resume(): void {
		$job = self::job();
		if ( ! $job || ! in_array( $job['state'], array( 'applying', 'undoing' ), true ) ) {
			return;
		}
		if ( time() - (int) $job['at'] >= 30 ) {
			$before = get_current_user_id();
			if ( user_can( (int) $job['user'], 'manage_options' ) ) {
				wp_set_current_user( (int) $job['user'] ); // whoever keeps a history writes who asked for it
			}
			try {
				$job = self::step( 20 );
			} finally {
				wp_set_current_user( $before );
			}
		}
		if ( $job && 'done' !== $job['state'] ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	private static function forget_preview(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name = %s", $wpdb->esc_like( self::HITS ) . '%', self::PICK ) ); // phpcs:ignore WordPress.DB
	}

	private static function drop_undo( string $id, int $parts ): void {
		$names = array();
		for ( $i = 0; $i <= $parts; $i++ ) {
			$names[] = self::UNDO . $id . '_' . $i;
		}
		self::drop( $names );
	}

	private static function new_id(): string {
		return substr( md5( microtime( true ) . '|' . wp_rand() ), 0, 12 );
	}

	/**
	 * One request at a time: two open tabs, or WP-Cron and the page, must not do the same part twice.
	 */
	private static function lock(): string {
		global $wpdb;
		$mine = ( time() + 90 ) . '.' . wp_rand();
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, $mine ) ) ) { // phpcs:ignore WordPress.DB
			return $mine;
		}
		$old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) ); // phpcs:ignore WordPress.DB
		if ( (int) $old < time() && 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::LOCK, $old ) ) ) { // phpcs:ignore WordPress.DB
			return $mine; // left by a request that never ended
		}
		return '';
	}

	/**
	 * A new request waits for the step under way in another tab (a few seconds), or that step would write its own state
	 * over the new one.
	 */
	private static function alone( callable $do ): string {
		for ( $i = 0; $i < 30; $i++ ) {
			$mine = self::lock();
			if ( '' !== $mine ) {
				try {
					return $do();
				} finally {
					self::unlock( $mine );
				}
			}
			usleep( 300000 );
		}
		return 'busy';
	}

	private static function unlock( string $mine ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $mine ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------------------ storage */

	/**
	 * @return mixed Null when it is not there.
	 */
	private static function load( string $name ) {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB
		return null === $v ? null : json_decode( (string) $v, true );
	}

	/**
	 * Written as JSON; on an old options table that cannot hold every character (emoji), with the characters as codes, so
	 * the text comes back exactly the same.
	 *
	 * @param mixed $value Value.
	 */
	private static function store( string $name, $value ): void {
		global $wpdb;
		static $full = null;
		if ( null === $full ) {
			$full = 'utf8mb4' === $wpdb->get_col_charset( $wpdb->options, 'option_value' );
		}
		$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | ( $full ? JSON_UNESCAPED_UNICODE : 0 ) );
		$ok   = false !== $json && false !== $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, $json ) ); // phpcs:ignore WordPress.DB
		if ( ! $ok ) {
			// Without its undo a replacement is not made: the caller rolls back.
			throw new \RuntimeException( 'TranslateRocket find and replace: could not write ' . $name . ( $wpdb->last_error ? ' (' . $wpdb->last_error . ')' : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	private static function drop( array $names ): void {
		global $wpdb;
		foreach ( array_chunk( $names, 500 ) as $some ) {
			$ph = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN ({$ph})", $some ) ); // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one query per 500 names
		}
	}

	/**
	 * Everything this class keeps, for the uninstall.
	 */
	public static function forget_all(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'trrocket_fr_' ) . '%' ) ); // phpcs:ignore WordPress.DB
		wp_cache_delete( 'alloptions', 'options' ); // the rows went straight from the database: what is kept in memory is old
		wp_cache_delete( 'notoptions', 'options' );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
