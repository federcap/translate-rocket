<?php
/**
 * The «QR code» screen (24/12/2026): pick a page, pick the language, pick a style, download. And the same, smaller, in
 * the box of the page editor.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Qr\Encoder;
use TranslateRocket\Qr\Link;
use TranslateRocket\Qr\Picture;
use TranslateRocket\Qr\Style;

defined( 'ABSPATH' ) || exit;

/**
 * QR code screen. Nothing is saved: a code is made when it is asked for.
 */
class QrPage {

	const SLUG = 'translate-rocket-qr';
	const AJAX = 'trrocket_qr';

	/** Printed width, in centimetres. */
	const CM_MIN = 1;
	const CM_MAX = 30;

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'ajax' ) );
	}

	/**
	 * Menu entry.
	 */
	public function menu(): void {
		add_submenu_page( 'translate-rocket', __( 'QR code', 'translate-rocket' ), __( 'QR code', 'translate-rocket' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
	}

	/** Address of the screen, on a page. */
	public static function url( int $post_id = 0 ): string {
		return add_query_arg( array_filter( array( 'page' => self::SLUG, 'post_id' => $post_id ) ), admin_url( 'admin.php' ) );
	}

	/**
	 * Files, for the screen and for the page editor.
	 *
	 * @param mixed $hook Screen.
	 */
	public function assets( $hook ): void {
		$mine = false !== strpos( (string) $hook, self::SLUG );
		if ( ! $mine && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( $mine ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'trrocket-qr-admin', TRROCKET_URL . 'assets/css/qr-admin.css', array( 'dashicons' ), Plugin::asset_ver( 'assets/css/qr-admin.css' ) );
		wp_enqueue_script( 'trrocket-qr-admin', TRROCKET_URL . 'assets/js/qr-admin.js', array(), Plugin::asset_ver( 'assets/js/qr-admin.js' ), true );
		wp_localize_script(
			'trrocket-qr-admin',
			'TRRocketQr',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::AJAX,
				'nonce'  => wp_create_nonce( self::AJAX ),
				'dpi'    => Picture::DPI,
				't'      => array(
					'checked' => __( 'Checked: the code has been read back and it is right.', 'translate-rocket' ),
					'wrong'   => __( 'This picture could not be read back, so it is not offered. Change the colours or the style.', 'translate-rocket' ),
					'error'   => __( 'Something went wrong. Reload the page and try again.', 'translate-rocket' ),
					'none'    => __( 'No page found.', 'translate-rocket' ),
					'copied'  => __( 'Copied', 'translate-rocket' ),
					'choose'  => __( 'Choose a picture', 'translate-rocket' ),
					'use'     => __( 'Use this picture', 'translate-rocket' ),
					'wait'    => __( 'Preparing…', 'translate-rocket' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ answers */

	/**
	 * Search of a page, preview and files. Whoever may edit a page may have its code; the search is for the screen.
	 */
	public function ajax(): void {
		check_ajax_referer( self::AJAX );
		$in = array();
		foreach ( array( 'do', 'q', 'lang', 'words', 'cm', 'gallery', 'style', 'module', 'eye', 'color', 'accent', 'background', 'margin', 'level', 'logo', 'caption', 'title', 'text' ) as $k ) {
			$in[ $k ] = isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		if ( 'search' === $in['do'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'error' => __( 'Sorry, you are not allowed to do that.', 'translate-rocket' ) ), 403 );
			}
			wp_send_json_success( self::search( $in['q'] ) );
		}
		$id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'error' => __( 'Sorry, you are not allowed to do that.', 'translate-rocket' ) ), 403 );
		}
		$router = Plugin::instance()->router();
		$lang   = Link::clean( $in['lang'] );
		$words  = in_array( $in['words'], $router->active_languages(), true ) ? $in['words'] : ( Link::AUTO === $lang ? $router->default_language() : $lang );
		$cm     = max( self::CM_MIN, min( self::CM_MAX, is_numeric( $in['cm'] ) ? (float) $in['cm'] : 5.0 ) );
		$link   = Link::url( $id, $lang );
		$style  = Style::clean( $in, $id, $words );
		$pic    = Picture::make( $link, $style );
		if ( ! $pic ) {
			wp_send_json_error( array( 'error' => __( 'The code could not be made.', 'translate-rocket' ) ), 500 );
		}
		$mm   = array( round( $cm * 10, 2 ) . 'mm', round( $cm * 10 * $pic->height() / $pic->width(), 2 ) . 'mm' );
		$name = self::file_name( $id, $lang, $style['style'] );
		if ( 'svg' === $in['do'] || 'png' === $in['do'] ) {
			$body = ! $pic->is_readable() ? null : ( 'svg' === $in['do'] ? '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $pic->svg( $mm[0], $mm[1], $link ) : $pic->png( $cm ) );
			if ( null === $body ) {
				wp_send_json_error( array( 'error' => __( 'This picture could not be read back, so it is not offered. Change the colours or the style.', 'translate-rocket' ) ), 422 );
			}
			nocache_headers();
			header( 'Content-Type: ' . ( 'svg' === $in['do'] ? 'image/svg+xml' : 'image/png' ) );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.' . $in['do'] . '"' );
			header( 'Content-Length: ' . strlen( $body ) );
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the file itself: every text in it is escaped by Picture::svg().
			exit;
		}
		$out = array(
			'svg'      => $pic->svg(),
			'w'        => $pic->width(),
			'h'        => $pic->height(),
			'px'       => $pic->pixels( $cm ),
			'server'   => $pic->gd_can( $cm ),
			'plan'     => $pic->plan(),
			'ink'      => array( $style['color'], $style['accent'], $style['background'] ),
			'shapes'   => array( $style['module'], $style['eye'] ),
			'words'    => array( $style['caption'], $style['title'], $style['text'] ),
			'readable' => $pic->is_readable(),
			'doubts'   => array_merge( self::doubts( $id, $lang, $style, $in ), $pic->doubts( $cm ) ),
			/* translators: 1: width, 2: height in centimetres, 3: a distance in centimetres. */
			'facts'    => sprintf( __( '%1$s × %2$s cm on paper, read from up to about %3$s cm away.', 'translate-rocket' ), self::cm( $cm ), self::cm( $cm * $pic->height() / $pic->width() ), number_format_i18n( $pic->distance( $cm ) ) ),
			'opens'    => self::opens( $id, $lang ),
			'link'     => $link,
			'name'     => $name,
			'short'    => self::shortcode( $id, $in, $lang ),
		);
		if ( '1' === $in['gallery'] ) {
			$out['gallery'] = array();
			foreach ( array_keys( Style::ALL ) as $k ) { // the eight styles on this very page
				$one = Picture::make( $link, Style::clean( array( 'style' => $k, 'logo' => 'logo' === $k ? $in['logo'] : '' ), $id, $words ) );
				$out['gallery'][ $k ] = $one ? $one->svg() : '';
			}
		}
		wp_send_json_success( $out );
	}

	/**
	 * Pages with these words in the title, the newest first; the last changed ones when nothing was written.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function search( string $q ): array {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$found = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				's'                => $q,
				'numberposts'      => 20,
				'orderby'          => '' === $q ? 'modified' : 'relevance',
				'suppress_filters' => false,
			)
		);
		if ( ctype_digit( $q ) && Link::is_open( (int) $q ) ) {
			array_unshift( $found, get_post( (int) $q ) );
		}
		$out = array();
		foreach ( $found as $p ) {
			$type              = get_post_type_object( $p->post_type );
			$out[ $p->ID ] = array(
				'id'    => $p->ID,
				'title' => self::title( $p ),
				'type'  => $type ? $type->labels->singular_name : $p->post_type,
			);
		}
		return array_values( $out );
	}

	/** Title of a page, never empty. */
	private static function title( \WP_Post $p ): string {
		$t = Style::plain( $p->post_title );
		/* translators: %d: number of a page. */
		return '' !== $t ? $t : sprintf( __( 'Page %d (no title)', 'translate-rocket' ), $p->ID );
	}

	/** Centimetres, with a decimal only when there is one. */
	private static function cm( float $v ): string {
		$v = round( $v, 1 );
		return number_format_i18n( $v, floor( $v ) === $v ? 0 : 1 );
	}

	private static function file_name( int $id, string $lang, string $style ): string {
		$slug = (string) get_post_field( 'post_name', $id );
		$slug = preg_match( '/^[a-z0-9-]{1,60}$/D', $slug ) ? $slug : 'page-' . $id;
		return 'qr-' . $slug . '-' . $lang . '-' . $style;
	}

	/**
	 * The languages this code opens, said in a sentence.
	 */
	private static function opens( int $id, string $lang ): string {
		$langs = Link::languages( $id );
		$first = Languages::label( $langs[0] );
		if ( Link::AUTO !== $lang ) {
			/* translators: %s: name of a language. */
			return sprintf( __( 'It opens the page in: %s.', 'translate-rocket' ), Languages::label( in_array( $lang, $langs, true ) ? $lang : $langs[0] ) );
		}
		if ( count( $langs ) < 2 ) {
			/* translators: %s: name of a language. */
			return sprintf( __( 'Today it opens the page in %s only: no translation of this page is online yet. The code needs no change when they are.', 'translate-rocket' ), $first );
		}
		/* translators: 1: names of languages, 2: the language of the site. */
		return sprintf( __( 'It opens the page in: %1$s. A phone in any other language gets %2$s.', 'translate-rocket' ), implode( ', ', array_map( array( Languages::class, 'label' ), $langs ) ), $first );
	}

	/**
	 * What the owner should know before printing.
	 *
	 * @param array<string,mixed>  $style Style, clean.
	 * @param array<string,string> $in    What was asked.
	 * @return array<int,string[]>
	 */
	private static function doubts( int $id, string $lang, array $style, array $in ): array {
		$out  = array();
		$host = strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) );
		if ( 'localhost' === $host || preg_match( '/\.(local|test|localhost|invalid|example)$/', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			/* translators: %s: address of the site. */
			$out[] = array( 'warn', sprintf( __( 'This is a test address (%s): do not print this code, make it again on the real site.', 'translate-rocket' ), $host ) );
		}
		if ( ! Link::is_open( $id ) ) {
			$out[] = array( 'warn', __( 'This page is not online yet. The code is already the final one: it will work as soon as you publish the page.', 'translate-rocket' ) );
		} elseif ( Link::AUTO !== $lang && ! in_array( $lang, Link::languages( $id ), true ) ) {
			/* translators: %s: name of a language. */
			$out[] = array( 'warn', sprintf( __( 'This page is not online in %s yet: until it is, the code opens the original. No need to print it again later.', 'translate-rocket' ), Languages::label( $lang ) ) );
		}
		if ( ( 'logo' === $style['style'] || ( '' !== $in['logo'] && '0' !== $in['logo'] ) ) && ! $style['logo'] ) {
			$out[] = array( 'warn', __( 'There is no picture to put in the middle: choose one under Advanced, or set the site icon in Settings → General. PNG, JPG or WebP, up to 300 KB.', 'translate-rocket' ) );
		}
		return $out;
	}

	/**
	 * The shortcode that makes the same picture.
	 *
	 * @param array<string,string> $in Options asked for.
	 */
	private static function shortcode( int $id, array $in, string $lang ): string {
		$s = '[translaterocket_qr id="' . $id . '"' . ( Link::AUTO !== $lang ? ' lang="' . $lang . '"' : '' );
		foreach ( array( 'style', 'module', 'eye', 'color', 'accent', 'background', 'margin', 'level', 'logo', 'caption', 'title', 'text' ) as $k ) {
			$v = str_replace( array( '"', '[', ']' ), array( '”', '(', ')' ), $in[ $k ] );
			if ( '' !== $v && ! ( 'style' === $k && 'classic' === $v ) ) {
				$s .= ' ' . $k . '="' . $v . '"';
			}
		}
		return $s . ']';
	}

	/* ------------------------------------------------------------------- screen */

	/**
	 * The screen.
	 */
	public function render(): void {
		$id   = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page to start from.
		$post = $id && current_user_can( 'edit_post', $id ) ? get_post( $id ) : null;
		if ( ! $post ) {
			$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
			$last  = self::search( '' );
			$post  = $front ? $front : ( $last ? get_post( $last[0]['id'] ) : null );
		}
		$langs = Plugin::instance()->router()->active_languages();
		?>
		<div class="wrap trrocket-wrap trr-qr">
			<?php Admin::header( self::SLUG ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'QR code', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'A code to print on menus, signs, packaging or business cards. One code is enough for every language: whoever scans it gets the page in the language of their phone. The code is made on your site: no outside service, no expiry, no limit.', 'translate-rocket' ) ); ?></h1>
			<p class="trrocket-tagline"><?php esc_html_e( 'One code to print, and everybody reads the page in their own language.', 'translate-rocket' ); ?></p>
			<?php if ( ! $post ) : ?>
				<div class="trrocket-card trr-qr-card"><p><?php esc_html_e( 'Publish a page first: its code will be here.', 'translate-rocket' ); ?></p></div>
			<?php else : ?>
			<div class="trr-qr-app" data-post="<?php echo (int) $post->ID; ?>" data-gallery="1">
				<div class="trr-qr-main">
					<div class="trrocket-card trr-qr-card">
						<h2><label for="trr-qr-page"><?php esc_html_e( '1. The page', 'translate-rocket' ); ?></label></h2>
						<div class="trr-qr-pick">
							<input type="text" id="trr-qr-page" role="combobox" aria-expanded="false" aria-controls="trr-qr-found" aria-autocomplete="list" autocomplete="off" value="<?php echo esc_attr( self::title( $post ) ); ?>" />
							<ul id="trr-qr-found" role="listbox" aria-label="<?php esc_attr_e( 'Pages found', 'translate-rocket' ); ?>" hidden></ul>
						</div>
						<p class="description"><?php esc_html_e( 'Write a few letters of its title.', 'translate-rocket' ); ?></p>
					</div>
					<div class="trrocket-card trr-qr-card">
						<h2 id="trr-qr-l"><?php esc_html_e( '2. The language it opens', 'translate-rocket' ); ?> <?php Admin::info_static( __( '«The phone\'s language» is one code for everybody: it opens the best translation there is for each phone, and the original when there is none. A code for one language always opens that one: useful on a sheet already written in that language.', 'translate-rocket' ) ); ?></h2>
						<div class="trr-qr-choices" role="radiogroup" aria-labelledby="trr-qr-l">
							<label class="trr-qr-choice"><input type="radio" name="trrqr_lang" data-trrqr="lang" value="auto" checked /> <span><?php esc_html_e( 'The phone\'s language', 'translate-rocket' ); ?></span></label>
							<?php foreach ( count( $langs ) > 1 ? $langs : array() as $code ) : ?>
								<label class="trr-qr-choice"><input type="radio" name="trrqr_lang" data-trrqr="lang" value="<?php echo esc_attr( $code ); ?>" /> <span><?php echo wp_kses_post( Admin::lang_html( $code ) ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<p class="trr-consigliato"><?php printf( /* translators: %s: the value to choose. */ esc_html__( 'Recommended: %s', 'translate-rocket' ), '<strong>' . esc_html__( 'the phone\'s language, one code for everybody', 'translate-rocket' ) . '</strong>' ); ?></p>
					</div>
					<div class="trrocket-card trr-qr-card">
						<h2 id="trr-qr-s"><?php esc_html_e( '3. The style', 'translate-rocket' ); ?></h2>
						<div class="trr-qr-gallery" role="radiogroup" aria-labelledby="trr-qr-s">
							<?php foreach ( Style::names() as $k => $name ) : ?>
								<label class="trr-qr-style"><input type="radio" name="trrqr_style" data-trrqr="style" value="<?php echo esc_attr( $k ); ?>" <?php checked( $k, 'classic' ); ?> /><span class="trr-qr-thumb" data-style="<?php echo esc_attr( $k ); ?>" aria-hidden="true"></span><span class="trr-qr-name"><?php echo esc_html( $name ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</div>
					<?php $this->advanced( $langs ); ?>
				</div>
				<div class="trr-qr-side">
					<div class="trrocket-card trr-qr-card">
						<h2><?php esc_html_e( '4. Download', 'translate-rocket' ); ?></h2>
						<?php self::result( true ); ?>
					</div>
				</div>
			</div>
			<div class="trrocket-card trr-qr-card trr-qr-last">
				<h2><?php esc_html_e( 'Before you print many of them', 'translate-rocket' ); ?></h2>
				<div class="trr-qr-two">
					<div>
						<h3><?php esc_html_e( 'The code keeps working if you', 'translate-rocket' ); ?></h3>
						<ul class="trr-qr-yes">
							<li><?php esc_html_e( 'change the title, the text or the address (slug) of the page;', 'translate-rocket' ); ?></li>
							<li><?php esc_html_e( 'change a translation, or add a language: old codes open the new language too;', 'translate-rocket' ); ?></li>
							<li><?php esc_html_e( 'deactivate TranslateRocket: the page still opens, but only in the original language.', 'translate-rocket' ); ?></li>
						</ul>
					</div>
					<div>
						<h3><?php esc_html_e( 'The code stops working if you', 'translate-rocket' ); ?></h3>
						<ul class="trr-qr-no">
							<li><?php esc_html_e( 'change the domain without sending the old one to the new one;', 'translate-rocket' ); ?></li>
							<li><?php esc_html_e( 'delete the page, or make it again as a new page: change the one you have instead;', 'translate-rocket' ); ?></li>
							<li><?php esc_html_e( 'move the content to a new WordPress where the pages get new numbers.', 'translate-rocket' ); ?></li>
						</ul>
					</div>
				</div>
				<p><strong><?php esc_html_e( 'Always print one copy first and scan it with two different phones.', 'translate-rocket' ); ?></strong></p>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Everything that can be changed in a style.
	 *
	 * @param string[] $langs Languages of the site.
	 */
	private function advanced( array $langs ): void {
		$select = static function ( string $k, string $label, array $values, string $info = '' ): void {
			echo '<div class="trr-qr-field"><label for="trr-qr-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label>';
			if ( '' !== $info ) {
				echo ' ';
				Admin::info_static( $info );
			}
			echo '<select id="trr-qr-' . esc_attr( $k ) . '" data-trrqr="' . esc_attr( $k ) . '">';
			foreach ( $values as $v => $name ) {
				echo '<option value="' . esc_attr( (string) $v ) . '">' . esc_html( $name ) . '</option>';
			}
			echo '</select></div>';
		};
		$auto   = __( 'As in the style', 'translate-rocket' );
		$levels = array(
			''  => __( 'Automatic', 'translate-rocket' ),
			'L' => __( 'Low (about 7% can be damaged)', 'translate-rocket' ),
			'M' => __( 'Medium (about 15%)', 'translate-rocket' ),
			'Q' => __( 'High (about 25%)', 'translate-rocket' ),
			'H' => __( 'Highest (about 30%)', 'translate-rocket' ),
		);
		$words  = array( '' => __( 'The language of the code', 'translate-rocket' ) );
		foreach ( $langs as $code ) {
			$words[ $code ] = Languages::label( $code );
		}
		?>
		<details class="trrocket-card trr-qr-card trr-qr-adv">
			<summary><?php esc_html_e( 'Advanced: colours, shapes, words, logo', 'translate-rocket' ); ?></summary>
			<h3><?php esc_html_e( 'Colours', 'translate-rocket' ); ?></h3>
			<div class="trr-qr-grid is-colors">
				<?php
				foreach ( array(
					'color'      => __( 'The code', 'translate-rocket' ),
					'accent'     => __( 'Corners and frame', 'translate-rocket' ),
					'background' => __( 'Background', 'translate-rocket' ),
				) as $k => $label ) :
					?>
					<div class="trr-qr-field"><label for="trr-qr-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></label><input type="color" id="trr-qr-<?php echo esc_attr( $k ); ?>" data-trrqr="<?php echo esc_attr( $k ); ?>" value="<?php echo 'background' === $k ? '#ffffff' : '#000000'; ?>" /></div>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button trr-qr-btn" data-trrqr-reset hidden><?php esc_html_e( 'Back to the colours of the style', 'translate-rocket' ); ?></button></p>
			<h3><?php esc_html_e( 'Shapes', 'translate-rocket' ); ?></h3>
			<div class="trr-qr-grid">
				<?php
				$select( 'module', __( 'Squares', 'translate-rocket' ), array( '' => $auto, 'square' => __( 'Square', 'translate-rocket' ), 'rounded' => __( 'Rounded', 'translate-rocket' ), 'dots' => __( 'Dots', 'translate-rocket' ) ) );
				$select( 'eye', __( 'Corners', 'translate-rocket' ), array( '' => $auto, 'square' => __( 'Square', 'translate-rocket' ), 'rounded' => __( 'Rounded', 'translate-rocket' ), 'circle' => __( 'Round centre', 'translate-rocket' ) ) );
				$select( 'level', __( 'Error correction', 'translate-rocket' ), $levels, __( 'How much of the code can be dirty, scratched or covered and still be read. More correction means more and smaller squares. With a logo it is always the highest.', 'translate-rocket' ) );
				?>
				<div class="trr-qr-field"><label for="trr-qr-margin"><?php esc_html_e( 'Empty margin (squares)', 'translate-rocket' ); ?></label> <?php Admin::info_static( __( 'The empty space around the code tells the phone where it begins. The standard asks for 4 squares: less only on a plain background of the same colour.', 'translate-rocket' ) ); ?><input type="number" id="trr-qr-margin" data-trrqr="margin" min="0" max="20" step="1" placeholder="4" /></div>
			</div>
			<h3><?php esc_html_e( 'Words', 'translate-rocket' ); ?></h3>
			<div class="trr-qr-grid">
				<div class="trr-qr-field"><label for="trr-qr-caption"><?php esc_html_e( 'Words under the code', 'translate-rocket' ); ?></label> <?php Admin::info_static( __( '«Scan me» and the like. Written in the language of your site, they come out translated when your site already has their translation; otherwise write them here in the language you need. A dash (-) means no words.', 'translate-rocket' ) ); ?><input type="text" id="trr-qr-caption" data-trrqr="caption" maxlength="<?php echo (int) Style::MAX_CAPTION; ?>" autocomplete="off" /></div>
				<?php $select( 'words', __( 'Language of the words', 'translate-rocket' ), $words ); ?>
				<div class="trr-qr-field" data-only="card"><label for="trr-qr-title"><?php esc_html_e( 'Title on the card', 'translate-rocket' ); ?></label><input type="text" id="trr-qr-title" data-trrqr="title" maxlength="<?php echo (int) Style::MAX_TITLE; ?>" autocomplete="off" /></div>
				<div class="trr-qr-field" data-only="card"><label for="trr-qr-text"><?php esc_html_e( 'Text on the card', 'translate-rocket' ); ?></label><input type="text" id="trr-qr-text" data-trrqr="text" maxlength="<?php echo (int) Style::MAX_TEXT; ?>" autocomplete="off" /></div>
			</div>
			<h3><?php esc_html_e( 'Logo in the middle', 'translate-rocket' ); ?></h3>
			<p class="description"><?php esc_html_e( 'The style «With your logo» uses the icon of your site. Any style can have a picture: it stays small enough for the code to be read.', 'translate-rocket' ); ?></p>
			<p class="trr-qr-row">
				<input type="hidden" data-trrqr="logo" id="trr-qr-logo" value="" />
				<button type="button" class="button trr-qr-btn" data-trrqr-logo><?php esc_html_e( 'Choose from the media library', 'translate-rocket' ); ?></button>
				<button type="button" class="button trr-qr-btn" data-trrqr-nologo hidden><?php esc_html_e( 'Remove', 'translate-rocket' ); ?></button>
			</p>
		</details>
		<?php
	}

	/**
	 * Preview, checks and files: the same on the screen and in the page editor.
	 *
	 * @param bool $full With the shortcode.
	 */
	private static function result( bool $full ): void {
		?>
		<div class="trr-qr-view" aria-live="off"><span class="trr-qr-load"><?php esc_html_e( 'Loading…', 'translate-rocket' ); ?></span></div>
		<div class="trr-qr-said" role="status"></div>
		<div class="trr-qr-size"><label><span><?php esc_html_e( 'Printed width (cm)', 'translate-rocket' ); ?></span> <input type="number" data-trrqr="cm" min="<?php echo (int) self::CM_MIN; ?>" max="<?php echo (int) self::CM_MAX; ?>" step="0.5" value="5" /></label></div>
		<p class="trr-qr-row">
			<button type="button" class="button button-primary trr-qr-btn" data-trrqr-get="png" disabled><?php esc_html_e( 'Download PNG', 'translate-rocket' ); ?></button>
			<button type="button" class="button trr-qr-btn" data-trrqr-get="svg" disabled><?php esc_html_e( 'Download SVG', 'translate-rocket' ); ?></button>
		</p>
		<p class="description"><?php esc_html_e( 'PNG for Word, e-mail and most printers. SVG for a graphic designer or a print shop: sharp at any size.', 'translate-rocket' ); ?></p>
		<?php if ( $full ) : ?>
			<details class="trr-qr-more">
				<summary><?php esc_html_e( 'Show it on a page of the site', 'translate-rocket' ); ?></summary>
				<p><?php esc_html_e( 'In the block editor add «TranslateRocket QR code», or paste this shortcode:', 'translate-rocket' ); ?></p>
				<p class="trr-qr-row"><code class="trr-qr-short" dir="ltr"></code> <button type="button" class="button trr-qr-btn" data-trrqr-copy=".trr-qr-short"><?php esc_html_e( 'Copy the shortcode', 'translate-rocket' ); ?></button></p>
				<p><?php esc_html_e( 'The address inside the code:', 'translate-rocket' ); ?></p>
				<p class="trr-qr-row"><code class="trr-qr-link" dir="ltr"></code> <button type="button" class="button trr-qr-btn" data-trrqr-copy=".trr-qr-link"><?php esc_html_e( 'Copy the address', 'translate-rocket' ); ?></button></p>
			</details>
		<?php endif; ?>
		<?php
	}

	/**
	 * In the box of the page editor. Closed, it asks nothing of the server.
	 *
	 * @param \WP_Post $post The page being edited.
	 */
	public static function box( $post ): void {
		$langs = Plugin::instance()->router()->active_languages();
		?>
		<details class="trr-qr-box">
			<summary><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> <?php esc_html_e( 'QR code of this page', 'translate-rocket' ); ?></summary>
			<div class="trr-qr-app trr-qr-small" data-post="<?php echo (int) $post->ID; ?>" data-later="1">
				<div class="trr-qr-grid">
					<div class="trr-qr-field"><label for="trr-qr-box-lang"><?php esc_html_e( 'The language it opens', 'translate-rocket' ); ?></label>
						<select id="trr-qr-box-lang" data-trrqr="lang"><option value="auto"><?php esc_html_e( 'The phone\'s language', 'translate-rocket' ); ?></option><?php foreach ( count( $langs ) > 1 ? $langs : array() as $code ) : ?><option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( Languages::label( $code ) ); ?></option><?php endforeach; ?></select></div>
					<div class="trr-qr-field"><label for="trr-qr-box-style"><?php esc_html_e( 'Style', 'translate-rocket' ); ?></label>
						<select id="trr-qr-box-style" data-trrqr="style"><?php foreach ( Style::names() as $k => $name ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $name ); ?></option><?php endforeach; ?></select></div>
				</div>
				<?php self::result( false ); ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<p><a href="<?php echo esc_url( self::url( (int) $post->ID ) ); ?>"><?php esc_html_e( 'Colours, words, logo and everything else', 'translate-rocket' ); ?></a></p>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}
}
