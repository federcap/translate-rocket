<?php
/**
 * «Advanced» on the «Find and replace» screen: the rules for the pages.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Flags;
use TranslateRocket\FindReplace;
use TranslateRocket\Frontend\InPlace;
use TranslateRocket\Frontend\RulesOnPage;
use TranslateRocket\Kses;
use TranslateRocket\Languages;
use TranslateRocket\PageRules;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * One form (words, what to put in their place, where) and the list of the rules. The work is in PageRules; the script is
 * assets/js/page-rules.js.
 */
class PageRulesPage {

	const ACTION = 'trrocket_page_rules';

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ), 11 );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
	}

	public function assets( string $hook ): void {
		if ( false === strpos( $hook, FindReplacePage::SLUG ) || ! isset( $_GET['mode'] ) || 'advanced' !== $_GET['mode'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		wp_enqueue_script( 'trrocket-page-rules', TRROCKET_URL . 'assets/js/page-rules.js', array( 'trrocket-find-replace' ), Plugin::asset_ver( 'assets/js/page-rules.js' ), true );
		wp_localize_script(
			'trrocket-page-rules',
			'TRRocketRules',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::ACTION,
				'nonce'  => wp_create_nonce( self::ACTION ),
				'i18n'   => array(
					'delete' => __( 'Delete this rule? The page goes back to how it was without it.', 'translate-rocket' ),
					'new'    => __( 'New rule', 'translate-rocket' ),
					'edit'   => __( 'Change the rule', 'translate-rocket' ),
					'nopage' => __( 'No page with this name.', 'translate-rocket' ),
					'remove' => __( 'Remove', 'translate-rocket' ),
					/* translators: %s: the technical reason, e.g. HTTP 524. */
					'site'   => __( 'Your own site did not answer the request (%s): reload the page and try again; if it repeats, ask your host.', 'translate-rocket' ),
				),
			)
		);
	}

	/**
	 * The site's own language first, then the others.
	 *
	 * @return string[]
	 */
	private static function languages(): array {
		return array_values( array_unique( array_merge( array( Plugin::instance()->router()->default_language() ), FindReplace::languages() ) ) );
	}

	/* ------------------------------------------------------------------------------ the screen */

	public static function draw(): void {
		$free = current_user_can( 'unfiltered_html' );
		$src  = Plugin::instance()->router()->default_language();
		?>
		<form class="trrocket-card trr-fr-form" id="trr-pr-form" autocomplete="off" novalidate>
			<h2 id="trr-pr-title" tabindex="-1"><?php esc_html_e( 'New rule', 'translate-rocket' ); ?></h2>
			<input type="hidden" name="id" value="" />
			<p class="trr-fr-field">
				<label for="trr-pr-find"><?php esc_html_e( 'Find', 'translate-rocket' ); ?></label>
				<input type="text" id="trr-pr-find" name="find" maxlength="500" autocapitalize="off" />
				<span class="description"><?php esc_html_e( 'The words as a visitor reads them on the page. Whole words only.', 'translate-rocket' ); ?></span>
			</p>
			<div class="trr-fr-field">
				<label for="trr-pr-html"><?php esc_html_e( 'Put this in their place', 'translate-rocket' ); ?></label>
				<div class="trr-pr-tools" role="group" aria-label="<?php esc_attr_e( 'Formatting', 'translate-rocket' ); ?>">
					<button type="button" class="button" data-tag="strong"><strong><?php esc_html_e( 'Bold', 'translate-rocket' ); ?></strong></button>
					<button type="button" class="button" data-tag="em"><em><?php esc_html_e( 'Italic', 'translate-rocket' ); ?></em></button>
					<button type="button" class="button" data-open="trr-pr-link" aria-expanded="false" aria-controls="trr-pr-link"><?php esc_html_e( 'Link', 'translate-rocket' ); ?></button>
					<?php if ( $free ) : ?>
						<button type="button" class="button" data-open="trr-pr-colour" aria-expanded="false" aria-controls="trr-pr-colour"><?php esc_html_e( 'Colour', 'translate-rocket' ); ?></button>
					<?php endif; ?>
					<button type="button" class="button" data-put="<?php echo esc_attr( PageRules::WORD ); ?>"><?php esc_html_e( 'The words found', 'translate-rocket' ); ?></button>
				</div>
				<div class="trr-pr-ask" id="trr-pr-link" hidden>
					<label for="trr-pr-url"><?php esc_html_e( 'Address of the link', 'translate-rocket' ); ?></label>
					<input type="url" id="trr-pr-url" inputmode="url" placeholder="https://" />
					<button type="button" class="button" data-do="link"><?php esc_html_e( 'Add the link', 'translate-rocket' ); ?></button>
				</div>
				<?php if ( $free ) : ?>
					<div class="trr-pr-ask" id="trr-pr-colour" hidden>
						<label for="trr-pr-tint"><?php esc_html_e( 'Colour of the text', 'translate-rocket' ); ?></label>
						<input type="color" id="trr-pr-tint" value="#b32d2e" />
						<button type="button" class="button" data-do="colour"><?php esc_html_e( 'Use this colour', 'translate-rocket' ); ?></button>
					</div>
				<?php endif; ?>
				<textarea id="trr-pr-html" name="html" rows="3" maxlength="<?php echo (int) PageRules::HTML; ?>" spellcheck="false" autocapitalize="off" dir="auto"></textarea>
				<span class="description">
					<?php
					/* translators: %s: the code {word}. */
					echo esc_html( sprintf( __( '%s stands for the words found, as they are written on the page.', 'translate-rocket' ), PageRules::WORD ) ) . ' ';
					echo $free
						? esc_html__( 'You can also write HTML: scripts and forms are taken out.', 'translate-rocket' )
						: esc_html__( 'You can use bold, italic, links and line breaks. The other HTML tags are for administrators allowed to write HTML.', 'translate-rocket' );
					?>
				</span>
			</div>
			<fieldset class="trr-pr-times">
				<legend><?php esc_html_e( 'How many times on a page', 'translate-rocket' ); ?></legend>
				<label class="trr-fr-tick"><input type="radio" name="first" value="0" checked /> <span><?php esc_html_e( 'Every time the words appear', 'translate-rocket' ); ?></span></label>
				<label class="trr-fr-tick"><input type="radio" name="first" value="1" /> <span><?php esc_html_e( 'Only the first time', 'translate-rocket' ); ?></span></label>
			</fieldset>
			<details class="trr-fr-more" id="trr-pr-more">
				<summary><?php esc_html_e( 'More options', 'translate-rocket' ); ?></summary>
				<div class="trr-fr-options">
					<fieldset class="trr-pr-langs">
						<legend><?php esc_html_e( 'Languages', 'translate-rocket' ); ?></legend>
						<p class="description"><?php esc_html_e( 'With no tick, the rule works in all of them, the original one included.', 'translate-rocket' ); ?></p>
						<div class="trr-pr-langlist">
							<?php foreach ( self::languages() as $l ) : ?>
								<label class="trr-fr-tick"><input type="checkbox" name="langs" value="<?php echo esc_attr( strtolower( $l ) ); ?>" /> <span><?php echo esc_html( Languages::label( $l ) . ( $l === $src ? ' (' . __( 'original', 'translate-rocket' ) . ')' : '' ) ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<div class="trr-fr-page">
						<label for="trr-pr-page-q"><?php esc_html_e( 'Only on these pages', 'translate-rocket' ); ?></label>
						<ul class="trr-pr-chosen" id="trr-pr-chosen"></ul>
						<input type="search" id="trr-pr-page-q" placeholder="<?php esc_attr_e( 'The whole site: type here to choose a page', 'translate-rocket' ); ?>" aria-controls="trr-pr-pages" />
						<ul class="trr-fr-pages" id="trr-pr-pages" hidden></ul>
						<p class="description"><?php esc_html_e( 'You can also type an address and press Enter: /shop/* means every page under /shop/.', 'translate-rocket' ); ?></p>
					</div>
					<label class="trr-fr-tick"><input type="checkbox" name="case" value="1" /> <span><?php esc_html_e( 'Same capital letters', 'translate-rocket' ); ?> <small><?php esc_html_e( 'Without this, «hotel» also finds «Hotel» and «HOTEL».', 'translate-rocket' ); ?></small></span></label>
				</div>
			</details>
			<p class="trr-pr-save">
				<button type="button" class="button" id="trr-pr-try" disabled><?php esc_html_e( 'Show before and after', 'translate-rocket' ); ?></button>
				<button type="submit" class="button button-primary" id="trr-pr-on" disabled><?php esc_html_e( 'Save and switch on', 'translate-rocket' ); ?></button>
				<button type="button" class="button" id="trr-pr-off" disabled><?php esc_html_e( 'Save switched off', 'translate-rocket' ); ?></button>
				<button type="button" class="button" id="trr-pr-cancel" hidden><?php esc_html_e( 'Cancel', 'translate-rocket' ); ?></button>
			</p>
		</form>
		<noscript><div class="notice notice-warning inline"><p><?php esc_html_e( 'This screen needs JavaScript in your browser.', 'translate-rocket' ); ?></p></div></noscript>
		<div class="notice notice-error inline trr-fr-error" id="trr-pr-error" role="alert" hidden><p></p></div>
		<div id="trr-pr-result" aria-live="polite"></div>
		<?php
		if ( 'off' !== InPlace::mode() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'You use «Translate without changing addresses»: on those pages only the rules without formatting work.', 'translate-rocket' ) . '</p></div>';
		}
		echo '<div id="trr-pr-list">' . self::items() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in items().
	}

	/**
	 * The rules, in the order they are applied.
	 */
	private static function items( bool $fresh = false ): string {
		$rules = PageRules::all( $fresh );
		$h     = '<div class="trrocket-card trr-pr-rules"><h2 tabindex="-1">' . esc_html__( 'Your rules', 'translate-rocket' ) . '</h2>';
		if ( ! $rules ) {
			return $h . '<p>' . esc_html__( 'No rules yet.', 'translate-rocket' ) . '</p></div>';
		}
		if ( count( $rules ) > 1 ) {
			$h .= '<p class="description">' . esc_html__( 'They are applied from the first to the last. When two rules look for the same words, the first one wins.', 'translate-rocket' ) . '</p>';
		}
		$h   .= '<ol>';
		$nonce = wp_create_nonce( self::ACTION );
		$i    = 0;
		$last = count( $rules ) - 1;
		foreach ( $rules as $id => $r ) {
			$where   = array();
			$where[] = $r['langs'] ? implode( ', ', array_map( array( Languages::class, 'label' ), $r['langs'] ) ) : __( 'All the languages', 'translate-rocket' );
			$where[] = $r['pages'] ? implode( ', ', array_slice( $r['pages'], 0, 5 ) ) . ( count( $r['pages'] ) > 5 ? ' …' : '' ) : __( 'The whole site', 'translate-rocket' );
			$where[] = $r['first'] ? __( 'Only the first time', 'translate-rocket' ) : __( 'Every time', 'translate-rocket' );
			$put     = str_replace( PageRules::WORD, esc_html( $r['find'] ), $r['html'] );
			$h      .= '<li class="trr-pr-rule' . ( $r['on'] ? ' is-on' : '' ) . '" data-id="' . esc_attr( $id ) . '" data-rule="' . esc_attr( (string) wp_json_encode( $r ) ) . '">'
				. '<div class="trr-pr-what"><span class="trr-pr-state">' . ( $r['on'] ? esc_html__( 'On', 'translate-rocket' ) : esc_html__( 'Off', 'translate-rocket' ) ) . '</span> <span class="trr-fr-said"><del dir="auto">' . esc_html( $r['find'] ) . '</del> <span class="trr-fr-to" aria-hidden="true"></span></span>'
				. '<div class="trr-pr-shown" dir="auto">' . ( '' === $r['html'] ? '<em>' . esc_html__( 'taken out', 'translate-rocket' ) . '</em>' : self::safe( $put ) ) . '</div>'
				. '<span class="trr-fr-where">' . esc_html( implode( ' · ', $where ) ) . '</span></div>'
				. '<div class="trr-pr-acts">'
				. '<button type="button" class="button' . ( $r['on'] ? '' : ' button-primary' ) . '" data-act="' . ( $r['on'] ? 'off' : 'on' ) . '">' . ( $r['on'] ? esc_html__( 'Switch off', 'translate-rocket' ) : esc_html__( 'Switch on', 'translate-rocket' ) ) . '</button>'
				. '<a class="button" target="_blank" rel="noopener" href="' . esc_url( add_query_arg( array( 'action' => self::ACTION, 'do' => 'see', 'id' => $id, 'nonce' => $nonce ), admin_url( 'admin-ajax.php' ) ) ) . '">' . esc_html__( 'See it on a page', 'translate-rocket' ) . ' ↗</a>'
				. '<button type="button" class="button" data-act="edit">' . esc_html__( 'Edit', 'translate-rocket' ) . '</button>'
				. ( $last > 0 ? '<button type="button" class="button trr-pr-arrow" data-act="up"' . ( 0 === $i ? ' disabled' : '' ) . ' aria-label="' . esc_attr__( 'Move up', 'translate-rocket' ) . '">↑</button><button type="button" class="button trr-pr-arrow" data-act="down"' . ( $i === $last ? ' disabled' : '' ) . ' aria-label="' . esc_attr__( 'Move down', 'translate-rocket' ) . '">↓</button>' : '' )
				. '<button type="button" class="button trr-pr-del" data-act="delete">' . esc_html__( 'Delete', 'translate-rocket' ) . '</button>'
				. '</div></li>';
			++$i;
		}
		return $h . '</ol></div>';
	}

	/** HTML of a rule as it is shown on this screen: once more through the filter, closed tags, no classes. */
	private static function safe( string $html ): string {
		return force_balance_tags( wp_kses( $html, PageRules::shown(), array( 'http', 'https', 'mailto', 'tel', 'sms' ) ) );
	}

	/* ------------------------------------------------------------------------------ the requests */

	public function ajax(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'Sorry, you are not allowed to do that.', 'translate-rocket' ) ), 403 );
		}
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'error' => __( 'This page has been open for too long: reload it and try again.', 'translate-rocket' ) ), 403 );
		}
		if ( isset( $_GET['do'], $_GET['id'] ) && 'see' === $_GET['do'] ) {
			$r = PageRules::all()[ sanitize_key( wp_unslash( $_GET['id'] ) ) ] ?? null;
			if ( ! $r ) {
				wp_die( esc_html__( 'This rule is no longer there: reload the page.', 'translate-rocket' ) );
			}
			wp_redirect( RulesOnPage::preview_url( $r ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- an address of this site, or of one of its languages with a domain of its own.
			exit;
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		switch ( $do ) {
			case 'try':
				$r  = $this->sent();
				$no = PageRules::refuse( $r );
				$this->refused( $no );
				$typed = $r['html'];
				$r     = PageRules::normal( array( 'free' => current_user_can( 'unfiltered_html' ) ) + $r );
				wp_send_json_success( array( 'html' => self::cut( $typed, $r['html'] ) . self::before_after( $r ) ) );
				break;
			case 'save':
				$r = $this->sent();
				if ( '' !== $id && ! preg_match( '/^[a-f0-9]{8}$/', $id ) ) {
					$this->refused( 'gone' );
				}
				$r['id'] = $id;
				$r['on'] = ! empty( $_POST['on'] );
				$this->refused( PageRules::save( $r ) );
				$said = $r['on'] ? __( 'Saved: the rule is on.', 'translate-rocket' ) : __( 'Saved, switched off: see it on a page before you switch it on.', 'translate-rocket' );
				$this->list_again( '<div class="notice notice-success inline"><p>' . esc_html( $said ) . '</p></div>' . self::cut( $r['html'], PageRules::clean( $r['html'], current_user_can( 'unfiltered_html' ) ) ) );
				break;
			case 'on':
			case 'off':
				$this->refused( PageRules::turn( $id, 'on' === $do ) ? '' : 'gone' );
				$this->list_again();
				break;
			case 'up':
			case 'down':
				$this->refused( PageRules::move( $id, 'up' === $do ? -1 : 1 ) ? '' : 'gone' );
				$this->list_again();
				break;
			case 'delete':
				$this->refused( PageRules::delete( $id ) ? '' : 'gone' );
				$this->list_again();
				break;
		}
		wp_send_json_error( array( 'error' => 'unknown' ), 400 );
	}

	private function list_again( string $said = '' ): void {
		wp_send_json_success( array( 'html' => $said, 'list' => self::items( true ) ) );
	}

	/**
	 * The rule in the form. Everything is cleaned by PageRules.
	 */
	private function sent(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in ajax().
		$known = array_map( 'strtolower', self::languages() );
		return array(
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PageRules::clean() and FindText::rule() do it, and say what they took out.
			'find'  => isset( $_POST['find'] ) && is_string( $_POST['find'] ) ? (string) wp_unslash( $_POST['find'] ) : '',
			'html'  => isset( $_POST['html'] ) && is_string( $_POST['html'] ) ? (string) wp_unslash( $_POST['html'] ) : '',
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'langs' => array_values( array_intersect( $known, isset( $_POST['langs'] ) ? explode( ',', strtolower( sanitize_text_field( wp_unslash( $_POST['langs'] ) ) ) ) : array() ) ),
			'pages' => isset( $_POST['pages'] ) && is_string( $_POST['pages'] ) ? array_filter( explode( "\n", (string) wp_unslash( $_POST['pages'] ) ), 'strlen' ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PageRules::path()
			'first' => ! empty( $_POST['first'] ),
			'case'  => ! empty( $_POST['case'] ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	private function refused( string $why ): void {
		if ( '' === $why ) {
			return;
		}
		$words = array(
			'empty' => __( 'Write the words to find.', 'translate-rocket' ),
			'long'  => __( 'This text is too long: use a shorter one.', 'translate-rocket' ),
			'html'  => __( 'This text is too long: use a shorter one.', 'translate-rocket' ),
			'tags'  => __( 'In «Find» write only plain words, no HTML tags.', 'translate-rocket' ),
			'words' => __( 'Write at least one letter or number to find.', 'translate-rocket' ),
			'page'  => __( 'One of the page addresses is not written correctly: remove it and choose the page again.', 'translate-rocket' ),
			'many'  => __( 'There are already 100 rules: delete one that you no longer use.', 'translate-rocket' ),
			'gone'  => __( 'This rule is no longer there: reload the page.', 'translate-rocket' ),
		);
		wp_send_json_error( array( 'error' => $words[ $why ] ?? $why, 'why' => $why ) );
	}

	/**
	 * Say it when something typed was not allowed.
	 */
	private static function cut( string $typed, string $clean ): string {
		$bits = static function ( string $t ): int {
			$n = 0;
			foreach ( preg_match_all( '~<([a-z!][a-z0-9-]*)([^>]*)~i', $t, $m, PREG_SET_ORDER ) ? $m : array() as $x ) {
				$n += 1 + (int) preg_match_all( '~[a-z-]+\s*=\s*(?=["\'\w#/])~i', (string) preg_replace( '~\s(?:rel|style|href)\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', ' ', $x[2] ) );
				$n += (int) preg_match_all( '~[\w-]+\s*:~', preg_match( '~\sstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $x[2], $s ) ? implode( '', array_slice( $s, 1 ) ) : '' );
			}
			return $n + (int) preg_match_all( '~(?:javascript|vbscript|data)\s*:~i', $t );
		};
		return $bits( $typed ) > $bits( $clean ) ? '<div class="notice notice-warning inline"><p>' . esc_html__( 'Some of the HTML is not allowed here and was taken out. The result is the one shown on this page.', 'translate-rocket' ) . '</p></div>' : '';
	}

	/**
	 * Sentences of the site before and after.
	 */
	private static function before_after( array $r ): string {
		$h    = '<div class="trrocket-card trr-pr-try"><h2 tabindex="-1">' . esc_html__( 'Before and after', 'translate-rocket' ) . '</h2>';
		$list = PageRules::examples( $r, Plugin::instance()->router()->default_language(), FindReplace::languages() );
		if ( ! $list ) {
			return $h . '<p><strong>' . esc_html__( 'No sentence of your site has these words.', 'translate-rocket' ) . '</strong> ' . esc_html__( 'Check how they are written on the page, and the languages and pages you chose.', 'translate-rocket' ) . '</p></div>';
		}
		$h .= '<p class="description">' . esc_html__( 'Some sentences of your site. Nothing is saved and nothing changes yet. The colours and sizes of your theme are seen on the page itself.', 'translate-rocket' ) . '</p><ul class="trr-fr-rows">';
		foreach ( $list as $e ) {
			$at = 'lang="' . esc_attr( str_replace( '_', '-', Languages::locale( $e['lang'] ) ? Languages::locale( $e['lang'] ) : $e['lang'] ) ) . '" dir="' . ( Languages::is_rtl( $e['lang'] ) ? 'rtl' : 'ltr' ) . '"';
			$h .= '<li class="trr-pr-ex"><span class="trr-fr-lang">' . wp_kses( Flags::svg( $e['lang'] ), Kses::html_rules() ) . ' ' . esc_html( Languages::label( $e['lang'] ) ) . '</span>'
				. '<div class="trr-fr-text trr-fr-before" ' . $at . '><b class="screen-reader-text">' . esc_html__( 'Before:', 'translate-rocket' ) . ' </b>' . self::safe( $e['before'] ) . '</div>'
				. '<div class="trr-fr-text trr-fr-after" ' . $at . '><b class="screen-reader-text">' . esc_html__( 'After:', 'translate-rocket' ) . ' </b>' . self::safe( $e['after'] ) . '</div></li>';
		}
		return $h . '</ul></div>';
	}
}
