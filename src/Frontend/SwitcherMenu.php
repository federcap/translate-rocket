<?php
/**
 * A ready design inside the theme's menu, header bar and phone (burger) panel.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026 (Federico: «put it in the burger menu, with many options»). The classic layouts become menu items drawn by
 * the theme and stay in Switcher::menu_items(). A design cannot be a menu item, so two entries of our own go in the
 * menu: one with the design of the header, one with the form chosen for the phone. The same menu is often drawn once
 * and shown as a row or as a panel: switcher-designs.js looks at how it is really drawn and shows the right one.
 */
class SwitcherMenu {

	/** Addresses of the two entries: they never reach the page, content() replaces them. */
	const BAR    = '#trrsw-slot-bar';
	const BURGER = '#trrsw-slot-burger';

	/**
	 * What the two entries hold on this page.
	 *
	 * @var array<string,string>
	 */
	private static $html = array();

	/**
	 * The switcher that owns the languages.
	 *
	 * @var Switcher
	 */
	private $switcher;

	/**
	 * A Navigation block of this page already has the languages.
	 *
	 * @var bool
	 */
	private $nav_done = false;

	/**
	 * Constructor.
	 *
	 * @param Switcher $switcher The switcher of the page.
	 */
	public function __construct( Switcher $switcher ) {
		$this->switcher = $switcher;
		add_filter( 'wp_nav_menu_items', array( $this, 'content' ), 999 );
		add_filter( 'render_block_core/navigation', array( $this, 'navigation' ), 20, 2 );
	}

	/**
	 * Does this profile put a design in the menu (else the theme draws the languages, as before)?
	 *
	 * @param array<string,mixed> $s Profile of the menu.
	 */
	public static function handles( array $s ): bool {
		return '' !== SwitcherDesigns::clean( $s['design'] ?? '' ) || '' !== self::form( $s );
	}

	/**
	 * The form chosen for the phone menu, or ''.
	 *
	 * @param array<string,mixed> $s Profile.
	 */
	private static function form( array $s ): string {
		$f = (string) ( $s['burger_form'] ?? '' );
		return in_array( $f, SwitcherDesigns::BURGER, true ) ? $f : '';
	}

	/**
	 * The two designs of a profile in the menu.
	 *
	 * @param array<string,mixed> $s Profile.
	 * @param int                 $n Languages.
	 * @return array{bar:string,burger:string}
	 */
	public static function designs( array $s, int $n ): array {
		$d = SwitcherDesigns::clean( $s['design'] ?? '' );
		$f = self::form( $s );
		return array(
			'bar'    => SwitcherDesigns::resolve( $d, $n, 'bar' ),
			'burger' => SwitcherDesigns::resolve( '' !== $f ? $f : SwitcherDesigns::burger_auto( $d ), $n, 'burger' ),
		);
	}

	/**
	 * The CSS files the menu will need: the menu is drawn after the head.
	 *
	 * @param array<string,mixed> $s Profile.
	 * @param int                 $n Languages.
	 */
	public static function need( array $s, int $n ): void {
		foreach ( self::designs( $s, $n ) as $d ) {
			if ( '' !== $d ) {
				SwitcherDesigns::need( 'inline' === SwitcherDesigns::all()[ $d ]['kind'] ? array( 'base', $d ) : array( 'base', 'popup', $d ) );
			}
		}
		SwitcherDesigns::need( array( 'menu' ) );
	}

	/**
	 * Draw the two entries.
	 *
	 * @param array<int,array<string,mixed>> $entries Languages.
	 * @param array<string,mixed>            $s       Profile.
	 * @return array{bar:string,burger:string}
	 */
	private static function draw( array $entries, array $s ): array {
		$d   = self::designs( $s, count( $entries ) );
		$out = array(
			'bar'    => '',
			'burger' => '',
		);
		foreach ( $d as $where => $design ) {
			if ( '' !== $design ) {
				$out[ $where ] = '<div class="trrsw-in-menu">' . SwitcherDesigns::kses( SwitcherDesigns::one( $entries, $s, $design, $where ) ) . '</div>';
			}
		}
		SwitcherDesigns::need( array( 'menu' ) );
		SwitcherDesigns::script();
		return $out;
	}

	/**
	 * A few lines in the page, right where the entry is: it takes the colour, the size and the indent of the entry
	 * before it, so nothing moves when the script arrives.
	 */
	private static function voice(): string {
		return '<script>(function(s){var l=s.closest("li"),p=l&&l.previousElementSibling,a=p&&p.querySelector("a");if(!a||!a.getClientRects().length){return;}var c=getComputedStyle(a),t=l.style;t.setProperty("--trrsw-auto",c.color);t.setProperty("--trrsw-afs",c.fontSize);t.setProperty("--trrsw-aff",c.fontFamily);t.setProperty("--trrsw-afw",c.fontWeight);})(document.currentScript);</script>';
	}

	/**
	 * The entries go in a classic menu.
	 *
	 * @param array<int,mixed>               $items   Menu items, in order.
	 * @param array<string,mixed>            $s       Profile.
	 * @param array<int,array<string,mixed>> $entries Languages.
	 * @param bool                           $panel   This menu is only the theme's phone menu.
	 * @param int|null                       $at      Where the owner put the «Language switcher» item, if there is one.
	 * @param int                            $root    Its parent item.
	 * @param array<int,mixed>               $classic The items of the classic layout, for the header.
	 * @return array<int,mixed>
	 */
	public static function insert( array $items, array $s, array $entries, bool $panel, ?int $at, int $root, array $classic ): array {
		self::$html = self::draw( $entries, $s );
		$items      = array_values( $items );
		$out        = array();
		if ( ! $panel ) {
			if ( '' !== self::$html['bar'] ) {
				$out[] = array( array( self::item( 'bar', $root, array() ) ), (string) ( $s['menu_pos'] ?? 'end' ), (string) ( $s['menu_after'] ?? '' ) );
			} elseif ( $classic ) {
				foreach ( $classic as $c ) {
					if ( (int) $c->menu_item_parent === $root ) {
						$c->classes[] = 'trrsw-only-bar';
					}
				}
				$out[] = array( $classic, (string) ( $s['menu_pos'] ?? 'end' ), (string) ( $s['menu_after'] ?? '' ) );
			}
		}
		$pos   = (string) ( $s['burger_pos'] ?? '' );
		$out[] = array(
			array( self::item( 'burger', $root, $panel ? array( 'trrsw-always' ) : array() ) ),
			'' !== $pos ? $pos : (string) ( $s['menu_pos'] ?? 'end' ),
			'' !== $pos ? (string) ( $s['burger_after'] ?? '' ) : (string) ( $s['menu_after'] ?? '' ),
		);
		if ( null !== $at ) { // exactly where the owner put it, in both
			$both = array();
			foreach ( $out as $o ) {
				$both = array_merge( $both, $o[0] );
			}
			array_splice( $items, $at, 1, $both );
			return $items;
		}
		foreach ( $out as $o ) {
			array_splice( $items, self::cut( $items, $o[1], $o[2] ), 0, $o[0] );
		}
		return $items;
	}

	/**
	 * The place in the list of items.
	 *
	 * @param array<int,mixed> $items Menu items.
	 * @param string           $pos   start | end | after.
	 * @param string           $label Item to follow.
	 */
	private static function cut( array $items, string $pos, string $label ): int {
		$n = count( $items );
		if ( 'start' === $pos ) {
			return 0;
		}
		if ( 'after' === $pos ) {
			foreach ( $items as $k => $it ) {
				if ( 0 === (int) ( $it->menu_item_parent ?? 0 ) && Switcher::same_label( (string) ( $it->title ?? '' ), $label ) ) {
					for ( $k++; $k < $n && 0 !== (int) ( $items[ $k ]->menu_item_parent ?? 0 ); $k++ ) {
						continue;
					}
					return $k;
				}
			}
		}
		return $n;
	}

	/**
	 * One of the two entries, as a menu item.
	 *
	 * @param string   $where bar | burger.
	 * @param int      $root  Parent item.
	 * @param string[] $extra More classes.
	 */
	private static function item( string $where, int $root, array $extra ): \WP_Post {
		$id = Switcher::MENU_ID_BASE + ( 'bar' === $where ? 900 : 901 );
		return new \WP_Post(
			(object) array(
				'ID'                    => $id,
				'db_id'                 => $id,
				'post_type'             => 'nav_menu_item',
				'post_status'           => 'publish',
				'post_title'            => '',
				'post_name'             => 'trrsw-' . $where,
				'post_parent'           => 0,
				'menu_order'            => 9999,
				'menu_item_parent'      => (string) $root,
				'object_id'             => (string) $id,
				'object'                => 'custom',
				'type'                  => 'custom',
				'type_label'            => 'Custom Link',
				'title'                 => 'trrsw',
				'url'                   => 'bar' === $where ? self::BAR : self::BURGER,
				'target'                => '',
				'attr_title'            => '',
				'description'           => '',
				'classes'               => array_merge( array( 'menu-item', 'trrsw-slot', 'trrsw-only-' . $where ), $extra ),
				'xfn'                   => '',
				'current'               => false,
				'current_item_ancestor' => false,
				'current_item_parent'   => false,
				'filter'                => 'raw',
			)
		);
	}

	/**
	 * The theme has drawn our entries as links: the switcher takes the place of the link.
	 *
	 * @param mixed $html Items of the menu.
	 * @return mixed
	 */
	public function content( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, '#trrsw-slot-' ) ) {
			return $html;
		}
		$html = (string) preg_replace_callback(
			'~<a\b[^>]*#trrsw-slot-(bar|burger)\b[^>]*>.*?</a>~s',
			static function ( $m ) {
				$in = self::$html[ $m[1] ] ?? '';
				return '' === $in ? '' : $in . ( 'bar' === $m[1] ? self::voice() : '' );
			},
			$html
		);
		return SwitcherDesigns::css_late() . $html;
	}

	/**
	 * Block themes: the entries go in the list of the Navigation block, drawn once for the header and for its overlay.
	 *
	 * @param mixed               $html  Rendered block.
	 * @param array<string,mixed> $block Parsed block.
	 * @return mixed
	 */
	public function navigation( $html, $block ) {
		if ( ! is_string( $html ) || $this->nav_done || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false === strpos( $html, 'wp-block-navigation__container' )
			|| ! Switcher::in_menu() || Preview::hidden() || \TranslateRocket\BuilderMode::active() || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			return $html;
		}
		$s = Switcher::menu_settings();
		if ( ! self::handles( $s ) ) {
			return $html;
		}
		$loc = (string) ( $s['menu_location'] ?? 'auto' );
		if ( 0 === strpos( $loc, 'nav:' ) ) {
			if ( (int) substr( $loc, 4 ) !== (int) ( $block['attrs']['ref'] ?? 0 ) ) {
				return $html;
			}
		} elseif ( 'never' === ( $block['attrs']['overlayMenu'] ?? 'mobile' ) ) {
			return $html; // a footer list of links, not the menu of the site
		}
		$entries = $this->switcher->menu_entries( $s );
		if ( count( $entries ) < 2 ) {
			return $html;
		}
		$in   = self::draw( $entries, $s );
		$pos  = (string) ( $s['burger_pos'] ?? '' );
		$todo = array(
			array( 'burger', '' !== $pos ? $pos : (string) ( $s['menu_pos'] ?? 'end' ), '' !== $pos ? (string) ( $s['burger_after'] ?? '' ) : (string) ( $s['menu_after'] ?? '' ) ),
			array( 'bar', (string) ( $s['menu_pos'] ?? 'end' ), (string) ( $s['menu_after'] ?? '' ) ),
		);
		$new  = $html;
		foreach ( $todo as $t ) {
			if ( '' === $in[ $t[0] ] ) {
				continue; // a classic header with a form of its own in the panel: Switcher::hooked_submenu() draws the header
			}
			$at = self::nav_cut( $new, $t[1], $t[2] );
			if ( $at < 0 ) {
				return $html;
			}
			$new = substr( $new, 0, $at ) . '<li class="wp-block-navigation-item trrsw-slot trrsw-only-' . $t[0] . '">' . $in[ $t[0] ] . ( 'bar' === $t[0] ? self::voice() : '' ) . '</li>' . substr( $new, $at );
		}
		if ( '' === $in['bar'] ) { // the classic submenu of the header leaves the panel to the form chosen for it
			$new = (string) preg_replace( '~(<li\b[^>]*class="[^"]*)trrocket-lang-current~', '$1trrsw-only-bar trrocket-lang-current', $new, 1 );
		}
		$this->nav_done = true;
		$this->switcher->menu_drawn( true );
		return SwitcherDesigns::css_late() . $new;
	}

	/**
	 * Where an entry goes in the list of a Navigation block: -1 when the list is not there.
	 *
	 * @param string $html  Rendered block.
	 * @param string $pos   start | end | after.
	 * @param string $label Item to follow.
	 */
	private static function nav_cut( string $html, string $pos, string $label ): int {
		if ( ! preg_match( '~<ul\b[^>]*wp-block-navigation__container[^>]*>~', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return -1;
		}
		$from = (int) $m[0][1] + strlen( $m[0][0] );
		if ( 'start' === $pos ) {
			return $from;
		}
		$ul = 1;
		$li = 0;
		$t0 = 0;
		preg_match_all( '~<(/?)(ul|li)\b[^>]*>~', $html, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER, $from );
		foreach ( $tags as $t ) {
			$close = '/' === $t[1][0];
			$end   = (int) $t[0][1] + strlen( $t[0][0] );
			if ( 'ul' === $t[2][0] ) {
				$ul += $close ? -1 : 1;
				if ( 0 === $ul ) {
					return (int) $t[0][1];
				}
			} elseif ( ! $close ) {
				if ( 1 === ++$li ) {
					$t0 = $end;
				}
			} elseif ( 0 === --$li && 'after' === $pos ) {
				$item = substr( $html, $t0, (int) $t[0][1] - $t0 );
				$text = preg_match( '~wp-block-navigation-item__label[^>]*>(.*?)</span>~s', $item, $x ) || preg_match( '~<a\b[^>]*>(.*?)</a>~s', $item, $x ) ? $x[1] : '';
				if ( Switcher::same_label( $text, $label ) ) {
					return $end;
				}
			}
		}
		return -1;
	}
}
