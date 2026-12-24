<?php
/**
 * The «Visitor suggestions» screen (24/12/2026): one list with the original, the translation of today and the proposal,
 * and three answers: approve, correct and approve, discard.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Coexistence;
use TranslateRocket\Frontend\InlineText;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Suggestions;

defined( 'ABSPATH' ) || exit;

/**
 * Visitor suggestions screen.
 */
class SuggestionsPage {

	/**
	 * Its guide on translaterocket.com, in the language of the admin (Admin::doc()).
	 */
	const GUIDE = '/features/visitor-suggestions/';

	const SLUG     = 'translate-rocket-suggestions';
	const NONCE    = 'trrocket_suggestions_page';
	const PER_PAGE = 20;

	/**
	 * The owner's own version that could not be saved: nothing typed is lost.
	 *
	 * @var array{id:int,text:string,why:string}|null
	 */
	private $typed = null;

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_init', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Menu entry, with how many wait.
	 */
	public function menu(): void {
		Suggestions::book(); // the daily round is lost when the plugin is switched off and on
		$name = __( 'Visitor suggestions', 'translate-rocket' );
		$n    = current_user_can( 'manage_options' ) ? Suggestions::count() : 0;
		$more = $n > 0 ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $n ) ) . '</span><span class="screen-reader-text">' . esc_html( /* translators: %d: number of suggestions */ sprintf( __( 'Waiting for you: %d', 'translate-rocket' ), $n ) ) . '</span></span>' : '';
		add_submenu_page( 'translate-rocket', $name, $name . $more, 'manage_options', self::SLUG, array( $this, 'render' ) );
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
		wp_enqueue_style( 'trrocket-suggestions-admin', TRROCKET_URL . 'assets/css/suggestions-admin.css', array( 'trrocket-admin' ), Plugin::asset_ver( 'assets/css/suggestions-admin.css' ) );
	}

	/* ------------------------------------------------------------------ actions */

	/**
	 * Settings, approve, discard. Every one asks for the right to manage the site and a fresh nonce, and only by POST.
	 */
	public function handle(): void {
		if ( ! isset( $_POST['trrsg'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = isset( $_POST['trrsg_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['trrsg_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			$this->go( array( 'done' => 'expired' ) );
		}
		$do = sanitize_text_field( wp_unslash( $_POST['trrsg'] ) );
		if ( 'settings' === $do ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is cleaned by save_settings().
			$in = isset( $_POST['sg'] ) && is_array( $_POST['sg'] ) ? wp_unslash( $_POST['sg'] ) : array();
			if ( ! empty( $in['on'] ) && empty( $in['langs'] ) ) {
				unset( $in['on'] );
				Suggestions::save_settings( $in );
				$this->go( array( 'done' => 'nolang' ), 'trr-sg-msg' );
			}
			Suggestions::save_settings( $in );
			$this->go( array( 'done' => empty( $in['on'] ) ? 'off' : 'on' ), 'trr-sg-msg' );
		}
		// Back to the same part of the list.
		$keep = array_filter(
			array(
				'lang' => isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '',
				'n'    => isset( $_POST['n'] ) ? absint( $_POST['n'] ) : 0,
			)
		);
		if ( preg_match( '/^(approve|edit|discard):(\d+)$/', $do, $m ) ) {
			$this->one( $m[1], (int) $m[2], $keep );
			return;
		}
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_slice( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) ), 0, 200 ) : array();
		if ( in_array( $do, array( 'approve', 'discard' ), true ) ) {
			if ( ! $ids ) {
				$this->go( $keep + array( 'done' => 'nothing' ), 'trr-sg-msg' );
			}
			$n    = 0;
			$left = 0;
			foreach ( $ids as $id ) {
				$ok = 'approve' === $do ? '' === Suggestions::approve( $id, null ) : Suggestions::discard( $id );
				$ok ? ++$n : ++$left;
			}
			$this->go(
				$keep + array(
					'done' => 'approve' === $do ? 'many' : 'manyout',
					'a'    => $n,
					'b'    => $left,
				),
				'trr-sg-msg'
			);
		}
	}

	/**
	 * One suggestion.
	 *
	 * @param string              $do   approve, edit or discard.
	 * @param int                 $id   Suggestion.
	 * @param array<string,mixed> $keep Where in the list.
	 */
	private function one( string $do, int $id, array $keep ): void {
		// phpcs:disable WordPress.Security.NonceVerification -- checked in handle().
		if ( 'discard' === $do ) {
			$this->go( $keep + array( 'done' => Suggestions::discard( $id ) ? 'out' : 'none' ), 'trr-sg-msg' );
		}
		$seen = isset( $_POST['seen'][ $id ] ) && is_string( $_POST['seen'][ $id ] ) ? sanitize_key( wp_unslash( $_POST['seen'][ $id ] ) ) : '';
		$text = null;
		if ( 'edit' === $do ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- InlineText::sanitize() is sanitize_textarea_field() that keeps our marks.
			$text = isset( $_POST['text'][ $id ] ) && is_string( $_POST['text'][ $id ] ) ? InlineText::sanitize( wp_unslash( $_POST['text'][ $id ] ) ) : '';
		}
		// phpcs:enable
		$why = Suggestions::approve( $id, $seen, $text );
		if ( '' === $why ) {
			$this->go( $keep + array( 'done' => 'ok' ), 'trr-sg-msg' );
		}
		if ( null !== $text && 'none' !== $why ) {
			$this->typed = array(
				'id'   => $id,
				'text' => $text,
				'why'  => $why,
			);
			return; // the screen is drawn now, with what was typed still there
		}
		$this->go( $keep + array( 'done' => $why ), 'trr-sg-msg' );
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

	/* ------------------------------------------------------------------- screen */

	/**
	 * Why a suggestion could not be approved.
	 */
	private static function why( string $k ): string {
		$all = array(
			'none'    => __( 'That suggestion is no longer in the list: perhaps somebody already answered it.', 'translate-rocket' ),
			'gone'    => __( 'The original sentence is no longer on your site, so there is nothing to translate. You can discard this suggestion.', 'translate-rocket' ),
			'nolang'  => __( 'This language is no longer on your site.', 'translate-rocket' ),
			'locked'  => __( 'You excluded this text from translation, or fixed it in the glossary. Change it there, or discard this suggestion.', 'translate-rocket' ),
			'changed' => __( 'The translation changed while you were deciding. It is shown again below as it is now: look at it before approving.', 'translate-rocket' ),
			'refused' => __( 'Not saved: every mark such as <1>…</1> must be there once, as in the original, because it holds the place of a link or a formatted word.', 'translate-rocket' ),
			'already' => '',
		);
		return $all[ $k ] ?? '';
	}

	/**
	 * The message after an action.
	 */
	private function message(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- only which sentence to show.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$a    = isset( $_GET['a'] ) ? absint( $_GET['a'] ) : 0;
		$b    = isset( $_GET['b'] ) ? absint( $_GET['b'] ) : 0;
		// phpcs:enable
		$ok = array(
			'ok'      => __( 'Approved: your visitors read it from now on.', 'translate-rocket' ),
			'out'     => __( 'Discarded. Your translation stays as it was.', 'translate-rocket' ),
			'on'      => __( 'Saved. The button is on your translated pages.', 'translate-rocket' ),
			'off'     => __( 'Saved. The button is not shown on your site.', 'translate-rocket' ),
			/* translators: %d: how many. */
			'many'    => sprintf( __( 'Approved: %d.', 'translate-rocket' ), $a ) . ( $b ? ' ' . sprintf( /* translators: %d: how many. */ __( 'Left in the list: %d. Their translation changed after the suggestion, or something else needs your eyes: look at them one by one.', 'translate-rocket' ), $b ) : '' ),
			/* translators: %d: how many. */
			'manyout' => sprintf( __( 'Discarded: %d.', 'translate-rocket' ), $a ),
		);
		$no = array(
			'nothing' => __( 'Tick at least one suggestion first.', 'translate-rocket' ),
			'nolang'  => __( 'Choose at least one language: until then the button is not shown.', 'translate-rocket' ),
			'expired' => __( 'This screen had been open for too long. Nothing was changed: please do it again.', 'translate-rocket' ),
		);
		$bad = $this->typed ? self::why( $this->typed['why'] ) : ( $no[ $done ] ?? self::why( $done ) );
		if ( '' !== $bad ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $bad ) . '</p></div>';
		} elseif ( isset( $ok[ $done ] ) ) {
			echo '<div class="notice notice-success inline is-dismissible" role="status"><p>' . esc_html( $ok[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * Hidden fields every form carries.
	 */
	private function nonce(): void {
		wp_nonce_field( self::NONCE, 'trrsg_nonce', false );
	}

	/**
	 * The screen.
	 */
	public function render(): void {
		$set     = Suggestions::settings();
		$waiting = Suggestions::waiting();
		?>
		<div class="wrap trrocket-wrap trr-sg">
			<?php Admin::header( self::SLUG ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Visitor suggestions', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'On your translated pages a small button lets a visitor choose a sentence and write a better translation. No account is needed. The proposals arrive here, and nothing changes on your site until you approve them. Visitors never see what others proposed. No name, e-mail or IP address is kept.', 'translate-rocket' ) ); ?></h1>
			<p class="trrocket-tagline"><?php esc_html_e( 'Your readers often know their language better than a machine: let them tell you, and decide yourself.', 'translate-rocket' ); ?></p>
			<?php
			echo '<div id="trr-sg-msg">'; // where the screen opens after an answer: the message, then the list
			$this->message();
			echo '</div>';
			if ( Coexistence::on() ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another translation plugin is active, so visitors do not see your TranslateRocket pages yet, nor this button.', 'translate-rocket' ) . '</p></div>';
			}
			if ( $waiting || $set['on'] ) {
				$this->listing( $waiting );
				$this->form( $set );
			} else {
				$this->form( $set );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Where and how the button is shown.
	 *
	 * @param array<string,mixed> $set Settings.
	 */
	private function form( array $set ): void {
		$router = Plugin::instance()->router();
		$langs  = $router->secondary_languages();
		$first  = ! is_array( get_option( Suggestions::OPT ) );
		?>
		<div class="trrocket-card trr-sg-card" id="trr-sg-set">
			<h2><?php esc_html_e( 'The button on your site', 'translate-rocket' ); ?></h2>
			<?php if ( ! $langs ) : ?>
				<p><?php esc_html_e( 'Choose the languages of your site first: the button is shown only on translated pages.', 'translate-rocket' ); ?></p>
				<p><a class="button button-primary trr-sg-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=translate-rocket' ) ); ?>"><?php esc_html_e( 'Choose the languages', 'translate-rocket' ); ?></a></p>
				<?php
				echo '</div>';
				return;
			endif;
			?>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<?php $this->nonce(); ?>
				<input type="hidden" name="trrsg" value="settings" />
				<p class="trr-sg-field"><label class="trr-sg-choice"><input type="checkbox" name="sg[on]" value="1" <?php checked( $set['on'] ); ?> /> <?php esc_html_e( 'Let visitors suggest a better translation', 'translate-rocket' ); ?></label></p>
				<fieldset class="trr-sg-field">
					<legend class="trr-sg-label"><?php esc_html_e( 'In these languages', 'translate-rocket' ); ?></legend>
					<div class="trr-sg-choices">
						<?php foreach ( $langs as $l ) : ?>
							<label class="trr-sg-choice"><input type="checkbox" name="sg[langs][]" value="<?php echo esc_attr( $l ); ?>" <?php checked( $first || in_array( $l, $set['langs'], true ) ); ?> /> <span><?php echo wp_kses_post( Admin::lang_html( $l ) ); ?><?php echo $router->is_offline( $l ) ? ' <small>' . esc_html__( '(offline: visitors do not see it yet)', 'translate-rocket' ) . '</small>' : ''; ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<div class="trr-adv">
					<fieldset class="trr-sg-field">
						<legend class="trr-sg-label"><?php esc_html_e( 'Corner of the page', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'In a language read from right to left the corners are swapped by themselves. If the language switcher or the chat is in the same corner, the button moves above it.', 'translate-rocket' ) ); ?></legend>
						<div class="trr-sg-choices">
							<label class="trr-sg-choice"><input type="radio" name="sg[side]" value="start" <?php checked( $set['side'], 'start' ); ?> /> <?php esc_html_e( 'Bottom left', 'translate-rocket' ); ?></label>
							<label class="trr-sg-choice"><input type="radio" name="sg[side]" value="end" <?php checked( $set['side'], 'end' ); ?> /> <?php esc_html_e( 'Bottom right', 'translate-rocket' ); ?></label>
						</div>
					</fieldset>
					<p class="trr-sg-field">
						<label class="trr-sg-label" for="trr-sg-x"><?php esc_html_e( 'Pages without the button (optional)', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'One address per line, without the language: /contact/ counts in every language. An asterisk stands for anything: /shop/* is the shop and all its pages. The cart, the checkout, the account, private pages and pages with a password never have it.', 'translate-rocket' ) ); ?></label>
						<textarea id="trr-sg-x" name="sg[exclude]" rows="3" placeholder="/contact/&#10;/shop/*"><?php echo esc_textarea( implode( "\n", $set['exclude'] ) ); ?></textarea>
					</p>
					<div class="trr-sg-field">
						<label class="trr-sg-choice"><input type="checkbox" name="sg[digest]" value="1" <?php checked( $set['digest'] ); ?> /> <?php esc_html_e( 'Send me an e-mail when new suggestions arrive, once a day at most', 'translate-rocket' ); ?></label>
						<label class="trr-sg-label trr-sg-mail" for="trr-sg-m"><?php esc_html_e( 'To this address', 'translate-rocket' ); ?></label>
						<input type="email" id="trr-sg-m" name="sg[mail]" value="<?php echo esc_attr( $set['mail'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" />
						<span class="description"><?php esc_html_e( 'Empty: the address of the site in Settings → General.', 'translate-rocket' ); ?></span>
					</div>
				</div>
				<p class="trr-sg-actions"><button type="submit" class="button button-primary trr-sg-btn"><?php esc_html_e( 'Save', 'translate-rocket' ); ?></button></p>
				<p class="description"><?php echo esc_html( /* translators: 1: days, 2: days. */ sprintf( __( 'Suggestions without an answer are deleted after %1$d days, the answered ones after %2$d.', 'translate-rocket' ), Suggestions::KEEP_PENDING, Suggestions::KEEP_DECIDED ) ); ?></p>
			</form>
		</div>
		<?php
	}

	/**
	 * The list.
	 *
	 * @param array<string,int> $waiting How many wait, by language.
	 */
	private function listing( array $waiting ): void {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- which part of the list; $_REQUEST because a refused correction draws the screen from its own POST.
		$lang = isset( $_REQUEST['lang'] ) ? sanitize_key( $_REQUEST['lang'] ) : '';
		$page = isset( $_REQUEST['n'] ) ? max( 1, absint( $_REQUEST['n'] ) ) : 1;
		// phpcs:enable
		$all   = array_sum( $waiting );
		$lang  = isset( $waiting[ $lang ] ) ? $lang : '';
		$total = '' === $lang ? $all : $waiting[ $lang ];
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		$rows  = $total ? Suggestions::rows( $lang, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) : array();
		?>
		<div class="trrocket-card trr-sg-card" id="trr-sg-list">
			<h2><?php esc_html_e( 'Waiting for you', 'translate-rocket' ); ?> <span class="trr-sg-count"><?php echo esc_html( number_format_i18n( $all ) ); ?></span></h2>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'Nothing to read for now. When a visitor suggests a translation you find it here.', 'translate-rocket' ); ?></p>
				<?php
				echo '</div>';
				return;
			endif;
			if ( count( $waiting ) > 1 ) :
				?>
				<nav class="trr-sg-langs" aria-label="<?php esc_attr_e( 'Filter by language', 'translate-rocket' ); ?>">
					<a class="trr-sg-lang<?php echo '' === $lang ? ' is-on' : ''; ?>"<?php echo '' === $lang ? ' aria-current="true"' : ''; ?> href="<?php echo esc_url( self::url() . '#trr-sg-list' ); ?>"><?php esc_html_e( 'All', 'translate-rocket' ); ?> <span><?php echo esc_html( number_format_i18n( $all ) ); ?></span></a>
					<?php foreach ( $waiting as $l => $n ) : ?>
						<a class="trr-sg-lang<?php echo $l === $lang ? ' is-on' : ''; ?>"<?php echo $l === $lang ? ' aria-current="true"' : ''; ?> href="<?php echo esc_url( self::url( array( 'lang' => $l ) ) . '#trr-sg-list' ); ?>"><?php echo wp_kses_post( Admin::lang_html( $l ) ); ?> <span><?php echo esc_html( number_format_i18n( $n ) ); ?></span></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<?php $this->nonce(); ?>
				<?php // The first button of a form is what the Enter key presses: this one does nothing. ?>
				<button type="submit" disabled hidden></button>
				<input type="hidden" name="lang" value="<?php echo esc_attr( $lang ); ?>" />
				<input type="hidden" name="n" value="<?php echo (int) $page; ?>" />
				<?php if ( count( $rows ) > 1 ) : ?>
					<div class="trr-sg-bulk">
						<label class="trr-sg-tick"><input type="checkbox" id="trr-sg-all" /> <?php esc_html_e( 'Select all on this page', 'translate-rocket' ); ?></label>
						<button type="submit" class="button trr-sg-btn" name="trrsg" value="approve"><?php esc_html_e( 'Approve selected', 'translate-rocket' ); ?></button>
						<button type="submit" class="button trr-sg-btn" name="trrsg" value="discard"><?php esc_html_e( 'Discard selected', 'translate-rocket' ); ?></button>
					</div>
				<?php endif; ?>
				<ul class="trr-sg-list">
					<?php
					foreach ( $rows as $r ) {
						$this->item( $r );
					}
					?>
				</ul>
			</form>
			<script>( function () { var a = document.getElementById( 'trr-sg-all' ); if ( a ) { a.addEventListener( 'change', function () { document.querySelectorAll( '#trr-sg-list input[name="ids[]"]' ).forEach( function ( c ) { c.checked = a.checked; } ); } ); } } )();</script>
			<?php if ( $pages > 1 ) : ?>
				<nav class="trr-sg-pages" aria-label="<?php esc_attr_e( 'Pages of the list', 'translate-rocket' ); ?>">
					<?php if ( $page > 1 ) : ?>
						<a class="button trr-sg-btn" href="<?php echo esc_url( self::url( array_filter( array( 'n' => $page - 1, 'lang' => $lang ) ) ) . '#trr-sg-list' ); ?>"><?php esc_html_e( 'Previous', 'translate-rocket' ); ?></a>
					<?php endif; ?>
					<span><?php echo esc_html( $page . ' / ' . $pages ); ?></span>
					<?php if ( $page < $pages ) : ?>
						<a class="button trr-sg-btn" href="<?php echo esc_url( self::url( array_filter( array( 'n' => $page + 1, 'lang' => $lang ) ) ) . '#trr-sg-list' ); ?>"><?php esc_html_e( 'Next', 'translate-rocket' ); ?></a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One suggestion.
	 *
	 * @param object $r Row of Suggestions::rows().
	 */
	private function item( object $r ): void {
		$id     = (int) $r->id;
		$lang   = (string) $r->language;
		$router = Plugin::instance()->router();
		$typed  = $this->typed && $this->typed['id'] === $id ? $this->typed['text'] : null;
		$dir    = Languages::is_rtl( $lang ) ? 'rtl' : 'ltr';
		$from   = $router->default_language();
		$stop   = '' !== $r->why;
		$page   = '' !== $r->page && ! $stop ? $router->language_base( $lang ) . $router->translated_link_path( (string) $r->page, $lang ) : '';
		list( $old, $new ) = self::differences( (string) $r->now, (string) $r->proposal, $lang );
		$name = Languages::label( $lang ) . ': ' . wp_html_excerpt( Suggestions::plain( (string) $r->proposal ), 60, '…' );
		$row  = static function ( string $label, string $html, string $l, string $d, string $cls = '' ): void {
			echo '<div class="trr-sg-row ' . esc_attr( $cls ) . '"><span class="trr-sg-what">' . esc_html( $label ) . '</span><p lang="' . esc_attr( $l ) . '" dir="' . esc_attr( $d ) . '">' . $html . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by InlineText::admin_html() and differences().
		};
		?>
		<li id="trr-sg-<?php echo (int) $id; ?>">
			<div class="trr-sg-top">
				<label class="trr-sg-tick"><input type="checkbox" name="ids[]" value="<?php echo (int) $id; ?>" /><span class="screen-reader-text"><?php echo esc_html( $name ); ?></span> <?php echo wp_kses_post( Admin::lang_html( $lang ) ); ?></label>
				<?php if ( (int) $r->hits > 1 ) : ?>
					<span class="trr-sg-hits"><?php echo esc_html( /* translators: %d: how many visitors wrote the same words. */ sprintf( __( 'Proposed %d times', 'translate-rocket' ), (int) $r->hits ) ); ?></span>
				<?php endif; ?>
				<span class="trr-sg-when"><?php echo esc_html( /* translators: %s: a length of time, for example «3 hours». */ sprintf( __( '%s ago', 'translate-rocket' ), human_time_diff( (int) strtotime( $r->created . ' UTC' ) ) ) ); ?></span>
				<?php if ( '' !== $page ) : ?>
					<a class="trr-sg-page" href="<?php echo esc_url( $page ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the page', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'translate-rocket' ); ?></span></a>
				<?php endif; ?>
			</div>
			<?php
			if ( $stop ) {
				echo '<p class="trr-sg-warn">' . esc_html( self::why( (string) $r->why ) ) . '</p>';
			} elseif ( $r->changed ) {
				echo '<p class="trr-sg-warn">' . esc_html__( 'The translation has changed since the visitor wrote this. Compare the proposal with the one of today.', 'translate-rocket' ) . '</p>';
			}
			if ( null !== $r->original ) {
				$row( __( 'Original', 'translate-rocket' ), InlineText::admin_html( (string) $r->original ), $from, Languages::is_rtl( $from ) ? 'rtl' : 'ltr' );
				if ( '' !== $r->now ) {
					$row( __( 'Today', 'translate-rocket' ), $old, $lang, $dir );
				} else {
					$row( __( 'Today', 'translate-rocket' ), '<em>' . esc_html__( 'Not translated yet', 'translate-rocket' ) . '</em>', get_user_locale(), is_rtl() ? 'rtl' : 'ltr' );
				}
			}
			if ( $r->changed && ! $stop && '' !== $r->was ) {
				$row( __( 'When proposed', 'translate-rocket' ), InlineText::admin_html( (string) $r->was ), $lang, $dir );
			}
			$row( __( 'Proposed', 'translate-rocket' ), $new, $lang, $dir, 'is-new' );
			if ( '' !== $r->note ) {
				$row( __( 'Note', 'translate-rocket' ), esc_html( (string) $r->note ), '', 'auto', 'is-note' );
			}
			?>
			<input type="hidden" name="seen[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $r->seen ); ?>" />
			<div class="trr-sg-do">
				<?php if ( ! $stop ) : ?>
					<button type="submit" class="button button-primary trr-sg-btn" name="trrsg" value="approve:<?php echo (int) $id; ?>"><?php esc_html_e( 'Approve', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
				<?php endif; ?>
				<button type="submit" class="button trr-sg-btn" name="trrsg" value="discard:<?php echo (int) $id; ?>"><?php esc_html_e( 'Discard', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
			</div>
			<?php if ( ! $stop ) : ?>
				<details class="trr-sg-edit"<?php echo null !== $typed ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Correct it first', 'translate-rocket' ); ?></summary>
					<label class="screen-reader-text" for="trr-sg-t-<?php echo (int) $id; ?>"><?php esc_html_e( 'Your version', 'translate-rocket' ); ?></label>
					<textarea id="trr-sg-t-<?php echo (int) $id; ?>" name="text[<?php echo (int) $id; ?>]" rows="3" lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo esc_attr( $dir ); ?>"><?php echo esc_textarea( null !== $typed ? $typed : (string) $r->proposal ); ?></textarea>
					<?php if ( InlineText::has_parts( (string) $r->original ) ) : ?>
						<p class="description"><?php esc_html_e( 'Keep the marks such as <1>…</1>: they hold the place of a link or a formatted word. You can move them.', 'translate-rocket' ); ?></p>
					<?php endif; ?>
					<button type="submit" class="button button-primary trr-sg-btn" name="trrsg" value="edit:<?php echo (int) $id; ?>"><?php esc_html_e( 'Save my version', 'translate-rocket' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
				</details>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * The two texts with what differs marked, word by word; letter by letter where words have no spaces.
	 *
	 * @param string $a    Text of today.
	 * @param string $b    Proposal.
	 * @param string $lang Language.
	 * @return array{0:string,1:string} Safe HTML.
	 */
	public static function differences( string $a, string $b, string $lang ): array {
		if ( '' === $a ) {
			return array( '', InlineText::admin_html( $b ) );
		}
		$cut = static function ( string $t ) use ( $lang ): array {
			$letters = preg_match( '/^(?:ja|zh|th|lo|km|my)/', $lang ) ? '|[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]' : '';
			preg_match_all( '#</?\d{1,3}/?>' . $letters . '|\s+|[\p{L}\p{M}\p{N}]+|.#us', $t, $m );
			return $m[0];
		};
		$x   = $cut( $a );
		$y   = $cut( $b );
		$n   = count( $x );
		$m   = count( $y );
		$in  = 0;
		while ( $in < $n && $in < $m && $x[ $in ] === $y[ $in ] ) {
			++$in;
		}
		$end = 0;
		while ( $end < $n - $in && $end < $m - $in && $x[ $n - 1 - $end ] === $y[ $m - 1 - $end ] ) {
			++$end;
		}
		$p    = array_slice( $x, $in, $n - $in - $end );
		$q    = array_slice( $y, $in, $m - $in - $end );
		$cp   = count( $p );
		$cq   = count( $q );
		$same = array( array_fill( 0, $cp, false ), array_fill( 0, $cq, false ) );
		if ( $cp && $cq && $cp * $cq <= 90000 ) { // longer than that: everything between the two equal ends is marked
			$t = array_fill( 0, $cp + 1, array_fill( 0, $cq + 1, 0 ) );
			for ( $i = $cp - 1; $i >= 0; $i-- ) {
				for ( $j = $cq - 1; $j >= 0; $j-- ) {
					$t[ $i ][ $j ] = $p[ $i ] === $q[ $j ] ? $t[ $i + 1 ][ $j + 1 ] + 1 : max( $t[ $i + 1 ][ $j ], $t[ $i ][ $j + 1 ] );
				}
			}
			$i = 0;
			$j = 0;
			while ( $i < $cp && $j < $cq ) {
				if ( $p[ $i ] === $q[ $j ] ) {
					$same[0][ $i++ ] = true;
					$same[1][ $j++ ] = true;
				} elseif ( $t[ $i + 1 ][ $j ] >= $t[ $i ][ $j + 1 ] ) {
					++$i;
				} else {
					++$j;
				}
			}
		}
		$draw = static function ( array $all, array $mid, array $same, string $tag ) use ( $in, $end ): string {
			$html = InlineText::admin_html( implode( '', array_slice( $all, 0, $in ) ) );
			$run  = '';
			$on   = false;
			$put  = static function () use ( &$html, &$run, &$on, $tag ): void {
				if ( '' !== $run ) {
					$safe  = InlineText::admin_html( $run );
					$html .= $on && '' !== trim( $run ) ? "<{$tag}>{$safe}</{$tag}>" : $safe;
				}
				$run = '';
			};
			foreach ( $mid as $i => $w ) {
				// A space between two changed words belongs to the change.
				$diff = ! $same[ $i ] || ( $on && '' === trim( $w ) && isset( $same[ $i + 1 ] ) && ! $same[ $i + 1 ] );
				if ( $diff !== $on ) {
					$put();
					$on = $diff;
				}
				$run .= $w;
			}
			$put();
			return $html . ( $end ? InlineText::admin_html( implode( '', array_slice( $all, -$end ) ) ) : '' );
		};
		return array( $draw( $x, $p, $same[0], 'del' ), $draw( $y, $q, $same[1], 'ins' ) );
	}
}
