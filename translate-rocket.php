<?php
/**
 * Plugin Name:       TranslateRocket – Free Multilingual Translation, Unlimited Languages
 * Plugin URI:        https://translaterocket.com
 * Description:       Free multilingual translation for WordPress, no API key needed. Translate your whole site — pages, menus, WooCommerce, SEO titles and addresses — with a free AI, your browser's own translator, or your keys for DeepL, OpenAI, Gemini or Claude.
 * Version:           1.10.11
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            federico_dev
 * Author URI:        https://federicocaputo.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       translate-rocket
 * Domain Path:       /languages
 *
 * TranslateRocket - AI-powered translation for WordPress.
 * Copyright (C) 2026  federico_dev
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

namespace TranslateRocket;

defined( 'ABSPATH' ) || exit;

/*
 * ---------------------------------------------------------------------------
 * Constants
 * ---------------------------------------------------------------------------
 */
define( 'TRROCKET_VERSION', '1.10.11' );
define( 'TRROCKET_FILE', __FILE__ );
define( 'TRROCKET_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRROCKET_URL', plugin_dir_url( __FILE__ ) );
define( 'TRROCKET_BASENAME', plugin_basename( __FILE__ ) );

/*
 * ---------------------------------------------------------------------------
 * PSR-4 autoloader: maps the TranslateRocket\ namespace to the /src folder.
 * e.g. TranslateRocket\Admin\Admin  ->  src/Admin/Admin.php
 * ---------------------------------------------------------------------------
 */
spl_autoload_register(
	function ( $class ) {
		$prefix = 'TranslateRocket\\';
		$len    = strlen( $prefix );
		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}
		$relative = substr( $class, $len );
		$file     = TRROCKET_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// 8/12/2026 (Labs on translaterocket.com: «Class not found» once, in the very second its update was copying the files):
// a request that arrives while an update is half copied finds this file without src/. Then the plugin sits that request
// out instead of stopping the site with a fatal error.
if ( ! is_readable( TRROCKET_PATH . 'src/functions.php' ) || ! is_readable( TRROCKET_PATH . 'src/Plugin.php' ) ) {
	return;
}

// Public functions for theme and plugin developers: trrocket_current_language(), trrocket_default_language().
require_once TRROCKET_PATH . 'src/functions.php';

// The search box's suggestions while a visitor types: answered early, on their own address only.
if ( isset( $_GET['trrocket_quick_suggest'] ) && class_exists( '\TranslateRocket\Frontend\QuickSuggest' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- public read-only search
	\TranslateRocket\Frontend\QuickSuggest::listen();
}

/*
 * ---------------------------------------------------------------------------
 * Activation / deactivation hooks
 * ---------------------------------------------------------------------------
 */
register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

/*
 * ---------------------------------------------------------------------------
 * Boot the plugin once all other plugins are loaded.
 * ---------------------------------------------------------------------------
 */
add_action(
	'plugins_loaded',
	function () {
		Plugin::instance()->boot();
	}
);

/*
 * ---------------------------------------------------------------------------
 * Translations.
 * ---------------------------------------------------------------------------
 * WordPress only looks inside wp-content/languages/plugins for a plugin hosted
 * on WordPress.org, and that folder is filled by a language pack built from
 * translate.wordpress.org. Until translations there are approved by an editor
 * no pack exists, and the catalogues shipped in /languages are never read:
 * the plugin's own folder is not searched unless it is registered here.
 * Registering it means the bundled translations work now, and a language pack
 * still wins over them the day one is published (WP_LANG_DIR is checked first).
 * On 'init' because loading any earlier is flagged by core since 6.7.
 */
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'translate-rocket', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);
