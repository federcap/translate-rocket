<?php
/**
 * Notices on TranslateRocket's own screens.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's screens opened under a stack of notices: three of ours (pages changed,
 * review request, the welcome) and whatever other plugins print — a cache plugin alone
 * put three there. On a phone the work started after a screen and a half of them
 * (5/10/2026, visual check). Here, only on the plugin's own screens:
 *  - at most ONE of ours, the most important (the others wait for the next screen);
 *  - other plugins' notices are kept, all of them, folded under one line that says how
 *    many there are and whether one is an error. Nothing is hidden: one click opens them.
 * Other screens of the site are not touched.
 */
class NoticeTidy {

	/**
	 * Our notices, most important first (data-trrocket values).
	 */
	const ORDER = array( 'coexist-live', 'coexist', 'publish-wait', 'wpai', 'provider-down', 'preview', 'copy', 'copy-cleanup', 'changed', 'model-watch', 'welcome', 'review', 'donate' );

	/**
	 * Keeps the folded line out of sight while there is nothing to read in it: other plugins print empty boxes, or
	 * notices hidden until their own script shows them, and the line opened on nothing (ticket 60, 30/12/2026).
	 */
	const EMPTY_JS = '(function(){var b=document.currentScript.previousElementSibling;if(!b||!b.classList.contains("trr-altri-avvisi")){return;}'
		. 'var d=b.querySelector(".trr-altri-avvisi-dentro"),no=/^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT)$/,si=/^(IMG|SVG|PICTURE|VIDEO|CANVAS|IFRAME|INPUT|SELECT|TEXTAREA|BUTTON)$/i;'
		. 'function v(e){if(no.test(e.nodeName)||getComputedStyle(e).display==="none"){return false;}if(si.test(e.nodeName)){return true;}'
		. 'for(var c=e.firstChild;c;c=c.nextSibling){if(c.nodeType===3?c.nodeValue.trim()!=="":c.nodeType===1&&v(c)){return true;}}return false;}'
		. 'function g(){var s=false;for(var c=d.firstElementChild;c;c=c.nextElementSibling){if(v(c)){s=true;break;}}b.style.display=s?"":"none";}'
		. 'g();document.addEventListener("DOMContentLoaded",g);window.addEventListener("load",g);'
		. 'if(window.MutationObserver){new MutationObserver(g).observe(d,{childList:true,subtree:true,attributes:true,characterData:true});}})();';

	/**
	 * Whether output is being captured.
	 *
	 * @var bool
	 */
	private $on = false;

	/**
	 * Hook in.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'start' ), PHP_INT_MIN );
		add_action( 'all_admin_notices', array( $this, 'stop' ), PHP_INT_MAX );
	}

	/**
	 * Whether this is one of the plugin's screens (the setup wizard clears notices on its own).
	 */
	public static function ours(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		return false !== strpos( $id, 'translate-rocket' ) && false === strpos( $id, 'translate-rocket-wizard' );
	}

	/**
	 * Start capturing what the notice hooks print.
	 */
	public function start(): void {
		if ( ! self::ours() || ! class_exists( '\DOMDocument' ) ) {
			return;
		}
		$this->on = true;
		ob_start();
	}

	/**
	 * Print the notices, tidied.
	 */
	public function stop(): void {
		if ( ! $this->on ) {
			return;
		}
		$this->on = false;
		// Taken before printing anything: our own <noscript> below ended up in the captured text and was counted
		// as «1 notice from another plugin», an empty line on every screen (ticket 60).
		$html = (string) ob_get_clean();
		// Until the header script moves them under the title they stay out of the flow and unseen:
		// on a busy server the browser could paint them above the page first, and then everything
		// jumped up 200-300 px (6/10/2026). Without JavaScript nothing moves them, so they show.
		$sel = '#wpbody-content>div.notice:not(.inline):not(.below-h2),#wpbody-content>div.updated:not(.inline):not(.below-h2),#wpbody-content>div.error:not(.inline):not(.below-h2)';
		echo '<style>' . $sel . '{visibility:hidden;position:absolute}</style><noscript><style>' . $sel . '{visibility:visible;position:static}</style></noscript>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string.
		echo self::tidy( $html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- other plugins' own markup, already escaped by them.
	}

	/**
	 * The notices' HTML, with one notice of ours and the others folded.
	 *
	 * @param string $html Everything the notice hooks printed.
	 */
	public static function tidy( string $html ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}
		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		\TranslateRocket\Frontend\Utf8Html::load( $doc, '<div id="trr-avvisi-radice">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $doc->getElementById( 'trr-avvisi-radice' );
		if ( ! $root ) {
			return $html;
		}
		$sempre  = array();
		$own     = array();
		$foreign = array();
		$rest    = '';
		$errors  = 0;
		foreach ( iterator_to_array( $root->childNodes ) as $node ) {
			if ( ! ( $node instanceof \DOMElement ) ) {
				$rest .= $doc->saveHTML( $node );
				continue;
			}
			$tag = strtolower( $node->nodeName );
			if ( in_array( $tag, array( 'script', 'style', 'template', 'noscript', 'link', 'meta' ), true ) ) {
				$rest .= $doc->saveHTML( $node );
				continue;
			}
			// 9/10/2026: a notice marked «trr-always» (who else can enter the site: Labs support access)
			// is never folded nor replaced by another one.
			if ( false !== strpos( ' ' . $node->getAttribute( 'class' ) . ' ', ' trr-always ' ) ) {
				$sempre[] = $doc->saveHTML( $node );
				continue;
			}
			if ( $node->hasAttribute( 'data-trrocket' ) ) {
				$chiave = $node->getAttribute( 'data-trrocket' );
				// 23/12/2026: one notice per engine. With two of them only the last was left, and «a newer model is available»
				// for one engine hid «retired the model» of another. The retired ones come first; the news wait their turn.
				if ( 'model-watch' === $chiave && isset( $own[ $chiave ] ) ) {
					$own[ $chiave ] .= 'newer' === $node->getAttribute( 'data-state' ) ? '' : $doc->saveHTML( $node );
					continue;
				}
				$own[ $chiave ] = $doc->saveHTML( $node );
				continue;
			}
			$class = ' ' . $node->getAttribute( 'class' ) . ' ';
			// Hidden placeholders other plugins keep for later stay as they are.
			if ( false !== strpos( $class, ' hidden ' ) ) {
				$rest .= $doc->saveHTML( $node );
				continue;
			}
			if ( false !== strpos( $class, 'notice-error' ) || false !== strpos( $class, ' error ' ) ) {
				++$errors;
			}
			// «inline» keeps WordPress' common.js from moving it out of the folded box.
			$node->setAttribute( 'class', trim( $node->getAttribute( 'class' ) . ' inline' ) );
			$foreign[] = $doc->saveHTML( $node );
		}
		$out = '';
		foreach ( self::ORDER as $key ) {
			if ( isset( $own[ $key ] ) ) {
				$out .= $own[ $key ];
				break;
			}
		}
		if ( '' === $out && $own ) {
			$out = reset( $own );
		}
		$out = implode( '', $sempre ) . $out;
		// «Put the languages in your menu» is shown once, and must not hide the notice that matters
		// on that screen (changed pages, the review on Next steps): it comes next to it.
		if ( isset( $own['menu-news'] ) && false === strpos( $out, 'data-trrocket="menu-news"' ) ) {
			$out .= $own['menu-news'];
		}
		if ( $foreign ) {
			$label = sprintf(
				/* translators: %d: how many notices other plugins printed. */
				_n( '%d notice from another plugin', '%d notices from other plugins', count( $foreign ), 'translate-rocket' ),
				count( $foreign )
			);
			if ( $errors > 0 ) {
				$label .= ' — ' . sprintf(
					/* translators: %d: how many of them are errors. */
					_n( '%d is an error', '%d are errors', $errors, 'translate-rocket' ),
					$errors
				);
			}
			$out .= '<div class="notice trr-altri-avvisi' . ( $errors > 0 ? ' ha-errori' : '' ) . '"><details><summary>' . esc_html( $label ) . '</summary><div class="trr-altri-avvisi-dentro">' . implode( '', $foreign ) . '</div></details></div>' . ( function_exists( 'wp_get_inline_script_tag' ) ? wp_get_inline_script_tag( self::EMPTY_JS ) : '<script>' . self::EMPTY_JS . '</script>' );
		}
		return $out . $rest;
	}
}
