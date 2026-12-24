<?php
/**
 * Gutenberg block (and block-based widget) for the language switcher.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers a dynamic block "translaterocket/switcher" rendered by the existing
 * Switcher. Because it's a block, it shows up both in the post editor and in the
 * (block-based) Widgets screen — no shortcode needed.
 */
class SwitcherBlock {

	/**
	 * Hook into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Register the editor script and the block.
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'trrocket-switcher-block',
			TRROCKET_URL . 'assets/js/switcher-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			Plugin::asset_ver( 'assets/js/switcher-block.js' ),
			true
		);
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
		wp_set_script_translations( 'trrocket-switcher-block', 'translate-rocket', TRROCKET_PATH . 'languages' ); // 1.8.8: the editor's texts in the plugin's language (JSON made by genera-json-js.py)

		register_block_type(
			'translaterocket/switcher',
			array(
				'api_version'     => 3,
				'editor_script'   => 'trrocket-switcher-block',
				'render_callback' => array( $this, 'render' ),
				'attributes'      => array(
					'type'    => array(
						'type'    => 'string',
						'default' => 'inline',
					),
					'show'    => array(
						'type'    => 'string',
						'default' => 'both',
					),
					'current' => array(
						'type'    => 'string',
						'default' => 'show',
					),
					// 23/12/2026: a ready design just for this block ('' = the profile's own) and the profile it takes.
					'design'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'phone'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'profile' => array(
						'type'    => 'string',
						'default' => 'default',
					),
				),
			)
		);
	}

	/**
	 * The designs and the profiles, for the block's panel.
	 */
	public function editor_data(): void {
		$all  = \TranslateRocket\Settings::get();
		$uses = array( 'default' => '' !== SwitcherDesigns::clean( $all['switcher']['design'] ?? '' ) );
		foreach ( (array) ( $all['switchers'] ?? array() ) as $id => $p ) {
			$uses[ (string) $id ] = is_array( $p ) && '' !== SwitcherDesigns::clean( $p['design'] ?? '' );
		}
		$designs = array();
		foreach ( \TranslateRocket\Admin\SwitcherScreen::names() as $k => $n ) {
			$designs[] = array( $k, $n[0] );
		}
		wp_localize_script(
			'trrocket-switcher-block',
			'TRRocketSwBlock',
			array(
				'designs'  => $designs,
				'profiles' => array_map( 'strval', array_keys( $uses ) ),
				'uses'     => $uses,
			)
		);
	}

	/**
	 * Server-side render: delegate to the shortcode switcher.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public function render( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		return ( new Switcher() )->render(
			array(
				'type'    => isset( $attributes['type'] ) ? (string) $attributes['type'] : 'inline',
				'show'    => isset( $attributes['show'] ) ? (string) $attributes['show'] : 'both',
				'current' => isset( $attributes['current'] ) ? (string) $attributes['current'] : 'show',
				'design'  => isset( $attributes['design'] ) ? (string) $attributes['design'] : '',
				'phone'   => isset( $attributes['phone'] ) ? (string) $attributes['phone'] : '',
				'id'      => isset( $attributes['profile'] ) && '' !== $attributes['profile'] ? (string) $attributes['profile'] : 'default',
			)
		);
	}
}
