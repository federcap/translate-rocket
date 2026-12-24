<?php
/**
 * QR code of the page (24/12/2026): the shortcode [translaterocket_qr], the block and the link inside the codes.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Languages;
use TranslateRocket\Plugin;
use TranslateRocket\Qr\Link;
use TranslateRocket\Qr\Picture;
use TranslateRocket\Qr\Style;
use TranslateRocket\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * One code that opens the page in the language of the phone, or one for each language. Drawn on this site, in the page
 * itself: no request, no script, nothing from outside.
 */
final class QrCode {

	/**
	 * What the shortcode and the block understand. Empty = as the style has it.
	 */
	const OPTIONS = array(
		'id'         => '',
		'lang'       => Link::AUTO,
		'style'      => 'classic',
		'size'       => '',
		'caption'    => '',
		'title'      => '',
		'text'       => '',
		'color'      => '',
		'accent'     => '',
		'background' => '',
		'module'     => '',
		'eye'        => '',
		'logo'       => '',
		'margin'     => '',
		'level'      => '',
	);

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		Link::boot();
		add_shortcode( 'translaterocket_qr', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * The block.
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'trrocket-qr-block',
			TRROCKET_URL . 'assets/js/qr-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-server-side-render' ),
			Plugin::asset_ver( 'assets/js/qr-block.js' ),
			true
		);
		wp_set_script_translations( 'trrocket-qr-block', 'translate-rocket', TRROCKET_PATH . 'languages' );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
		$attributes = array();
		foreach ( self::OPTIONS as $k => $v ) {
			$attributes[ $k ] = array(
				'type'    => 'string',
				'default' => $v,
			);
		}
		register_block_type(
			'translaterocket/qr',
			array(
				'api_version'     => 3,
				'editor_script'   => 'trrocket-qr-block',
				'render_callback' => array( $this, 'block' ),
				'supports'        => array(
					'align' => array( 'left', 'center', 'right' ),
					'html'  => false,
				),
				'attributes'      => $attributes,
			)
		);
	}

	/**
	 * Styles and languages, for the panel of the block.
	 */
	public function editor_data(): void {
		$router = Plugin::instance()->router();
		$styles = array();
		foreach ( Style::names() as $k => $n ) {
			$styles[] = array( $k, $n );
		}
		$langs = array();
		foreach ( $router->active_languages() as $code ) {
			$langs[] = array( $code, Languages::label( $code ) );
		}
		wp_localize_script(
			'trrocket-qr-block',
			'TRRocketQrBlock',
			array(
				'styles' => $styles,
				'langs'  => $langs,
			)
		);
	}

	/**
	 * @param mixed $a Shortcode attributes, see OPTIONS. lang="auto" (the phone's), "page" (the language of the page the code is on) or a code.
	 */
	public function shortcode( $a ): string {
		return $this->render( shortcode_atts( self::OPTIONS, is_array( $a ) ? $a : array(), 'translaterocket_qr' ) );
	}

	/**
	 * @param mixed $a Block attributes.
	 */
	public function block( $a ): string {
		$html = $this->render( array_merge( self::OPTIONS, array_intersect_key( is_array( $a ) ? $a : array(), self::OPTIONS ) ) );
		if ( '' === $html ) {
			return '';
		}
		return '<div ' . ( function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '' ) . '>' . $html . '</div>';
	}

	/** The page a code on this spot is about. */
	private static function here(): int {
		if ( ! in_the_loop() && is_singular() ) {
			return (int) get_queried_object_id();
		}
		return (int) get_the_ID();
	}

	/**
	 * @param array<string,mixed> $a Options.
	 */
	private function render( array $a ): string {
		$id = absint( $a['id'] );
		$id = $id ? $id : self::here();
		if ( ! $id || ( ! Link::is_open( $id ) && ! current_user_can( 'edit_post', $id ) ) ) {
			return ''; // nothing to open: a page put back to draft leaves no dead code behind
		}
		$router = Plugin::instance()->router();
		$words  = $router->current_language();
		$lang   = 'page' === strtolower( trim( (string) $a['lang'] ) ) ? $words : Link::clean( (string) $a['lang'] );
		$text   = Link::url( $id, $lang );
		$pic    = Picture::make( $text, Style::clean( $a, $id, $words ) );
		if ( $pic && ! $pic->is_readable() ) {
			// Never a code no phone can read: these colours are left out.
			$pic = Picture::make( $text, Style::clean( array_merge( $a, array( 'color' => '', 'accent' => '', 'background' => '' ) ), $id, $words ) );
		}
		if ( ! $pic ) {
			return '';
		}
		$wide  = is_numeric( $a['size'] ) ? max( 80, min( 1200, (int) $a['size'] ) ) : ( 'card' === $a['style'] ? 320 : 220 );
		$title = Style::plain( (string) get_post_field( 'post_title', $id, 'raw' ) );
		if ( ! $router->is_default( $words ) ) {
			$title = Strings::translate_texts( array( $title ), $words )[ $title ] ?? $title;
		}
		/* translators: %s: title of a page. */
		$svg  = $pic->svg( (string) $wide, (string) round( $wide * $pic->height() / $pic->width() ), sprintf( __( 'QR code: %s', 'translate-rocket' ), $title ) );
		$svg  = str_replace( '<svg ', '<svg style="display:block;width:100%;height:auto;text-transform:none;font-style:normal" ', $svg );
		$html = '<span class="trrocket-qr notranslate" translate="no" data-no-translation style="display:inline-block;width:' . $wide . 'px;max-width:100%">' . $svg . '</span>';
		// Words written by hand: said once more as text, out of sight, so that they are translated with the page.
		foreach ( array( 'caption', 'title', 'text' ) as $k ) {
			$own = Style::plain( (string) $a[ $k ] );
			if ( '' !== $own && ! in_array( strtolower( $own ), array( 'no', 'none', '-' ), true ) && ( 'caption' === $k || 'card' === $a['style'] ) ) {
				$html .= '<span class="trrocket-qr-words" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap">' . esc_html( $own ) . '</span>';
			}
		}
		return $html;
	}
}
