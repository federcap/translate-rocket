<?php
/**
 * The «Find and replace» screen.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Database;
use TranslateRocket\FindReplace;
use TranslateRocket\Flags;
use TranslateRocket\Frontend\InlineText;
use TranslateRocket\Kses;
use TranslateRocket\Languages;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Three moments: what to look for, every change before and after with a tick, the outcome with its Undo. The work is in
 * FindReplace; here the request is checked and the answer drawn. The script (assets/js/find-replace.js) asks for one step
 * of a few seconds at a time.
 */
class FindReplacePage {

	const SLUG   = 'translate-rocket-replace';
	const ACTION = 'trrocket_find_replace';
	const GUIDE  = '/features/find-and-replace/';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 12 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
	}

	public function menu(): void {
		add_submenu_page( 'translate-rocket', __( 'Find and replace', 'translate-rocket' ), __( 'Find and replace', 'translate-rocket' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * The kinds of replacement offered, at the top of the screen when there is more than one: id => title, words, drawing
	 * function. «Simple» changes the saved translations; «Advanced» (PageRulesPage) works on the page.
	 *
	 * @return array<string,array{0:string,1:string,2:callable}>
	 */
	public static function modes(): array {
		$modes = array(
			'simple' => array(
				__( 'Simple: change the words', 'translate-rocket' ),
				__( 'Changes the translations already saved.', 'translate-rocket' ),
				array( __CLASS__, 'simple' ),
			),
			'advanced' => array(
				__( 'Advanced: formatting and HTML', 'translate-rocket' ),
				__( 'Bold, colour, links or HTML in place of some words, on the page. Articles and saved translations do not change.', 'translate-rocket' ),
				array( PageRulesPage::class, 'draw' ),
			),
		);
		/**
		 * The kinds of replacement on the «Find and replace» screen.
		 *
		 * @param array<string,array> $modes id => array( title, words, callable that draws it ).
		 */
		return (array) apply_filters( 'trrocket_find_replace_modes', $modes );
	}

	/**
	 * The button that opens this screen from Translations and Memory.
	 */
	public static function button( string $lang = '', string $page = '', string $find = '' ): void {
		$args = array_filter( array( 'page' => self::SLUG, 'lang' => $lang, 'loc' => $page, 'find' => $find ), 'strlen' );
		echo '<a class="button trr-fr-open" href="' . esc_url( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) ) ) . '">' . esc_html( '' !== $page ? __( 'Find and replace on this page', 'translate-rocket' ) : __( 'Find and replace', 'translate-rocket' ) ) . '</a> ';
	}

	public function assets( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'trrocket-find-replace', TRROCKET_URL . 'assets/css/find-replace.css', array( 'trrocket-admin' ), \TranslateRocket\Plugin::asset_ver( 'assets/css/find-replace.css' ) );
		wp_enqueue_script( 'trrocket-find-replace', TRROCKET_URL . 'assets/js/find-replace.js', array(), \TranslateRocket\Plugin::asset_ver( 'assets/js/find-replace.js' ), true );
		wp_localize_script(
			'trrocket-find-replace',
			'TRRocketFR',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::ACTION,
				'nonce'  => wp_create_nonce( self::ACTION ),
				'i18n'   => array(
					/* translators: %s: number of sentences. */
					'go'       => __( 'Replace in the ticked sentences (%s)', 'translate-rocket' ),
					'none'     => __( 'Tick at least one sentence', 'translate-rocket' ),
					'looking'  => __( 'Looking through your translations…', 'translate-rocket' ),
					'applying' => __( 'Replacing…', 'translate-rocket' ),
					'undoing'  => __( 'Putting the translations back…', 'translate-rocket' ),
					'nopage'   => __( 'No page with this name.', 'translate-rocket' ),
					/* translators: %s: the technical reason, e.g. HTTP 524. */
					'site'     => __( 'Your own site did not answer the request (%s): reload the page and try again; if it repeats, ask your host.', 'translate-rocket' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------------------ the screen */

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap trrocket-wrap trr-fr">';
		Admin::header( self::SLUG );
		echo '<h1 class="trr-page-title">' . esc_html__( 'Find and replace', 'translate-rocket' ) . ' ';
		Admin::info_static( __( 'For a name that changed, a word translated the wrong way, a phone number: one search instead of opening every page. Links, bold words, codes such as %s and web addresses are never altered. Page addresses do not change either. Each sentence keeps the name of who translated it. The last five replacements can be undone.', 'translate-rocket' ) . ' ' . __( '«Advanced» works in another way: a rule changes the finished page while it is on, and nothing stays when you switch it off.', 'translate-rocket' ), Admin::doc( self::GUIDE ) );
		echo '</h1>';
		echo '<p class="trrocket-tagline">' . esc_html__( 'Change a word or a phrase everywhere. You see every change first, and you can undo it.', 'translate-rocket' ) . '</p>';

		if ( ! FindReplace::languages() ) {
			echo '<p>' . esc_html__( 'Add a target language first in TranslateRocket settings.', 'translate-rocket' ) . '</p></div>';
			return;
		}
		$modes = self::modes();
		$mode  = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$mode  = isset( $modes[ $mode ] ) ? $mode : (string) key( $modes );
		if ( count( $modes ) > 1 ) {
			echo '<nav class="trr-fr-modes" aria-label="' . esc_attr__( 'Kind of replacement', 'translate-rocket' ) . '">';
			foreach ( $modes as $id => $m ) {
				echo '<a class="trr-fr-mode' . ( $id === $mode ? ' is-on" aria-current="page' : '' ) . '" href="' . esc_url( add_query_arg( array( 'page' => self::SLUG, 'mode' => rawurlencode( (string) $id ) ), admin_url( 'admin.php' ) ) ) . '"><strong>' . esc_html( $m[0] ) . '</strong><span>' . esc_html( $m[1] ) . '</span></a>';
			}
			echo '</nav>';
		}
		call_user_func( $modes[ $mode ][2] );
		echo '</div>';
	}

	/**
	 * «Simple»: the form, and the places the script fills.
	 */
	public static function simple(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: the fields come filled in from a link.
		$langs = FindReplace::languages();
		$lang  = isset( $_GET['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
		$find  = isset( $_GET['find'] ) ? sanitize_text_field( wp_unslash( $_GET['find'] ) ) : '';
		$loc   = isset( $_GET['loc'] ) ? sanitize_key( wp_unslash( $_GET['loc'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$info = '' !== $loc ? Strings::page_info( $loc ) : null;
		$name = $info && $info->url ? Strings::heading_name( (string) $info->url, (string) $info->title ) : '';
		$loc  = '' !== $name ? $loc : '';
		?>
		<form class="trrocket-card trr-fr-form" id="trr-fr-form" autocomplete="off" novalidate>
			<div class="trr-fr-fields">
				<p class="trr-fr-field">
					<label for="trr-fr-find"><?php esc_html_e( 'Find', 'translate-rocket' ); ?></label>
					<input type="text" id="trr-fr-find" name="find" value="<?php echo esc_attr( $find ); ?>" maxlength="500" enterkeyhint="next" autocapitalize="off" />
					<span class="description"><?php esc_html_e( 'The words as they are now in the translation.', 'translate-rocket' ); ?></span>
				</p>
				<p class="trr-fr-field">
					<label for="trr-fr-replace"><?php esc_html_e( 'Replace with', 'translate-rocket' ); ?></label>
					<input type="text" id="trr-fr-replace" name="replace" value="" maxlength="1000" enterkeyhint="search" autocapitalize="off" />
					<span class="description"><?php esc_html_e( 'Leave it empty to take the words out.', 'translate-rocket' ); ?></span>
				</p>
				<p class="trr-fr-field">
					<label for="trr-fr-lang"><?php esc_html_e( 'Language', 'translate-rocket' ); ?></label>
					<select id="trr-fr-lang" name="lang">
						<option value=""><?php esc_html_e( 'All the languages', 'translate-rocket' ); ?></option>
						<?php foreach ( $langs as $l ) : ?>
							<option value="<?php echo esc_attr( $l ); ?>" <?php selected( $lang, $l ); ?>><?php echo esc_html( Languages::label( $l ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			</div>
			<details class="trr-fr-more" <?php echo '' !== $loc ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'More options', 'translate-rocket' ); ?></summary>
				<div class="trr-fr-options">
					<div class="trr-fr-page">
						<label for="trr-fr-page-q"><?php esc_html_e( 'Only on one page', 'translate-rocket' ); ?></label>
						<input type="search" id="trr-fr-page-q" placeholder="<?php esc_attr_e( 'The whole site: type here to choose a page', 'translate-rocket' ); ?>" aria-controls="trr-fr-pages" <?php echo '' !== $loc ? 'hidden' : ''; ?> />
						<input type="hidden" name="page_hash" id="trr-fr-page" value="<?php echo esc_attr( $loc ); ?>" />
						<ul class="trr-fr-pages" id="trr-fr-pages" hidden></ul>
						<p class="trr-fr-chosen" id="trr-fr-chosen" <?php echo '' !== $loc ? '' : 'hidden'; ?>><span><?php echo esc_html( $name ); ?></span> <button type="button" class="button" id="trr-fr-page-off"><?php esc_html_e( 'Back to the whole site', 'translate-rocket' ); ?></button></p>
						<p class="description"><?php esc_html_e( 'A sentence that is also on other pages changes there too.', 'translate-rocket' ); ?></p>
					</div>
					<label class="trr-fr-tick"><input type="checkbox" name="whole" value="1" checked /> <span><?php esc_html_e( 'Whole words only', 'translate-rocket' ); ?> <small><?php esc_html_e( '«art» does not change «party». In Chinese, Japanese and Thai, where words are not separated, it makes no difference.', 'translate-rocket' ); ?></small></span></label>
					<label class="trr-fr-tick"><input type="checkbox" name="case" value="1" /> <span><?php esc_html_e( 'Same capital letters', 'translate-rocket' ); ?> <small><?php esc_html_e( 'Without this, «hotel» also finds «Hotel» and «HOTEL», and the new word takes the same capitals.', 'translate-rocket' ); ?></small></span></label>
					<label class="trr-fr-tick"><input type="checkbox" name="manual" value="1" id="trr-fr-manual" /> <span><?php esc_html_e( 'Also the translations corrected by hand', 'translate-rocket' ); ?> <small><?php esc_html_e( 'Without this they stay as they are, and you are told how many there are.', 'translate-rocket' ); ?></small></span></label>
				</div>
			</details>
			<p class="trr-fr-go"><button type="submit" class="button button-primary" id="trr-fr-look" disabled><?php esc_html_e( 'Show me the changes', 'translate-rocket' ); ?></button> <span class="description"><?php esc_html_e( 'Nothing changes yet.', 'translate-rocket' ); ?></span></p>
		</form>
		<noscript><div class="notice notice-warning inline"><p><?php esc_html_e( 'This screen needs JavaScript in your browser.', 'translate-rocket' ); ?></p></div></noscript>
		<div class="notice notice-error inline trr-fr-error" id="trr-fr-error" role="alert" hidden><p></p></div>
		<div class="trrocket-card trr-fr-work" id="trr-fr-work" role="status" hidden>
			<strong class="trr-fr-work-txt"></strong>
			<div class="trr-prog"><div class="trr-prog-bar"><div class="trr-prog-fill" id="trr-fr-fill"></div></div></div>
			<p><span id="trr-fr-work-n"></span> <button type="button" class="button" id="trr-fr-stop"><?php esc_html_e( 'Stop', 'translate-rocket' ); ?></button></p>
			<p class="description trr-fr-leave"><?php esc_html_e( 'You can close this page: the work goes on by itself, or waits for you to come back.', 'translate-rocket' ); ?></p>
		</div>
		<div id="trr-fr-result"></div>
		<div id="trr-fr-ops"><?php echo self::latest(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in latest(). ?></div>
		<?php
	}

	/* ------------------------------------------------------------------------------ the requests */

	/**
	 * One door for the screen: who asks, the nonce, then what is asked.
	 */
	public function ajax(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'error' => __( 'Sorry, you are not allowed to do that.', 'translate-rocket' ) ), 403 );
		}
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'error' => __( 'This page has been open for too long: reload it and try again.', 'translate-rocket' ) ), 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		try {
			switch ( $do ) {
				case 'state':
					$this->answer( FindReplace::job() );
					break;
				case 'start':
					$no = FindReplace::start(
						array(
							// the text is looked for and written as it is typed; FindText::rule() cleans it and refuses tags
							'find'    => isset( $_POST['find'] ) ? (string) wp_unslash( $_POST['find'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
							'replace' => isset( $_POST['replace'] ) ? (string) wp_unslash( $_POST['replace'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
							'lang'    => isset( $_POST['lang'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['lang'] ) ) ) : '',
							'page'    => isset( $_POST['page_hash'] ) ? sanitize_key( wp_unslash( $_POST['page_hash'] ) ) : '',
							'whole'   => ! empty( $_POST['whole'] ),
							'case'    => ! empty( $_POST['case'] ),
							'manual'  => ! empty( $_POST['manual'] ),
						)
					);
					$this->refused( $no );
					$this->answer( FindReplace::step( 3 ) );
					break;
				case 'step':
					$this->answer( FindReplace::step( 4 ) );
					break;
				case 'rows':
					$job = FindReplace::job();
					if ( ! $job || $id !== $job['id'] || 'ready' !== $job['state'] ) {
						$this->refused( 'gone' );
					}
					$from = isset( $_POST['from'] ) ? absint( wp_unslash( $_POST['from'] ) ) : 0;
					wp_send_json_success( array( 'rows' => self::rows( $job, $from ), 'more' => $from + FindReplace::PER < $job['n']['rows'] ) );
					break;
				case 'apply':
					$ids = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array();
					$this->refused( FindReplace::apply( $id, isset( $_POST['only'] ) && '1' === $_POST['only'] ? 'only' : 'except', $ids ) );
					$this->answer( FindReplace::step( 3 ) );
					break;
				case 'undo':
					$this->refused( FindReplace::undo( $id ) );
					$this->answer( FindReplace::step( 3 ) );
					break;
				case 'stop':
					$ok = FindReplace::stop();
					$this->answer( FindReplace::job(), ! $ok );
					break;
				case 'pages':
					wp_send_json_success( array( 'pages' => self::pages( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' ) ) );
					break;
			}
		} catch ( \Throwable $e ) {
			\TranslateRocket\Logger::error( 'replace', $e->getMessage() );
			wp_send_json_error( array( 'error' => __( 'The database refused this step, and nothing of it was changed. Reload the page to go on from here.', 'translate-rocket' ), 'details' => $e->getMessage() ), 500 );
		}
		wp_send_json_error( array( 'error' => 'unknown' ), 400 );
	}

	/**
	 * Say why it cannot be done, if it cannot.
	 */
	private function refused( string $why ): void {
		if ( '' === $why ) {
			return;
		}
		$words = array(
			'empty' => __( 'Write the words to find.', 'translate-rocket' ),
			'long'  => __( 'This text is too long: use a shorter one.', 'translate-rocket' ),
			'tags'  => __( 'Only plain words here, no HTML tags: the links and the bold of a sentence stay as they are.', 'translate-rocket' ),
			'same'  => __( 'The new words are the same as the old ones.', 'translate-rocket' ),
			'lang'  => __( 'Choose one of the site\'s languages.', 'translate-rocket' ),
			'busy'  => __( 'Another replacement is in progress on this site: wait for it to end.', 'translate-rocket' ),
			'gone'  => __( 'This list is no longer the latest one: look again.', 'translate-rocket' ),
			'none'  => __( 'Tick at least one sentence', 'translate-rocket' ),
		);
		wp_send_json_error( array( 'error' => $words[ $why ] ?? $why, 'why' => $why ) );
	}

	/**
	 * Where the work is, with what to show.
	 *
	 * @param array|null $job  The job.
	 * @param bool       $wait Ask again in a moment.
	 */
	private function answer( ?array $job, bool $wait = false ): void {
		if ( ! $job ) {
			wp_send_json_success( array( 'state' => 'none', 'ops' => self::latest() ) );
		}
		$out = array( 'state' => $job['state'], 'id' => $job['id'], 'wait' => $wait || ! empty( $job['wait'] ) );
		switch ( $job['state'] ) {
			case 'scanning':
				$out['percent'] = min( 99, (int) floor( 100 * $job['after'] / max( 1, $job['max'] ) ) );
				$out['count']   = self::figure( __( 'Sentences found so far', 'translate-rocket' ), $job['n']['rows'] );
				break;
			case 'ready':
				$out['total'] = (int) $job['n']['rows'];
				$out['html']  = self::found( $job );
				$out['form']  = $job['rule'];
				break;
			case 'applying':
				$out['percent'] = min( 99, (int) floor( 100 * $job['part'] / max( 1, count( $job['hits'] ) ) ) );
				$out['count']   = self::figure( __( 'Sentences changed so far', 'translate-rocket' ), $job['done']['changed'] );
				break;
			case 'undoing':
				$out['percent'] = min( 99, (int) floor( 100 * $job['part'] / max( 1, $job['parts'] ) ) );
				$out['count']   = self::figure( __( 'Sentences put back so far', 'translate-rocket' ), $job['done']['changed'] );
				break;
			case 'done':
				$out['html'] = self::outcome( $job );
				$out['ops']  = self::latest();
				break;
		}
		wp_send_json_success( $out );
	}

	private static function figure( string $label, int $n ): string {
		return $label . ': ' . number_format_i18n( $n );
	}

	/* ------------------------------------------------------------------------------ what is drawn */

	/**
	 * «old» → «new», with the language when it was one only.
	 */
	private static function said( array $rule ): string {
		$html = '<span class="trr-fr-said"><del dir="auto">' . esc_html( $rule['find'] ) . '</del> <span class="trr-fr-to" aria-hidden="true"></span> ';
		$html .= '' !== $rule['replace'] ? '<ins dir="auto">' . esc_html( $rule['replace'] ) . '</ins>' : '<em>' . esc_html__( 'taken out', 'translate-rocket' ) . '</em>';
		$html .= '</span> <span class="trr-fr-where">' . esc_html( '' !== $rule['lang'] ? Languages::label( $rule['lang'] ) : __( 'All the languages', 'translate-rocket' ) );
		if ( '' !== $rule['page'] ) {
			$p     = Strings::page_info( $rule['page'] );
			$html .= ' · ' . esc_html( $p && $p->url ? Strings::heading_name( (string) $p->url, (string) $p->title ) : __( 'One page', 'translate-rocket' ) );
		}
		return $html . '</span>';
	}

	/**
	 * What was found: the numbers, what is left alone and why, the first rows, the button.
	 */
	private static function found( array $job ): string {
		$n = $job['n'];
		$h = '<div class="trrocket-card trr-fr-found"><h2 tabindex="-1">' . esc_html( self::figure( __( 'Sentences that change', 'translate-rocket' ), $n['rows'] ) ) . '</h2><p>' . self::said( $job['rule'] ) . '</p>';
		$list = '';
		if ( $n['manual'] ) {
			$list .= '<li>' . esc_html( self::figure( __( 'Corrected by hand, left as they are', 'translate-rocket' ), $n['manual'] ) ) . ' <button type="button" class="button" id="trr-fr-with-manual">' . esc_html__( 'Include them', 'translate-rocket' ) . '</button></li>';
		}
		$why = array(
			'split'  => __( 'The words are cut by a link or a bold word: to change by hand', 'translate-rocket' ),
			'code'   => __( 'A code or an address in the sentence would be altered: left as they are', 'translate-rocket' ),
			'empty'  => __( 'Nothing would be left of the sentence: left as they are', 'translate-rocket' ),
			'inside' => __( 'The words are only inside an address or a code: left as they are', 'translate-rocket' ),
		);
		foreach ( $why as $k => $label ) {
			if ( $n[ $k ] ) {
				$list .= '<li><details><summary>' . esc_html( self::figure( $label, $n[ $k ] ) ) . '</summary>' . self::examples( $job, $k ) . '</details></li>';
			}
		}
		$h .= '' !== $list ? '<ul class="trr-fr-notes">' . $list . '</ul>' : '';
		if ( ! $n['rows'] ) {
			$h .= '<p><strong>' . esc_html__( 'Nothing to change.', 'translate-rocket' ) . '</strong> ';
			if ( $job['rule']['whole'] ) {
				$h .= esc_html__( 'Try again without «Whole words only» in «More options»: the word may be written with a different ending.', 'translate-rocket' );
			}
			return $h . '</p></div>';
		}
		$h .= '<p class="trr-fr-all"><button type="button" class="button" id="trr-fr-none">' . esc_html__( 'Untick all', 'translate-rocket' ) . '</button> <button type="button" class="button" id="trr-fr-every">' . esc_html__( 'Tick all', 'translate-rocket' ) . '</button> <span class="description">' . esc_html__( 'Take the tick off the sentences you want to leave as they are.', 'translate-rocket' ) . '</span></p>';
		$h .= '<ul class="trr-fr-rows" id="trr-fr-rows">' . self::rows( $job, 0 ) . '</ul>';
		if ( $n['rows'] > FindReplace::PER ) {
			$h .= '<p class="trr-fr-morerows"><button type="button" class="button" id="trr-fr-morerows">' . esc_html__( 'Show more sentences', 'translate-rocket' ) . '</button> <span class="description">' . esc_html__( 'The ones not shown are ticked too.', 'translate-rocket' ) . '</span></p>';
		}
		return $h . '<p class="trr-fr-bar"><button type="button" class="button button-primary" id="trr-fr-apply"></button></p></div>';
	}

	/**
	 * Some rows of the preview.
	 */
	private static function rows( array $job, int $from ): string {
		$h = '';
		foreach ( FindReplace::preview( $job, $from ) as $r ) {
			$at = 'lang="' . esc_attr( Languages::locale( $r['lang'] ) ? str_replace( '_', '-', Languages::locale( $r['lang'] ) ) : $r['lang'] ) . '" dir="' . ( Languages::is_rtl( $r['lang'] ) ? 'rtl' : 'ltr' ) . '"';
			$h .= '<li><label class="trr-fr-row"><input type="checkbox" value="' . (int) $r['id'] . '" checked />'
				. '<span class="trr-fr-lang">' . wp_kses( Flags::svg( $r['lang'] ), Kses::html_rules() ) . ' ' . esc_html( Languages::label( $r['lang'] ) )
				. ( $r['status'] >= 2 ? ' <em class="trr-fr-hand">' . esc_html__( 'Corrected by hand', 'translate-rocket' ) . '</em>' : '' )
				. ( $r['changed'] ? ' <em class="trr-fr-hand">' . esc_html__( 'Changed since the search: it will be left as it is', 'translate-rocket' ) . '</em>' : '' ) . '</span>'
				. '<span class="trr-fr-text trr-fr-before" ' . $at . '><b class="screen-reader-text">' . esc_html__( 'Before:', 'translate-rocket' ) . ' </b>' . self::marked( $r['before'], 'del' ) . '</span>'
				. '<span class="trr-fr-text trr-fr-after" ' . $at . '><b class="screen-reader-text">' . esc_html__( 'After:', 'translate-rocket' ) . ' </b>' . self::marked( $r['after'], 'ins' ) . '</span>'
				. '</label></li>';
		}
		return $h;
	}

	/**
	 * A text with its matches between chr(1) and chr(2), as safe HTML; far from the matches it is shortened.
	 */
	private static function marked( string $text, string $tag ): string {
		$bits = preg_split( '/(\x01[^\x02]*\x02)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$last = count( (array) $bits ) - 1;
		$out  = '';
		foreach ( (array) $bits as $i => $b ) {
			if ( 1 === $i % 2 ) {
				$b    = substr( $b, 1, -1 );
				$out .= '' !== $b ? "<{$tag}>" . InlineText::admin_html( $b ) . "</{$tag}>" : '';
				continue;
			}
			$len = mb_strlen( $b );
			if ( $len > 200 ) {
				$head = 0 === $i && $last > 0 ? '' : mb_substr( $b, 0, 80 );
				$tail = $i === $last && $last > 0 ? '' : mb_substr( $b, -80 );
				$b    = $head . ' … ' . $tail;
			}
			$out .= InlineText::admin_html( $b );
		}
		return $out;
	}

	/**
	 * The first sentences left alone for one reason, each with the page where it can be changed by hand.
	 */
	private static function examples( array $job, string $why ): string {
		global $wpdb;
		$ids = array();
		foreach ( $job['examples'] as $e ) {
			if ( $e[0] === $why ) {
				$ids[] = (int) $e[1];
			}
		}
		$rows = FindReplace::rows( $ids );
		if ( ! $rows ) {
			return '';
		}
		$sid = array_values( array_unique( array_map( static fn( $r ) => (int) $r->string_id, $rows ) ) );
		$ph  = implode( ',', array_fill( 0, count( $sid ), '%d' ) );
		$on  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT string_id, MIN(url_hash) AS h FROM ' . Database::occurrences_table() . " WHERE string_id IN ({$ph}) GROUP BY string_id", $sid ) ) as $o ) { // phpcs:ignore WordPress.DB
			$on[ (int) $o->string_id ] = (string) $o->h;
		}
		$h = '<ul>';
		foreach ( $rows as $r ) {
			$t  = (string) $r->translation;
			$h .= '<li><span dir="auto">' . InlineText::admin_html( mb_strlen( $t ) > 220 ? mb_substr( $t, 0, 220 ) . '…' : $t ) . '</span> <span class="trr-fr-where">' . esc_html( Languages::label( (string) $r->language ) ) . '</span>';
			if ( isset( $on[ (int) $r->string_id ] ) ) {
				$h .= ' <a href="' . esc_url( add_query_arg( array( 'page' => 'translate-rocket-strings', 'lang' => rawurlencode( (string) $r->language ), 'loc' => $on[ (int) $r->string_id ] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Open its page', 'translate-rocket' ) . '</a>';
			}
			$h .= '</li>';
		}
		$h .= '</ul>';
		if ( $job['n'][ $why ] > count( $rows ) ) {
			$h .= '<p class="description">' . esc_html__( 'These are the first ones.', 'translate-rocket' ) . '</p>';
		}
		return $h;
	}

	/**
	 * What was done.
	 */
	private static function outcome( array $job ): string {
		$d = $job['done'];
		$h = '<div class="notice notice-success inline trr-fr-done"><h2 tabindex="-1">' . esc_html( self::figure( $job['undone'] ? __( 'Undone. Sentences back as they were', 'translate-rocket' ) : __( 'Done. Sentences changed', 'translate-rocket' ), $d['changed'] ) ) . '</h2><p>' . self::said( $job['rule'] ) . '</p>';
		if ( $job['stopped'] ) {
			$h .= '<p>' . esc_html__( 'You stopped it: the other sentences were not changed.', 'translate-rocket' ) . '</p>';
		}
		if ( $d['skipped'] ) {
			$h .= '<p>' . esc_html( self::figure( __( 'Someone had changed these sentences in the meantime, so they were left as they are', 'translate-rocket' ), $d['skipped'] ) ) . '</p>';
		}
		$ops = FindReplace::operations();
		if ( ! $job['undone'] && isset( $ops[ $job['id'] ] ) ) {
			$h .= '<p><button type="button" class="button trr-fr-undo" data-id="' . esc_attr( $job['id'] ) . '">' . esc_html__( 'Undo', 'translate-rocket' ) . '</button></p>';
		}
		return $h . '</div>';
	}

	/**
	 * The latest replacements, each with its Undo.
	 */
	private static function latest(): string {
		$ops = FindReplace::operations();
		$h   = '';
		foreach ( $ops as $id => $o ) {
			if ( $o['changed'] < 1 ) {
				continue;
			}
			$u  = get_userdata( (int) $o['user'] );
			$h .= '<li><div>' . self::said( $o['rule'] ) . '<br /><span class="description">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $o['when'] ) . ( $u ? ' · ' . $u->display_name : '' ) . ' · ' . self::figure( __( 'Sentences changed', 'translate-rocket' ), (int) $o['changed'] ) ) . '</span></div>'
				. '<button type="button" class="button trr-fr-undo" data-id="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Undo', 'translate-rocket' ) . '</button></li>';
		}
		return '' === $h ? '' : '<div class="trrocket-card trr-fr-latest"><h2>' . esc_html__( 'Latest replacements', 'translate-rocket' ) . '</h2><ul>' . $h . '</ul></div>';
	}

	/**
	 * Pages whose title or address has these words.
	 *
	 * @return array<int,array{hash:string,name:string,url:string}>
	 */
	private static function pages( string $q ): array {
		global $wpdb;
		$q = trim( $q );
		if ( '' === $q ) {
			return array();
		}
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$out  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, MAX(url) AS url, MAX(title) AS title FROM ' . Database::occurrences_table() . ' WHERE url <> %s AND ( title LIKE %s OR url LIKE %s ) GROUP BY url_hash ORDER BY MAX(title) LIMIT 12', Strings::INTERFACE_URL, $like, $like ) ) as $r ) { // phpcs:ignore WordPress.DB -- trr-ciclo-ok: one query, before the loop
			$out[] = array( 'hash' => (string) $r->url_hash, 'name' => Strings::heading_name( (string) $r->url, (string) $r->title ), 'url' => (string) $r->url );
		}
		return $out;
	}
}
