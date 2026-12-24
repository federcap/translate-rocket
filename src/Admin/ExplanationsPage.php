<?php
/**
 * The «Word explanations» screen (23/12/2026): the words of the site the owner wants to explain to the visitor, with a
 * live preview, their translations, how they look and the A-Z page.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Explanations;
use TranslateRocket\Frontend\Explain;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Settings;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Word explanations screen.
 */
class ExplanationsPage {

	/**
	 * Its guide on translaterocket.com, in the language of the admin (Admin::doc()).
	 */
	const GUIDE = '/features/word-explanations/';

	const SLUG     = 'translate-rocket-explanations';
	const NONCE    = 'trrocket_explanations_page';
	const MAX_FILE = 2097152; // 2 MB.
	const MAX_ROWS = 2000;
	const PER_PAGE = 50;

	/**
	 * What the owner typed when it could not be saved: nothing is lost.
	 *
	 * @var array<string,mixed>|null
	 */
	private $typed = null;

	/**
	 * Why it could not be saved.
	 *
	 * @var string
	 */
	private $error = '';

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_init', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Menu entry.
	 */
	public function menu(): void {
		add_submenu_page( 'translate-rocket', __( 'Word explanations', 'translate-rocket' ), __( 'Word explanations', 'translate-rocket' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Files of the screen.
	 *
	 * @param mixed $hook Screen.
	 */
	public function assets( $hook ): void {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( Explain::HANDLE, TRROCKET_URL . 'assets/css/explanations.css', array(), Plugin::asset_ver( 'assets/css/explanations.css' ) );
		wp_enqueue_style( 'trrocket-explanations-admin', TRROCKET_URL . 'assets/css/explanations-admin.css', array( 'trrocket-admin', Explain::HANDLE ), Plugin::asset_ver( 'assets/css/explanations-admin.css' ) );
		wp_enqueue_script( 'trrocket-explanations-admin', TRROCKET_URL . 'assets/js/explanations-admin.js', array(), Plugin::asset_ver( 'assets/js/explanations-admin.js' ), true );
		wp_localize_script(
			'trrocket-explanations-admin',
			'TRRocketExplain',
			array(
				'max'      => Explanations::MAX_TEXT,
				'word'     => __( 'half board', 'translate-rocket' ),
				'forms'    => __( 'half-board, HB', 'translate-rocket' ),
				'text'     => __( 'Breakfast and one main meal, usually dinner, are included in the price of the room.', 'translate-rocket' ),
				/* translators: %s: the word being explained. A sample sentence for the preview. */
				'sentence' => __( 'A sentence of your page with «%s» in it, as your visitors see it.', 'translate-rocket' ),
				'choose'   => __( 'Choose a picture', 'translate-rocket' ),
				'use'      => __( 'Use this picture', 'translate-rocket' ),
				'copied'   => __( 'Copied', 'translate-rocket' ),
				'delete'   => __( 'Delete this word and its explanation?', 'translate-rocket' ),
				/* translators: %d: characters. */
				'left'     => __( '%d characters left', 'translate-rocket' ),
			)
		);
	}

	/* ------------------------------------------------------------------ actions */

	/**
	 * Save, delete, import, export, make the page. Every one asks for the right to manage the site and a fresh nonce.
	 */
	public function handle(): void {
		if ( ! isset( $_REQUEST['trrwx'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked just below.
			return;
		}
		$nonce = isset( $_REQUEST['trrwx_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['trrwx_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}
		$do = sanitize_key( wp_unslash( $_REQUEST['trrwx'] ) );
		if ( 'export' === $do ) {
			$this->export();
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		switch ( $do ) {
			case 'save':
				$this->save();
				break;
			case 'delete':
				$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
				$this->go( array( 'done' => Explanations::delete( $id ) ? 'deleted' : 'gone' ) );
				break;
			case 'settings':
				Explanations::save_settings(
					array(
						'repeat'  => isset( $_POST['repeat'] ) ? sanitize_key( wp_unslash( $_POST['repeat'] ) ) : '',
						'style'   => isset( $_POST['style'] ) ? sanitize_key( wp_unslash( $_POST['style'] ) ) : '',
						'exclude' => isset( $_POST['exclude'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude'] ) ) : '',
					)
				);
				$this->go( array( 'done' => 'settings' ), 'trr-wx-look' );
				break;
			case 'page':
				$this->make_page();
				break;
			case 'import':
				$this->import();
				break;
		}
	}

	/**
	 * Back to the screen, with a message.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 * @param string              $spot Part of the screen to show.
	 */
	private function go( array $args, string $spot = '' ): void {
		wp_safe_redirect( self::url( $args ) . ( '' !== $spot ? '#' . $spot : '' ) );
		exit;
	}

	/**
	 * Save the word of the form, with what was written for each language.
	 */
	private function save(): void {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- nonce checked in handle(); every field is cleaned by Explanations::clean() and clean_text().
		$in          = isset( $_POST['wx'] ) && is_array( $_POST['wx'] ) ? wp_unslash( $_POST['wx'] ) : array();
		$in['langs'] = isset( $in['langs'] ) && is_array( $in['langs'] ) ? $in['langs'] : array();
		$id          = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		// phpcs:enable
		$old = '' !== $id ? Explanations::get( $id ) : null;
		if ( $old ) {
			// A language switched off today keeps the forms written for it.
			$in['langs'] += array_diff_key( $old['langs'], array_flip( Plugin::instance()->router()->secondary_languages() ) );
		}
		$res = Explanations::save( $in, $id );
		if ( is_wp_error( $res ) ) {
			$this->typed       = Explanations::clean( $in );
			$this->typed['id'] = $id;
			$this->error       = $res->get_error_message();
			return;
		}
		$text = Explanations::clean_text( $in['text'] ?? '' );
		$now  = array();
		Strings::batch_start();
		foreach ( Plugin::instance()->router()->secondary_languages() as $lang ) {
			$t = Explanations::clean_text( $in['langs'][ $lang ]['text'] ?? '' );
			if ( '' === $t ) {
				continue;
			}
			$now = Strings::translate_texts( array( $text ), $lang );
			if ( ( $now[ $text ] ?? '' ) !== $t ) {
				Strings::save_by_source( $text, $lang, $t );
			}
		}
		Strings::batch_end();
		$this->go(
			array(
				'done' => $old ? 'changed' : 'added',
				'word' => rawurlencode( Explanations::get( $res )['word'] ),
			)
		);
	}

	/**
	 * A new page with the list, as a draft.
	 */
	private function make_page(): void {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Glossary', 'translate-rocket' ),
				'post_content' => use_block_editor_for_post_type( 'page' ) ? '<!-- wp:translaterocket/glossary /-->' : '[translaterocket_glossary]',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			wp_safe_redirect( (string) get_edit_post_link( $id, 'raw' ) );
			exit;
		}
		$this->go( array( 'done' => 'nopage' ) );
	}

	/**
	 * A cell a spreadsheet will not take for a formula: with an apostrophe before =, +, -, @ (also after spaces).
	 *
	 * @param mixed $v Value.
	 */
	public static function guard( $v ): string {
		$v = (string) $v;
		$t = ltrim( $v, " \t\r\n\0" );
		return '' !== $v && ( false !== strpos( "\t\r\n", $v[0] ) || ( '' !== $t && preg_match( '/^(?:[=+\-@|%]|\x{FF1D}|\x{FF0B}|\x{FF0D}|\x{FF20})/u', $t ) ) ) ? "'" . $v : $v;
	}

	/**
	 * The way back of guard().
	 */
	private static function unguard( string $v ): string {
		return strlen( $v ) > 1 && "'" === $v[0] && self::guard( substr( $v, 1 ) ) === $v ? substr( $v, 1 ) : $v;
	}

	/**
	 * Download every word as CSV.
	 */
	private function export(): void {
		$langs = Plugin::instance()->router()->secondary_languages();
		$all   = Explanations::all();
		$map   = array();
		foreach ( $langs as $l ) {
			$map[ $l ] = $all ? Strings::translate_texts( array_column( $all, 'text' ), $l ) : array();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="word-explanations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF"; // UTF-8 BOM: Excel shows the accents.
		$head = array( 'word', 'other_forms', 'explanation', 'picture', 'link' );
		foreach ( $langs as $l ) {
			array_push( $head, 'word_' . $l, 'other_forms_' . $l, 'explanation_' . $l );
			if ( 'ja' === $l ) {
				$head[] = 'reading_ja';
			}
		}
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $head, ',', '"', '' );
		foreach ( $all as $e ) {
			$row = array( $e['word'], implode( ' | ', $e['forms'] ), $e['text'], $e['image'] ? (string) wp_get_attachment_url( $e['image'] ) : '', $e['url'] );
			foreach ( $langs as $l ) {
				$o = $e['langs'][ $l ] ?? array();
				array_push( $row, $o['word'] ?? '', implode( ' | ', $o['forms'] ?? array() ), $map[ $l ][ $e['text'] ] ?? '' );
				if ( 'ja' === $l ) {
					$row[] = $o['reading'] ?? '';
				}
			}
			fputcsv( $out, array_map( array( __CLASS__, 'guard' ), $row ), ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the php://output stream of this download.
		exit;
	}

	/**
	 * Read a CSV file into rows for Explanations::save_many().
	 *
	 * @param string $file Path.
	 * @return array<int,array<string,mixed>>|null Null when it is not a list of words.
	 */
	public static function read_csv( string $file ): ?array {
		$raw = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- an uploaded temporary file, not an address.
		if ( '' === trim( $raw ) || false !== strpos( $raw, "\0" ) ) {
			return null;
		}
		$raw = 0 === strpos( $raw, "\xEF\xBB\xBF" ) ? substr( $raw, 3 ) : $raw;
		if ( ! preg_match( '//u', $raw ) ) {
			// Saved by an older Excel: Western Windows letters.
			$raw = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' ) : '';
		}
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- memory, not a file.
		if ( ! $fh || '' === $raw ) {
			return null;
		}
		fwrite( $fh, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $fh );
		$line = (string) strtok( $raw, "\r\n" );
		$sep  = substr_count( $line, ';' ) > substr_count( $line, ',' ) ? ';' : ( substr_count( $line, "\t" ) > substr_count( $line, ',' ) ? "\t" : ',' );
		$head = fgetcsv( $fh, 0, $sep, '"', '' );
		$cols = array();
		foreach ( (array) $head as $i => $h ) {
			$h = str_replace( array( ' ', '-forms' ), array( '_', '_forms' ), strtolower( trim( (string) $h ) ) );
			if ( preg_match( '/^(word|other_forms|explanation|picture|link|reading)(?:_([a-z]{2,3}(?:-[a-z]{2,4})?))?$/', $h, $m ) ) {
				$cols[ $i ] = array( $m[1], $m[2] ?? '' );
			}
		}
		$have = array_map( static function ( $c ) { return $c[0] . $c[1]; }, $cols );
		if ( ! in_array( 'word', $have, true ) || ! in_array( 'explanation', $have, true ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return null;
		}
		$names = array( 'word' => 'word', 'other_forms' => 'forms', 'explanation' => 'text', 'picture' => 'image', 'link' => 'url', 'reading' => 'reading' );
		$rows  = array();
		while ( count( $rows ) < self::MAX_ROWS && false !== ( $r = fgetcsv( $fh, 0, $sep, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$row = array(
				'langs' => array(),
				'texts' => array(),
			);
			foreach ( $cols as $i => $c ) {
				$v = isset( $r[ $i ] ) ? trim( self::unguard( (string) $r[ $i ] ) ) : '';
				if ( '' === $v ) {
					continue; // an empty cell changes nothing
				}
				if ( '' === $c[1] ) {
					$row[ $names[ $c[0] ] ] = 'picture' === $c[0] ? self::picture( $v ) : $v;
				} elseif ( 'explanation' === $c[0] ) {
					$row['texts'][ $c[1] ] = $v;
				} else {
					$row['langs'][ $c[1] ][ $names[ $c[0] ] ] = 'other_forms' === $c[0] ? Explanations::clean_forms( $v ) : $v;
				}
			}
			if ( '' !== trim( implode( '', $r ) ) ) { // a row without its word is counted among the ones left out
				$rows[] = $row;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $rows;
	}

	/**
	 * A picture named in a file: only one that is already in the media library. Nothing is downloaded.
	 */
	private static function picture( string $v ): int {
		if ( ctype_digit( $v ) ) {
			return (int) $v;
		}
		return preg_match( '#^https?://#i', $v ) ? (int) attachment_url_to_postid( esc_url_raw( $v ) ) : 0;
	}

	/**
	 * Import a CSV file.
	 */
	private function import(): void {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- nonce checked in handle(); the path comes from PHP and is_uploaded_file() guards it.
		$tmp  = isset( $_FILES['csv']['tmp_name'] ) && is_string( $_FILES['csv']['tmp_name'] ) ? $_FILES['csv']['tmp_name'] : '';
		$size = isset( $_FILES['csv']['size'] ) ? (int) $_FILES['csv']['size'] : 0;
		$bad  = isset( $_FILES['csv']['error'] ) ? (int) $_FILES['csv']['error'] : UPLOAD_ERR_NO_FILE;
		// phpcs:enable
		if ( UPLOAD_ERR_INI_SIZE === $bad || UPLOAD_ERR_FORM_SIZE === $bad || $size > self::MAX_FILE ) {
			$this->go( array( 'done' => 'toobig' ), 'trr-wx-file' );
		}
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->go( array( 'done' => 'nofile' ), 'trr-wx-file' );
		}
		if ( filesize( $tmp ) > self::MAX_FILE ) {
			$this->go( array( 'done' => 'toobig' ), 'trr-wx-file' );
		}
		$rows = self::read_csv( $tmp );
		if ( null === $rows ) {
			$this->go( array( 'done' => 'notcsv' ), 'trr-wx-file' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- not allowed on some hosts: no harm.
		}
		$n = Explanations::save_many( $rows );
		$this->go(
			array(
				'done' => 'imported',
				'a'    => $n['added'],
				'u'    => $n['updated'],
				's'    => $n['skipped'],
			)
		);
	}

	/* ------------------------------------------------------------------- screen */

	/**
	 * The message after an action.
	 */
	private function message(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- only which sentence to show.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$word = isset( $_GET['word'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['word'] ) ) ) : '';
		$n    = static function ( string $k ): int {
			return isset( $_GET[ $k ] ) ? absint( $_GET[ $k ] ) : 0;
		};
		// phpcs:enable
		$ok   = array(
			/* translators: %s: the word. */
			'added'    => sprintf( __( '«%s» is in the list. Open a page that contains it to see it underlined.', 'translate-rocket' ), $word ),
			/* translators: %s: the word. */
			'changed'  => sprintf( __( '«%s» is saved.', 'translate-rocket' ), $word ),
			'deleted'  => __( 'Word deleted.', 'translate-rocket' ),
			'settings' => __( 'Saved. Your pages show the words this way from now on.', 'translate-rocket' ),
			/* translators: 1: new words, 2: words changed, 3: rows left out. */
			'imported' => sprintf( __( 'File read: %1$d words added, %2$d updated, %3$d rows left out (no word or no explanation).', 'translate-rocket' ), $n( 'a' ), $n( 'u' ), $n( 's' ) ),
		);
		$bad  = array(
			'gone'   => __( 'That word is no longer in the list.', 'translate-rocket' ),
			'nopage' => __( 'The page could not be created. Create it by hand and paste the shortcode in it.', 'translate-rocket' ),
			'nofile' => __( 'Choose a CSV file first.', 'translate-rocket' ),
			'toobig' => __( 'The file is too big: 2 MB at most. Split it in two and import both.', 'translate-rocket' ),
			'notcsv' => __( 'This file is not a list of words: the first row must have at least «word» and «explanation». Export your list to see the right columns.', 'translate-rocket' ),
		);
		if ( '' !== $this->error ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $this->error ) . '</p></div>';
		} elseif ( isset( $ok[ $done ] ) ) {
			echo '<div class="notice notice-success inline is-dismissible" role="status"><p>' . esc_html( $ok[ $done ] ) . '</p></div>';
		} elseif ( isset( $bad[ $done ] ) ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $bad[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * Hidden fields every form carries.
	 */
	private function fields( string $doing ): void {
		echo '<input type="hidden" name="trrwx" value="' . esc_attr( $doing ) . '" />';
		wp_nonce_field( self::NONCE, 'trrwx_nonce', false );
	}

	/**
	 * The screen.
	 */
	public function render(): void {
		$all  = Explanations::all();
		$set  = Explanations::settings();
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- which word to open.
		$e    = null !== $this->typed ? $this->typed : ( isset( $all[ $edit ] ) ? $all[ $edit ] + array( 'id' => $edit ) : null );
		?>
		<div class="wrap trrocket-wrap trr-wx">
			<?php Admin::header( self::SLUG ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Word explanations', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'Technical words, abbreviations, terms of your trade: write the word and a short explanation once, and on every page the word gets a light underline that opens the explanation with the mouse, a tap or the keyboard. It works in every language of your site. Your pages and your translations are not changed: the underline is added when the page is shown, and disappears if you delete the word. Not to be confused with the «Glossary», which decides how a term is translated.', 'translate-rocket' ) ); ?></h1>
			<p class="trrocket-tagline"><?php esc_html_e( 'Explain a word once: your visitors can open its meaning on every page, in their language.', 'translate-rocket' ); ?></p>
			<?php $this->message(); ?>
			<?php
			if ( ! $all && null === $this->typed ) {
				$this->example();
			}
			$this->form( $e );
			if ( $all ) {
				$this->words( $all );
				$this->languages( count( $all ) );
			}
			$this->look( $set );
			$this->az( (bool) $all );
			$this->file( (bool) $all );
			/**
			 * Below the «Word explanations» screen, for add-ons.
			 */
			do_action( 'trrocket_explanations_screen' );
			?>
		</div>
		<?php
	}

	/**
	 * Nothing yet: what it is, shown with an example that works.
	 */
	private function example(): void {
		$word = __( 'half board', 'translate-rocket' );
		$text = __( 'Breakfast and one main meal, usually dinner, are included in the price of the room.', 'translate-rocket' );
		/* translators: %s: an underlined word, «half board». */
		$line = esc_html__( 'Our winter offer includes %s for two people.', 'translate-rocket' );
		?>
		<div class="trrocket-card trr-wx-card trr-wx-start">
			<h2><?php esc_html_e( 'How it works: an example', 'translate-rocket' ); ?></h2>
			<div class="trr-wx-demo">
				<p class="trr-wx-line"><?php echo wp_kses( sprintf( $line, '<span class="trrocket-we trrocket-we--dotted" aria-expanded="true">' . esc_html( $word ) . '</span>' ), array( 'span' => array( 'class' => true, 'aria-expanded' => true ) ) ); ?></p>
				<div class="trrocket-we-box is-open"><strong class="trrocket-we-word"><?php echo esc_html( $word ); ?></strong><span class="trrocket-we-text"><?php echo esc_html( $text ); ?></span></div>
			</div>
			<p><?php esc_html_e( 'Nothing changes on your site until you add the first word.', 'translate-rocket' ); ?></p>
			<p><button type="button" class="button trr-wx-btn" id="trr-wx-try"><?php esc_html_e( 'Start from this example', 'translate-rocket' ); ?></button></p>
		</div>
		<?php
	}

	/**
	 * Add or change a word.
	 *
	 * @param array<string,mixed>|null $e Entry to change, or null for a new one.
	 */
	private function form( ?array $e ): void {
		$new   = null === $e || '' === (string) ( $e['id'] ?? '' );
		$e     = null === $e ? Explanations::clean( array() ) + array( 'id' => '' ) : $e;
		$langs = Plugin::instance()->router()->secondary_languages();
		$img   = $e['image'] ? wp_get_attachment_image_src( $e['image'], 'medium' ) : false;
		$set   = Explanations::settings();
		?>
		<div class="trrocket-card trr-wx-card" id="trr-wx-word">
			<h2><?php echo $new ? esc_html__( 'Add a word', 'translate-rocket' ) : esc_html( /* translators: %s: the word. */ sprintf( __( 'Change «%s»', 'translate-rocket' ), $e['word'] ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( self::url( $new ? array() : array( 'edit' => $e['id'] ) ) ); ?>" id="trr-wx-form">
				<?php $this->fields( 'save' ); ?>
				<input type="hidden" name="id" value="<?php echo esc_attr( $e['id'] ); ?>" />
				<div class="trr-wx-two">
					<div class="trr-wx-fields">
						<p class="trr-wx-field">
							<label for="trr-wx-w"><?php esc_html_e( 'Word or expression', 'translate-rocket' ); ?></label>
							<input type="text" id="trr-wx-w" name="wx[word]" maxlength="<?php echo (int) Explanations::MAX_WORD; ?>" value="<?php echo esc_attr( $e['word'] ); ?>" required autocomplete="off" />
							<span class="description"><?php echo esc_html( /* translators: %s: name of a language. */ sprintf( __( 'In %s, the language your site is written in.', 'translate-rocket' ), Languages::label( Plugin::instance()->router()->default_language() ) ) ); ?></span>
						</p>
						<p class="trr-wx-field">
							<label for="trr-wx-f"><?php esc_html_e( 'Other forms (optional)', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'The same word written another way: the plural, a synonym, the abbreviation. All of them open the same explanation. An abbreviation in capitals (VAT) is recognised only in capitals, so «IT» is not confused with «it».', 'translate-rocket' ) ); ?></label>
							<input type="text" id="trr-wx-f" name="wx[forms]" value="<?php echo esc_attr( implode( ', ', $e['forms'] ) ); ?>" autocomplete="off" placeholder="<?php esc_attr_e( 'plural, synonym, abbreviation', 'translate-rocket' ); ?>" />
							<span class="description"><?php esc_html_e( 'Separated by commas.', 'translate-rocket' ); ?></span>
						</p>
						<p class="trr-wx-field">
							<label for="trr-wx-t"><?php esc_html_e( 'Short explanation', 'translate-rocket' ); ?></label>
							<textarea id="trr-wx-t" name="wx[text]" rows="4" maxlength="<?php echo (int) Explanations::MAX_TEXT; ?>" required><?php echo esc_textarea( $e['text'] ); ?></textarea>
							<span class="description"><?php esc_html_e( 'One or two sentences, in plain words.', 'translate-rocket' ); ?> <span id="trr-wx-left" aria-live="off"></span></span>
						</p>
						<details class="trr-wx-more"<?php echo $e['image'] || $e['url'] ? ' open' : ''; ?>>
							<summary><?php esc_html_e( 'Picture and link (optional)', 'translate-rocket' ); ?></summary>
							<div class="trr-wx-field">
								<span class="trr-wx-label"><?php esc_html_e( 'Picture', 'translate-rocket' ); ?></span>
								<input type="hidden" id="trr-wx-i" name="wx[image]" value="<?php echo (int) $e['image']; ?>" />
								<span class="trr-wx-pic">
									<img id="trr-wx-img" src="<?php echo esc_url( $img ? $img[0] : '' ); ?>" alt=""<?php echo $img ? '' : ' hidden'; ?> />
									<button type="button" class="button trr-wx-btn" id="trr-wx-pick"><?php esc_html_e( 'Choose from the media library', 'translate-rocket' ); ?></button>
									<button type="button" class="button trr-wx-btn" id="trr-wx-nopic"<?php echo $img ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'translate-rocket' ); ?></button>
								</span>
							</div>
							<p class="trr-wx-field">
								<label for="trr-wx-u"><?php esc_html_e( '«Read more» address', 'translate-rocket' ); ?></label>
								<input type="url" id="trr-wx-u" name="wx[url]" value="<?php echo esc_attr( $e['url'] ); ?>" placeholder="https://" />
								<span class="description"><?php esc_html_e( 'A page of your site that says more. In each language it leads to that page in the same language.', 'translate-rocket' ); ?></span>
							</p>
						</details>
						<?php if ( $langs ) : ?>
							<details class="trr-wx-more" id="trr-wx-langs"<?php echo $new ? '' : ' open'; ?>>
								<summary><?php esc_html_e( 'In your languages (optional)', 'translate-rocket' ); ?></summary>
								<p class="description"><?php esc_html_e( 'The word and its explanation are translated together with the rest of your site: leave these fields empty to use that translation. Write here what you want to correct, above all the other forms a language needs: German and Polish change the end of the word.', 'translate-rocket' ); ?></p>
								<?php foreach ( $langs as $lang ) : ?>
									<?php $this->language( $lang, $e ); ?>
								<?php endforeach; ?>
							</details>
						<?php endif; ?>
					</div>
					<div class="trr-wx-preview" aria-hidden="true">
						<span class="trr-wx-label"><?php esc_html_e( 'Preview', 'translate-rocket' ); ?></span>
						<div class="trr-wx-demo" id="trr-wx-demo">
							<p class="trr-wx-line"></p>
							<div class="trrocket-we-box is-open"><img class="trrocket-we-img" src="<?php echo esc_url( $img ? $img[0] : '' ); ?>" alt=""<?php echo $img ? '' : ' hidden'; ?> /><strong class="trrocket-we-word"></strong><span class="trrocket-we-text"></span><a class="trrocket-we-more" hidden><?php esc_html_e( 'Read more', 'translate-rocket' ); ?></a></div>
							<input type="hidden" id="trr-wx-style-now" value="<?php echo esc_attr( $set['style'] ); ?>" />
						</div>
					</div>
				</div>
				<p class="trr-wx-actions">
					<button type="submit" class="button button-primary trr-wx-btn"><?php echo $new ? esc_html__( 'Add this word', 'translate-rocket' ) : esc_html__( 'Save changes', 'translate-rocket' ); ?></button>
					<?php if ( ! $new ) : ?>
						<a class="button trr-wx-btn" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'translate-rocket' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * The fields of one language.
	 *
	 * @param string              $lang Language code.
	 * @param array<string,mixed> $e    Entry.
	 */
	private function language( string $lang, array $e ): void {
		$own  = $e['langs'][ $lang ] ?? array();
		$map  = '' !== $e['word'] ? Strings::translate_texts( array_merge( array( $e['word'], $e['text'] ), $e['forms'] ), $lang ) : array();
		$auto = array();
		foreach ( $e['forms'] as $f ) {
			$auto[] = $map[ $f ] ?? $f;
		}
		$dir  = Languages::is_rtl( $lang ) ? 'rtl' : 'ltr';
		$base = 'trr-wx-' . $lang;
		$name = 'wx[langs][' . $lang . ']';
		?>
		<fieldset class="trr-wx-lang">
			<legend><?php echo wp_kses_post( Admin::lang_html( $lang ) ); ?></legend>
			<div class="trr-wx-lang-grid">
				<p class="trr-wx-field">
					<label for="<?php echo esc_attr( $base ); ?>-w"><?php esc_html_e( 'Word', 'translate-rocket' ); ?></label>
					<input type="text" dir="<?php echo esc_attr( $dir ); ?>" id="<?php echo esc_attr( $base ); ?>-w" name="<?php echo esc_attr( $name ); ?>[word]" maxlength="<?php echo (int) Explanations::MAX_WORD; ?>" value="<?php echo esc_attr( $own['word'] ?? '' ); ?>" placeholder="<?php echo esc_attr( $map[ $e['word'] ] ?? '' ); ?>" autocomplete="off" />
				</p>
				<p class="trr-wx-field">
					<label for="<?php echo esc_attr( $base ); ?>-f"><?php esc_html_e( 'Other forms', 'translate-rocket' ); ?></label>
					<input type="text" dir="<?php echo esc_attr( $dir ); ?>" id="<?php echo esc_attr( $base ); ?>-f" name="<?php echo esc_attr( $name ); ?>[forms]" value="<?php echo esc_attr( implode( ', ', $own['forms'] ?? array() ) ); ?>" placeholder="<?php echo esc_attr( implode( ', ', $map ? $auto : array() ) ); ?>" autocomplete="off" />
				</p>
				<?php if ( 'ja' === $lang ) : ?>
					<p class="trr-wx-field">
						<label for="<?php echo esc_attr( $base ); ?>-r"><?php esc_html_e( 'Reading in kana', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'How the word is read. It puts the word under the right letter of the A-Z page; it is not shown on the pages.', 'translate-rocket' ) ); ?></label>
						<input type="text" id="<?php echo esc_attr( $base ); ?>-r" name="<?php echo esc_attr( $name ); ?>[reading]" maxlength="<?php echo (int) Explanations::MAX_WORD; ?>" value="<?php echo esc_attr( $own['reading'] ?? '' ); ?>" autocomplete="off" />
					</p>
				<?php endif; ?>
				<p class="trr-wx-field trr-wx-wide">
					<label for="<?php echo esc_attr( $base ); ?>-t"><?php esc_html_e( 'Explanation', 'translate-rocket' ); ?></label>
					<textarea dir="<?php echo esc_attr( $dir ); ?>" id="<?php echo esc_attr( $base ); ?>-t" name="<?php echo esc_attr( $name ); ?>[text]" rows="2" maxlength="<?php echo (int) Explanations::MAX_TEXT; ?>"><?php echo esc_textarea( $map[ $e['text'] ] ?? '' ); ?></textarea>
				</p>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * The words already in the list.
	 *
	 * @param array<string,array> $all Entries by id.
	 */
	private function words( array $all ): void {
		// phpcs:disable WordPress.Security.NonceVerification -- searching and turning the pages of a list.
		$q    = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
		$page = isset( $_GET['n'] ) ? max( 1, absint( $_GET['n'] ) ) : 1;
		// phpcs:enable
		$list = $all;
		if ( '' !== $q ) {
			$low  = Admin::lower( $q );
			$list = array_filter(
				$all,
				static function ( $e ) use ( $low ) {
					return false !== strpos( Admin::lower( $e['word'] . ' ' . implode( ' ', $e['forms'] ) . ' ' . $e['text'] ), $low );
				}
			);
		}
		uasort(
			$list,
			static function ( $a, $b ) {
				return strcmp( remove_accents( Admin::lower( $a['word'] ) ), remove_accents( Admin::lower( $b['word'] ) ) );
			}
		);
		$pages = max( 1, (int) ceil( count( $list ) / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		$ready = array();
		foreach ( Plugin::instance()->router()->secondary_languages() as $lang ) {
			$ready[ $lang ] = Explanations::in_language( $lang );
		}
		?>
		<div class="trrocket-card trr-wx-card" id="trr-wx-list">
			<h2><?php esc_html_e( 'Your words', 'translate-rocket' ); ?> <span class="trr-wx-count"><?php echo esc_html( number_format_i18n( count( $all ) ) ); ?></span></h2>
			<?php if ( count( $all ) > 5 || '' !== $q ) : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="trr-wx-search" role="search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
					<label class="screen-reader-text" for="trr-wx-q"><?php esc_html_e( 'Search your words', 'translate-rocket' ); ?></label>
					<input type="search" id="trr-wx-q" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search your words', 'translate-rocket' ); ?>" />
					<button type="submit" class="button trr-wx-btn"><?php esc_html_e( 'Search', 'translate-rocket' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( ! $list ) : ?>
				<p><?php esc_html_e( 'No word matches your search.', 'translate-rocket' ); ?></p>
			<?php endif; ?>
			<ul class="trr-wx-list">
				<?php foreach ( array_slice( $list, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true ) as $id => $e ) : ?>
					<li>
						<div class="trr-wx-what">
							<strong><?php echo esc_html( $e['word'] ); ?></strong>
							<?php if ( $e['forms'] ) : ?>
								<span class="trr-wx-forms"><?php echo esc_html( implode( ', ', $e['forms'] ) ); ?></span>
							<?php endif; ?>
							<span class="trr-wx-text"><?php echo esc_html( wp_html_excerpt( $e['text'], 160, '…' ) ); ?></span>
							<?php if ( $ready ) : ?>
								<span class="trr-wx-chips">
									<?php foreach ( $ready as $lang => $items ) : ?>
										<?php
										$ok = isset( $items[ $id ] );
										/* translators: %s: name of a language. */
										$tip = sprintf( $ok ? __( '%s: shown', 'translate-rocket' ) : __( '%s: waiting for its translation', 'translate-rocket' ), Languages::label( $lang ) );
										?>
										<span class="trr-wx-chip<?php echo $ok ? ' is-ok' : ''; ?>" title="<?php echo esc_attr( $tip ); ?>"><span class="screen-reader-text"><?php echo esc_html( $tip ); ?></span><span aria-hidden="true"><?php echo esc_html( strtoupper( $lang ) . ( $ok ? ' ✓' : ' …' ) ); ?></span></span>
									<?php endforeach; ?>
								</span>
							<?php endif; ?>
						</div>
						<div class="trr-wx-do">
							<a class="button trr-wx-btn" href="<?php echo esc_url( self::url( array( 'edit' => $id ) ) . '#trr-wx-word' ); ?>"><?php esc_html_e( 'Edit', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php echo esc_html( $e['word'] ); ?></span></a>
							<form method="post" action="<?php echo esc_url( self::url() ); ?>" class="trr-wx-del">
								<?php $this->fields( 'delete' ); ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>" />
								<button type="submit" class="button trr-wx-btn trr-wx-red"><?php esc_html_e( 'Delete', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php echo esc_html( $e['word'] ); ?></span></button>
							</form>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $pages > 1 ) : ?>
				<nav class="trr-wx-pages" aria-label="<?php esc_attr_e( 'Pages of the list', 'translate-rocket' ); ?>">
					<?php if ( $page > 1 ) : ?>
						<a class="button trr-wx-btn" href="<?php echo esc_url( self::url( array_filter( array( 'n' => $page - 1, 'q' => $q ) ) ) . '#trr-wx-list' ); ?>"><?php esc_html_e( 'Previous', 'translate-rocket' ); ?></a>
					<?php endif; ?>
					<span><?php echo esc_html( $page . ' / ' . $pages ); ?></span>
					<?php if ( $page < $pages ) : ?>
						<a class="button trr-wx-btn" href="<?php echo esc_url( self::url( array_filter( array( 'n' => $page + 1, 'q' => $q ) ) ) . '#trr-wx-list' ); ?>"><?php esc_html_e( 'Next', 'translate-rocket' ); ?></a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * How far each language is, and where to go on.
	 *
	 * @param int $total Entries.
	 */
	private function languages( int $total ): void {
		$progress = Explanations::progress();
		if ( ! $progress ) {
			return;
		}
		$loc = Strings::url_hash( Explanations::PAGE );
		?>
		<div class="trrocket-card trr-wx-card">
			<h2><?php esc_html_e( 'Translations', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'The words and the explanations are among the texts of your site, on the Translations screen, under «Word explanations»: translate them there with the engine you already use, or by hand. In a language where an explanation is not translated yet the word is simply not underlined: nobody finds a box in the wrong language.', 'translate-rocket' ) ); ?></h2>
			<ul class="trr-wx-langs">
				<?php foreach ( $progress as $lang => $n ) : ?>
					<li>
						<span class="trr-wx-lname"><?php echo wp_kses_post( Admin::lang_html( $lang ) ); ?></span>
						<span class="trr-wx-ln<?php echo $n >= $total ? ' is-ok' : ''; ?>"><?php echo esc_html( /* translators: 1: translated words, 2: all words. */ sprintf( __( '%1$d of %2$d ready', 'translate-rocket' ), $n, $total ) ); ?></span>
						<a class="button trr-wx-btn<?php echo $n < $total ? ' button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket-strings&lang=' . rawurlencode( $lang ) . '&loc=' . $loc ) ); ?>"><?php echo $n < $total ? esc_html__( 'Translate', 'translate-rocket' ) : esc_html__( 'Review', 'translate-rocket' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * How and where the words are shown.
	 *
	 * @param array<string,mixed> $set Settings.
	 */
	private function look( array $set ): void {
		$styles = array(
			'dotted' => __( 'Dotted underline', 'translate-rocket' ),
			'line'   => __( 'Thin underline', 'translate-rocket' ),
			'soft'   => __( 'Soft background', 'translate-rocket' ),
		);
		?>
		<div class="trrocket-card trr-wx-card" id="trr-wx-look">
			<h2><?php esc_html_e( 'How they show', 'translate-rocket' ); ?></h2>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<?php $this->fields( 'settings' ); ?>
				<fieldset class="trr-wx-field">
					<legend class="trr-wx-label"><?php esc_html_e( 'Look of the word', 'translate-rocket' ); ?></legend>
					<div class="trr-wx-choices">
						<?php foreach ( $styles as $k => $name ) : ?>
							<label class="trr-wx-choice"><input type="radio" name="style" value="<?php echo esc_attr( $k ); ?>" <?php checked( $set['style'], $k ); ?> /> <span class="trrocket-we trrocket-we--<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $name ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<fieldset class="trr-wx-field">
					<legend class="trr-wx-label"><?php esc_html_e( 'How often on a page', 'translate-rocket' ); ?></legend>
					<div class="trr-wx-choices">
						<label class="trr-wx-choice"><input type="radio" name="repeat" value="first" <?php checked( $set['repeat'], 'first' ); ?> /> <?php esc_html_e( 'Only the first time', 'translate-rocket' ); ?></label>
						<label class="trr-wx-choice"><input type="radio" name="repeat" value="all" <?php checked( $set['repeat'], 'all' ); ?> /> <?php esc_html_e( 'Every time', 'translate-rocket' ); ?></label>
					</div>
					<p class="trr-consigliato"><?php printf( /* translators: %s: the value to choose. */ esc_html__( 'Recommended: %s', 'translate-rocket' ), '<strong>' . esc_html__( 'only the first time, the page stays easy to read', 'translate-rocket' ) . '</strong>' ); ?></p>
				</fieldset>
				<p class="trr-wx-field">
					<label for="trr-wx-x"><?php esc_html_e( 'Pages without explanations (optional)', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'One address per line, without the language: /contact/ counts in every language. An asterisk stands for anything: /shop/* is the shop and all its pages. Titles, menus, links, buttons, forms and code are always left alone, and so are the cart, the checkout and what you exclude from translation.', 'translate-rocket' ) ); ?></label>
					<textarea id="trr-wx-x" name="exclude" rows="3" placeholder="/contact/&#10;/shop/*"><?php echo esc_textarea( implode( "\n", $set['exclude'] ) ); ?></textarea>
				</p>
				<p class="trr-wx-actions"><button type="submit" class="button button-primary trr-wx-btn"><?php esc_html_e( 'Save', 'translate-rocket' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * The A-Z page.
	 *
	 * @param bool $some Are there words?
	 */
	private function az( bool $some ): void {
		?>
		<div class="trrocket-card trr-wx-card" id="trr-wx-az">
			<h2><?php esc_html_e( 'Glossary page from A to Z', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'A page with all your words under their letter, with a search field. In each language it shows that language\'s words, with the letters of its alphabet. Create it here, or add the block «TranslateRocket A-Z glossary» or the shortcode to a page you already have.', 'translate-rocket' ) ); ?></h2>
			<p><?php esc_html_e( 'All your words on one page, with letters and a search, in every language.', 'translate-rocket' ); ?></p>
			<div class="trr-wx-row">
				<?php if ( $some && current_user_can( 'publish_pages' ) ) : ?>
					<form method="post" action="<?php echo esc_url( self::url() ); ?>">
						<?php $this->fields( 'page' ); ?>
						<button type="submit" class="button button-primary trr-wx-btn"><?php esc_html_e( 'Create the page (as a draft)', 'translate-rocket' ); ?></button>
					</form>
				<?php endif; ?>
				<span class="trr-wx-code"><code id="trr-wx-sc">[translaterocket_glossary]</code> <button type="button" class="button trr-wx-btn" id="trr-wx-copy"><?php esc_html_e( 'Copy the shortcode', 'translate-rocket' ); ?></button></span>
			</div>
		</div>
		<?php
	}

	/**
	 * CSV in and out.
	 *
	 * @param bool $some Are there words?
	 */
	private function file( bool $some ): void {
		?>
		<div class="trrocket-card trr-wx-card" id="trr-wx-file">
			<h2><?php esc_html_e( 'Many words at once', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'A CSV file, made with Excel, Google Sheets or LibreOffice. The first row names the columns: word, other_forms, explanation, picture, link; for a language add its code, as in word_de, other_forms_de, explanation_de. More forms in a cell are separated by a bar |. A word already in your list is updated, an empty cell changes nothing. A picture is the address of one already in your media library. 2 MB and 2,000 rows at most.', 'translate-rocket' ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>" enctype="multipart/form-data" class="trr-wx-row">
				<?php $this->fields( 'import' ); ?>
				<label class="screen-reader-text" for="trr-wx-csv"><?php esc_html_e( 'CSV file', 'translate-rocket' ); ?></label>
				<input type="file" id="trr-wx-csv" name="csv" accept=".csv,text/csv" required />
				<button type="submit" class="button trr-wx-btn"><?php esc_html_e( 'Import the file', 'translate-rocket' ); ?></button>
				<?php if ( $some ) : ?>
					<a class="button trr-wx-btn" href="<?php echo esc_url( wp_nonce_url( self::url( array( 'trrwx' => 'export' ) ), self::NONCE, 'trrwx_nonce' ) ); ?>"><?php esc_html_e( 'Export your words', 'translate-rocket' ); ?></a>
				<?php endif; ?>
			</form>
			<?php if ( ! $some ) : ?>
				<p class="description"><?php esc_html_e( 'The first row must be: word,other_forms,explanation', 'translate-rocket' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
