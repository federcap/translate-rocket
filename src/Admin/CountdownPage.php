<?php
/**
 * The «Countdown» screen (24/12/2026): choose a style, a date and a sentence, see it, copy the shortcode.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Frontend\Countdown;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * It stores nothing: everything is in the shortcode. The preview and the shortcode are both written by the server, with
 * the code the pages use.
 */
class CountdownPage {

	const SLUG  = 'translate-rocket-countdown';
	const NONCE = 'trrocket_countdown_preview';

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_' . self::NONCE, array( $this, 'preview' ) );
	}

	/**
	 * Menu entry.
	 */
	public function menu(): void {
		add_submenu_page( 'translate-rocket', __( 'Countdown', 'translate-rocket' ), __( 'Countdown', 'translate-rocket' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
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
		Countdown::enqueue();
		wp_enqueue_media();
		wp_enqueue_style( 'trrocket-countdown-admin', TRROCKET_URL . 'assets/css/countdown-admin.css', array( 'trrocket-admin', Countdown::HANDLE ), Plugin::asset_ver( 'assets/css/countdown-admin.css' ) );
		wp_enqueue_script( 'trrocket-countdown-admin', TRROCKET_URL . 'assets/js/countdown-admin.js', array( Countdown::HANDLE ), Plugin::asset_ver( 'assets/js/countdown-admin.js' ), true );
		wp_localize_script(
			'trrocket-countdown-admin',
			'TRRocketCountdown',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => self::NONCE,
				'nonce'  => wp_create_nonce( self::NONCE ),
				'copied' => __( 'Copied', 'translate-rocket' ),
				'error'  => __( 'The site did not answer. Try again; if it goes on, reload the page.', 'translate-rocket' ),
				'choose' => __( 'Choose a picture', 'translate-rocket' ),
				'use'    => __( 'Use this picture', 'translate-rocket' ),
			)
		);
	}

	/**
	 * The names of the styles.
	 *
	 * @return array<string,string>
	 */
	public static function styles(): array {
		return array(
			'boxes'   => __( 'Boxes', 'translate-rocket' ),
			'minimal' => __( 'Large numbers', 'translate-rocket' ),
			'inline'  => __( 'Inside a sentence', 'translate-rocket' ),
			'flip'    => __( 'Flip cards', 'translate-rocket' ),
			'rings'   => __( 'Rings', 'translate-rocket' ),
			'bar'     => __( 'Strip at the top', 'translate-rocket' ),
			'card'    => __( 'Card with picture', 'translate-rocket' ),
			'badge'   => __( 'Small label', 'translate-rocket' ),
		);
	}

	/**
	 * The shortcode that gives these attributes: what is as usual is left out.
	 *
	 * @param array<string,mixed> $a Attributes.
	 */
	public static function code( array $a ): string {
		$a   = Countdown::clean( $a );
		$out = '[' . Countdown::TAG;
		foreach ( $a as $k => $v ) {
			if ( 'date' === $k || 'style' === $k || Countdown::DEFAULTS[ $k ] !== $v ) {
				$out .= ' ' . $k . '="' . str_replace( array( '"', '[', ']', '\\' ), array( '&quot;', '&#91;', '&#93;', '&#92;' ), $v ) . '"';
			}
		}
		return $out . ']';
	}

	/**
	 * The preview and the shortcode, for what is in the form now.
	 */
	public function preview(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$a       = isset( $_POST['cd'] ) && is_array( $_POST['cd'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['cd'] ), 'is_string' ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value sanitized here, then checked by Countdown::clean().
		$lang    = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$router  = Plugin::instance()->router();
		$at      = Countdown::moment( (string) ( $a['date'] ?? '' ) );
		$note    = '';
		$known   = array_merge( array( $router->default_language() ), $router->secondary_languages() );
		if ( ! $at ) {
			$note = __( 'Choose a day and a time.', 'translate-rocket' );
		} elseif ( $at <= time() ) {
			$note = __( 'This moment has already passed: visitors see only the message for when the time is up.', 'translate-rocket' );
		}
		wp_send_json_success(
			array(
				'html' => $at ? Countdown::render( $a, 0, in_array( $lang, $known, true ) ? $lang : '' ) : '',
				'code' => $at ? self::code( $a ) : '',
				'note' => $note,
			)
		);
	}

	/**
	 * The screen.
	 */
	public function render(): void {
		$router = Plugin::instance()->router();
		$langs  = array_merge( array( $router->default_language() ), $router->secondary_languages() );
		$start  = wp_date( 'Y-m-d', time() + WEEK_IN_SECONDS ) . 'T18:00';
		?>
		<div class="wrap trrocket-wrap trr-cd">
			<?php Admin::header( self::SLUG ); ?>
			<h1 class="trr-page-title"><?php esc_html_e( 'Countdown', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'A countdown to a sale, an event, an opening. The words «days, hours, minutes» and their plurals follow the language of the page by themselves; your sentences are translated with the rest of the page. The date is one, the same for every visitor: it never starts again for each person. With a page cache it stays right.', 'translate-rocket' ) ); ?></h1>
			<p class="trrocket-tagline"><?php esc_html_e( 'Choose a style, a date and a sentence. Copy the shortcode and paste it in any page: it speaks every language of your site.', 'translate-rocket' ); ?></p>
			<form id="trr-cd-form" class="trr-cd-two" action="#" onsubmit="return false">
				<div class="trrocket-card trr-cd-card">
					<fieldset class="trr-cd-field">
						<legend><?php esc_html_e( 'Style', 'translate-rocket' ); ?></legend>
						<div class="trr-cd-styles">
							<?php foreach ( self::styles() as $id => $name ) : ?>
								<label class="trr-cd-style"><input type="radio" name="style" value="<?php echo esc_attr( $id ); ?>"<?php checked( 'boxes', $id ); ?> /><span><?php echo esc_html( $name ); ?></span></label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<p class="trr-cd-field">
						<label for="trr-cd-date"><?php esc_html_e( 'Date and time', 'translate-rocket' ); ?></label>
						<input type="datetime-local" id="trr-cd-date" name="date" value="<?php echo esc_attr( $start ); ?>" required />
						<span class="description">
							<?php
							/* translators: %s: time zone, e.g. Europe/Rome. */
							echo esc_html( sprintf( __( 'Time of the site: %s', 'translate-rocket' ), wp_timezone_string() ) );
							?>
						</span>
					</p>
					<p class="trr-cd-field">
						<label for="trr-cd-text"><?php esc_html_e( 'Text', 'translate-rocket' ); ?></label>
						<input type="text" id="trr-cd-text" name="text" autocomplete="off" placeholder="<?php esc_attr_e( 'The sale starts in', 'translate-rocket' ); ?>" />
						<span class="description" data-for="inline" hidden><?php esc_html_e( 'Write {count} where the time goes: «The new menu opens in {count}.»', 'translate-rocket' ); ?></span>
					</p>
					<p class="trr-cd-field">
						<label for="trr-cd-end"><?php esc_html_e( 'Message when the time is up', 'translate-rocket' ); ?></label>
						<input type="text" id="trr-cd-end" name="end" autocomplete="off" placeholder="<?php esc_attr_e( 'The sale is on!', 'translate-rocket' ); ?>" />
						<span class="description"><?php esc_html_e( 'Leave it empty and the countdown disappears.', 'translate-rocket' ); ?></span>
					</p>
					<div class="trr-adv">
						<h2><?php esc_html_e( 'More options', 'translate-rocket' ); ?></h2>
						<div class="trr-cd-grid">
							<?php
							$this->select( 'size', __( 'Size', 'translate-rocket' ), array( 's' => __( 'Small', 'translate-rocket' ), 'm' => __( 'Medium', 'translate-rocket' ), 'l' => __( 'Large', 'translate-rocket' ) ), 'm' );
							$this->select( 'theme', __( 'Background', 'translate-rocket' ), array( 'site' => __( 'The colours of the site', 'translate-rocket' ), 'light' => __( 'Light', 'translate-rocket' ), 'dark' => __( 'Dark', 'translate-rocket' ) ), 'site' );
							$this->select( 'align', __( 'Alignment', 'translate-rocket' ), array( '' => __( 'As the style', 'translate-rocket' ), 'start' => __( 'Start of the line', 'translate-rocket' ), 'center' => __( 'Centre', 'translate-rocket' ), 'end' => __( 'End of the line', 'translate-rocket' ) ), '' );
							$this->select( 'place', __( 'Where the strip goes', 'translate-rocket' ), array( 'top' => __( 'Top of the page', 'translate-rocket' ), 'here' => __( 'Where it is written', 'translate-rocket' ) ), 'top', 'bar' );
							?>
							<p class="trr-cd-field">
								<label for="trr-cd-color"><?php esc_html_e( 'Colour', 'translate-rocket' ); ?></label>
								<span class="trr-cd-pair"><input type="color" id="trr-cd-pick" value="#4f46e5" aria-label="<?php esc_attr_e( 'Pick a colour', 'translate-rocket' ); ?>" /><input type="text" id="trr-cd-color" name="color" autocomplete="off" placeholder="#4f46e5" pattern="#[0-9a-fA-F]{6}" /></span>
								<span class="description"><?php esc_html_e( 'Empty: the colour of the style.', 'translate-rocket' ); ?></span>
							</p>
							<p class="trr-cd-field">
								<label for="trr-cd-radius"><?php esc_html_e( 'Rounded corners (0 to 40)', 'translate-rocket' ); ?></label>
								<input type="number" id="trr-cd-radius" name="radius" min="0" max="40" />
							</p>
						</div>
						<label class="trr-cd-check"><input type="checkbox" name="seconds" checked /> <span><?php esc_html_e( 'Show the seconds', 'translate-rocket' ); ?></span></label>
						<label class="trr-cd-check" data-for="boxes minimal flip rings"><input type="checkbox" name="show_date" checked /> <span><?php esc_html_e( 'Show the date below', 'translate-rocket' ); ?></span></label>
						<div class="trr-cd-grid" data-for="boxes minimal flip rings bar card">
							<p class="trr-cd-field">
								<label for="trr-cd-button"><?php esc_html_e( 'Text of the button', 'translate-rocket' ); ?></label>
								<input type="text" id="trr-cd-button" name="button" autocomplete="off" />
							</p>
							<p class="trr-cd-field">
								<label for="trr-cd-url"><?php esc_html_e( 'Address of the button', 'translate-rocket' ); ?></label>
								<input type="url" id="trr-cd-url" name="url" placeholder="https://" />
							</p>
						</div>
						<div class="trr-cd-field" data-for="card" hidden>
							<label for="trr-cd-image"><?php esc_html_e( 'Picture: its address, or its number in the media library', 'translate-rocket' ); ?></label>
							<span class="trr-cd-pair"><input type="text" id="trr-cd-image" name="image" autocomplete="off" /><button type="button" class="button trr-cd-btn" id="trr-cd-media"><?php esc_html_e( 'Choose a picture', 'translate-rocket' ); ?></button></span>
						</div>
					</div>
				</div>
				<div class="trrocket-card trr-cd-card trr-cd-side">
					<h2><?php esc_html_e( 'Preview', 'translate-rocket' ); ?></h2>
					<?php if ( count( $langs ) > 1 ) : ?>
						<p class="trr-cd-field">
							<label for="trr-cd-lang"><?php esc_html_e( 'See it on a page in', 'translate-rocket' ); ?></label>
							<select id="trr-cd-lang">
								<?php foreach ( $langs as $lang ) : ?>
									<option value="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( Languages::label( $lang ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<span class="description"><?php esc_html_e( 'Your sentences are translated later, with the page.', 'translate-rocket' ); ?></span>
						</p>
					<?php endif; ?>
					<div class="trr-cd-preview" id="trr-cd-preview" aria-live="off"></div>
					<p class="trr-cd-note" id="trr-cd-note" role="status"></p>
					<h2><?php esc_html_e( 'Shortcode', 'translate-rocket' ); ?></h2>
					<textarea id="trr-cd-code" class="code" rows="4" readonly aria-label="<?php esc_attr_e( 'Shortcode', 'translate-rocket' ); ?>"></textarea>
					<p><button type="button" class="button button-primary trr-cd-btn" id="trr-cd-copy"><?php esc_html_e( 'Copy the shortcode', 'translate-rocket' ); ?></button> <span id="trr-cd-copied" role="status"></span></p>
					<p class="description"><?php esc_html_e( 'In the block editor you can also add the block «TranslateRocket countdown».', 'translate-rocket' ); ?></p>
				</div>
			</form>
			<div class="trrocket-card trr-cd-card">
				<h2><?php esc_html_e( 'Open a whole page at a set time', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'Until that moment nobody can read the page, in any language: it is still an unpublished page of WordPress, so it is not in the site search, in the feeds, in the sitemap or in the source of the countdown page. Your server opens it at the first visit after the hour.', 'translate-rocket' ) ); ?></h2>
				<p><?php esc_html_e( 'A page can show only its title and a countdown until the hour you choose, then open in all your languages together. Write the page, open «Publish when translated» in its editor, choose the date under «Options» and tick «Until then, show the title and a countdown».', 'translate-rocket' ); ?></p>
				<p><a class="button trr-cd-btn" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Write a new page', 'translate-rocket' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/**
	 * A drop-down of the options.
	 *
	 * @param string               $name  Attribute.
	 * @param string               $label Label.
	 * @param array<string,string> $list  Value => name.
	 * @param string               $now   Chosen.
	 * @param string               $for   Only for these styles.
	 */
	private function select( string $name, string $label, array $list, string $now, string $for = '' ): void {
		echo '<p class="trr-cd-field"' . ( '' !== $for ? ' data-for="' . esc_attr( $for ) . '" hidden' : '' ) . '><label for="trr-cd-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><select id="trr-cd-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $list as $v => $t ) {
			echo '<option value="' . esc_attr( (string) $v ) . '"' . selected( $now, (string) $v, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></p>';
	}
}
