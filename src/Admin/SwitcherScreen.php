<?php
/**
 * Switcher screen: the gallery of ready designs, their options and the check of the phone menu.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Admin;

use TranslateRocket\Frontend\Switcher;
use TranslateRocket\Frontend\SwitcherDesigns;
use TranslateRocket\Languages;
use TranslateRocket\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * 23/12/2026: what Admin::render_switcher_page() prints for the designs. In the Simple view the gallery and the place
 * are all there is; every other choice is in the Advanced view, in small groups with a «Reset» each.
 */
class SwitcherScreen {

	/**
	 * Name and use of each design.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function names(): array {
		return array(
			'pills'     => array( __( 'Pills', 'translate-rocket' ), __( 'A rounded button for each language.', 'translate-rocket' ) ),
			'segmented' => array( __( 'Segmented buttons', 'translate-rocket' ), __( 'One bar, the current language stands out.', 'translate-rocket' ) ),
			'tabs'      => array( __( 'Tabs', 'translate-rocket' ), __( 'A line under the current language.', 'translate-rocket' ) ),
			'text'      => array( __( 'Plain text', 'translate-rocket' ), __( 'Only the names, like the links of your menu.', 'translate-rocket' ) ),
			'codes'     => array( __( 'Codes', 'translate-rocket' ), __( 'EN / IT / DE: very little space.', 'translate-rocket' ) ),
			'flags'     => array( __( 'Round flags', 'translate-rocket' ), __( 'Only flags, a ring around the current one.', 'translate-rocket' ) ),
			'toggle'    => array( __( 'Two-language switch', 'translate-rocket' ), __( 'One tap to the other language.', 'translate-rocket' ) ),
			'cards'     => array( __( 'Cards', 'translate-rocket' ), __( 'A tile for each language, for a page.', 'translate-rocket' ) ),
			'columns'   => array( __( 'Columns', 'translate-rocket' ), __( 'Many languages under each other, for a footer.', 'translate-rocket' ) ),
			'list'      => array( __( 'List', 'translate-rocket' ), __( 'One language per line, for a sidebar.', 'translate-rocket' ) ),
			'dropdown'  => array( __( 'Drop-down', 'translate-rocket' ), __( 'The current language, the others in a list.', 'translate-rocket' ) ),
			'chip'      => array( __( 'Flag and code', 'translate-rocket' ), __( 'A small button that opens the full names.', 'translate-rocket' ) ),
			'globe'     => array( __( 'Globe', 'translate-rocket' ), __( 'Only an icon: the smallest of all.', 'translate-rocket' ) ),
			'edge'      => array( __( 'Tab at the edge', 'translate-rocket' ), __( 'Always at hand on the side of the screen.', 'translate-rocket' ) ),
			'accordion' => array( __( 'Accordion', 'translate-rocket' ), __( 'Opens in place, for phone menus and sidebars.', 'translate-rocket' ) ),
			'window'    => array( __( 'Full-screen window', 'translate-rocket' ), __( 'All the languages on one page, with a search.', 'translate-rocket' ) ),
			'drawer'    => array( __( 'Side panel', 'translate-rocket' ), __( 'Slides in from the side.', 'translate-rocket' ) ),
			'sheet'     => array( __( 'Bottom sheet', 'translate-rocket' ), __( 'Rises from the bottom on phones, a small window on computers.', 'translate-rocket' ) ),
		);
	}

	/**
	 * Languages of the site.
	 *
	 * @return string[]
	 */
	private static function languages(): array {
		return Plugin::instance()->router()->active_languages();
	}

	/**
	 * Style and script of these parts of the screen.
	 */
	public static function assets(): void {
		wp_enqueue_style( 'trrocket-switcher-screen', TRROCKET_URL . 'assets/css/switcher-admin.css', array(), Plugin::asset_ver( 'assets/css/switcher-admin.css' ) );
		wp_enqueue_script( 'trrocket-switcher-screen', TRROCKET_URL . 'assets/js/switcher-designs-admin.js', array( 'trrocket-switcher-admin' ), Plugin::asset_ver( 'assets/js/switcher-designs-admin.js' ), true );
		$designs = array();
		foreach ( SwitcherDesigns::all() as $k => $d ) {
			$designs[ $k ] = array(
				'kind'   => $d['kind'],
				'max'    => (int) ( $d['max'] ?? 0 ),
				'radius' => $d['radius'],
				'shadow' => $d['shadow'],
				'parts'  => $d['parts'],
			);
		}
		$d = (array) ( \TranslateRocket\Settings::defaults()['switcher'] ?? array() );
		wp_localize_script(
			'trrocket-switcher-screen',
			'TRRocketSwScreen',
			array(
				'designs'  => $designs,
				'count'    => count( self::languages() ),
				'defaults' => array(
					'sw_text_color'   => '',
					'sw_hover_color'  => '',
					'sw_bg_color'     => '',
					'sw_menu_bg'      => '',
					'sw_hover_bg'     => '',
					'sw_border_color' => '',
					'sw_no_border'    => '',
					'sw_bg_opacity'   => '100',
					'sw_animation'    => (string) ( $d['animation'] ?? 'fade' ),
					'sw_hover_fx'     => (string) ( $d['hover_fx'] ?? 'none' ),
					'sw_font_family'  => '',
					'sw_font_weight'  => '',
					'sw_font_size'    => '',
					'sw_uppercase'    => '',
					'sw_divider'      => 'none',
					'sw_radius'       => (string) ( $d['radius'] ?? '8' ),
					'sw_shadow'       => (string) ( $d['shadow'] ?? 'none' ),
					'sw_current'      => 'show',
					'sw_english'      => '',
					'sw_device'       => 'both',
					'sw_mobile'       => 'same',
					'sw_dd_trigger'   => 'click',
					'sw_dd_caret'     => '1',
					'sw_width'        => 'auto',
					'sw_width_px'     => '',
					'sw_flag_tl'      => '0',
					'sw_flag_tr'      => '0',
					'sw_flag_bl'      => '0',
					'sw_flag_br'      => '0',
				),
				't'        => array(
					'reset'    => __( 'Reset this group', 'translate-rocket' ),
					'many'     => __( 'With your languages this design opens from a button in this place: there would be no room for all of them in a row.', 'translate-rocket' ),
					'toggle'   => __( 'This switch is for two languages. You have more, so «Segmented buttons» is used instead.', 'translate-rocket' ),
					'edge'     => __( 'The tab lives at the edge of the screen: choose a «Floating» place. In any other place it becomes a drop-down.', 'translate-rocket' ),
					'inline'   => __( 'Every language is one tap away. It works without JavaScript.', 'translate-rocket' ),
					'opens'    => __( 'The languages open from a button. Without JavaScript the list opens all the same.', 'translate-rocket' ),
					'checking' => __( 'Opening your home page as on a phone…', 'translate-rocket' ),
					'seen'     => __( 'Good: the languages are in your phone menu. We opened it on your home page and saw them.', 'translate-rocket' ),
					'outside'  => __( 'Good: on a phone the languages are already in view, without opening the menu.', 'translate-rocket' ),
					'absent'   => __( 'Your phone menu opens, but the languages are not in it: your theme shows another menu there.', 'translate-rocket' ),
					'noburger' => __( 'We could not find or open the phone menu of your theme on the home page, so we cannot say if the languages are in it. Look at the page on your phone.', 'translate-rocket' ),
					'error'    => __( 'The home page did not load in the check. Look at the page on your phone.', 'translate-rocket' ),
					'ways'     => __( 'What you can do:', 'translate-rocket' ),
					'way_also' => __( 'Under «Also in these menus», above, tick the menu your theme shows on phones.', 'translate-rocket' ),
					'way_item' => __( 'In Appearance → Menus, add the «Language switcher» item to that menu.', 'translate-rocket' ),
					'way_nav'  => __( 'In the Site Editor, look at which Navigation block the phone menu uses, and choose it under «Which menu».', 'translate-rocket' ),
					'way_float' => __( 'Or let the switcher float on phones: it is always there, whatever the theme does.', 'translate-rocket' ),
					'float'    => __( 'Float on phones', 'translate-rocket' ),
					'floating' => __( 'Done: on phones the switcher floats too. Save to keep it.', 'translate-rocket' ),
					'up'       => __( 'Move up', 'translate-rocket' ),
					'down'     => __( 'Move down', 'translate-rocket' ),
				),
				'block'    => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			)
		);
	}

	/**
	 * The gallery: the first card of the screen.
	 *
	 * @param array<string,mixed> $sw Profile.
	 */
	public static function gallery( array $sw ): void {
		$now    = SwitcherDesigns::clean( $sw['design'] ?? '' );
		$groups = array(
			__( 'All the languages in view', 'translate-rocket' ) => array( 'pills', 'segmented', 'tabs', 'text', 'codes', 'flags', 'toggle', 'cards', 'columns', 'list' ),
			__( 'They open from a button', 'translate-rocket' )   => array( 'dropdown', 'chip', 'globe', 'edge', 'accordion' ),
			__( 'They open in a window', 'translate-rocket' )     => array( 'window', 'drawer', 'sheet' ),
		);
		$names  = self::names();
		?>
		<div class="trrocket-card" id="trr-sw-gallery">
			<h2><?php esc_html_e( 'Design', 'translate-rocket' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Pick a design, choose the place below, save: done. The live preview shows it before you save.', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'Every design is made of real links that visitors and search engines can follow, works with the keyboard and with screen readers, and takes the font of your theme. «Classic» is the switcher as it has always been: choose it to go back.', 'translate-rocket' ), Admin::doc( '/features/language-switcher/' ) ); ?></p>
			<input type="hidden" name="sw_design_shown" value="1" />
			<div class="trr-dg trr-dg-one">
				<?php self::tile( '', __( 'Classic', 'translate-rocket' ), __( 'The layouts of the «Style» card below.', 'translate-rocket' ), $now ); ?>
			</div>
			<?php foreach ( $groups as $title => $keys ) : ?>
				<h3><?php echo esc_html( $title ); ?></h3>
				<div class="trr-dg">
					<?php
					foreach ( $keys as $k ) {
						self::tile( $k, $names[ $k ][0], $names[ $k ][1], $now );
					}
					?>
				</div>
			<?php endforeach; ?>
			<p class="trr-dg-note" id="trr-dg-note" role="status" hidden></p>
		</div>
		<?php
	}

	/**
	 * One design of the gallery.
	 *
	 * @param string $key  Design.
	 * @param string $name Name.
	 * @param string $use  What it is good for.
	 * @param string $now  Chosen design.
	 */
	private static function tile( string $key, string $name, string $use, string $now ): void {
		$svg = array(
			'svg'      => array(
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'class'       => true,
			),
			'rect'     => array_fill_keys( array( 'x', 'y', 'width', 'height', 'rx', 'fill', 'stroke', 'stroke-width', 'opacity' ), true ),
			'circle'   => array_fill_keys( array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width' ), true ),
			'path'     => array_fill_keys( array( 'd', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'fill-rule' ), true ),
			'text'     => array_fill_keys( array( 'x', 'y', 'fill', 'font-size', 'font-weight', 'text-anchor', 'opacity' ), true ),
		);
		?>
		<label class="trr-dg-tile">
			<input type="radio" name="sw_design" value="<?php echo esc_attr( $key ); ?>" <?php checked( $now, $key ); ?> />
			<span class="trr-dg-pic"><?php echo wp_kses( self::picture( $key ), $svg ); ?></span>
			<span class="trr-dg-name"><?php echo esc_html( $name ); ?></span>
			<span class="trr-dg-use"><?php echo esc_html( $use ); ?></span>
		</label>
		<?php
	}

	/**
	 * A small drawing of a design.
	 *
	 * @param string $k Design.
	 */
	private static function picture( string $k ): string {
		$ink  = '#3f4254';
		$soft = '#c9ccd6';
		$main = '#4f46e5';
		$r    = static function ( $x, $y, $w, $h, $rx, $fill, $line = '' ): string {
			return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="' . $rx . '" fill="' . $fill . '"' . ( '' !== $line ? ' stroke="' . $line . '" stroke-width="1"' : '' ) . '/>';
		};
		$t    = static function ( $x, $y, $s, $size = 9, $fill = '#3f4254', $bold = false, $mid = true ): string {
			return '<text x="' . $x . '" y="' . $y . '" font-size="' . $size . '" fill="' . $fill . '"' . ( $bold ? ' font-weight="700"' : '' ) . ( $mid ? ' text-anchor="middle"' : '' ) . '>' . $s . '</text>';
		};
		$f    = static function ( $x, $y, $i, $w = 14, $h = 0 ): string { // three plain stripes: upright for the first two, lying for the others
			$c = array( array( '#009246', '#f8fafc', '#ce2b37' ), array( '#1d3f94', '#f8fafc', '#dc2626' ), array( '#111827', '#dc2626', '#fbbf24' ), array( '#c60b1e', '#ffc400', '#c60b1e' ) );
			$c = $c[ $i % 4 ];
			$h = $h > 0 ? $h : round( $w * 2 / 3, 2 );
			$o = '';
			for ( $n = 0; $n < 3; $n++ ) {
				$o .= $i % 4 < 2
					? '<rect x="' . round( $x + $n * $w / 3, 2 ) . '" y="' . $y . '" width="' . round( $w / 3, 2 ) . '" height="' . $h . '" fill="' . $c[ $n ] . '"/>'
					: '<rect x="' . $x . '" y="' . round( $y + $n * $h / 3, 2 ) . '" width="' . $w . '" height="' . round( $h / 3, 2 ) . '" fill="' . $c[ $n ] . '"/>';
			}
			return $o;
		};
		$ring = static function ( $cx, $cy, $rad, $i, $bg = '#f6f7fb' ) use ( $f ): string { // a square flag, its corners covered by the background
			$q = 'M' . ( $cx - $rad - .5 ) . ' ' . ( $cy - $rad - .5 ) . 'h' . ( 2 * $rad + 1 ) . 'v' . ( 2 * $rad + 1 ) . 'h-' . ( 2 * $rad + 1 ) . 'z';
			$o = 'M' . ( $cx - $rad ) . ' ' . $cy . 'a' . $rad . ' ' . $rad . ' 0 1 0 ' . ( 2 * $rad ) . ' 0a' . $rad . ' ' . $rad . ' 0 1 0 -' . ( 2 * $rad ) . ' 0z';
			return $f( $cx - $rad, $cy - $rad, $i, 2 * $rad, 2 * $rad ) . '<path d="' . $q . $o . '" fill="' . $bg . '" fill-rule="evenodd"/>';
		};
		$glob = static function ( $cx, $cy, $s, $col ): string {
			return '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $s . '" fill="none" stroke="' . $col . '" stroke-width="1.4"/><path d="M' . ( $cx - $s ) . ' ' . $cy . 'h' . ( 2 * $s ) . 'M' . $cx . ' ' . ( $cy - $s ) . 'c' . ( $s * .9 ) . ' ' . ( $s * .7 ) . ' ' . ( $s * .9 ) . ' ' . ( $s * 1.3 ) . ' 0 ' . ( 2 * $s ) . 'c' . ( -$s * .9 ) . ' ' . ( -$s * .7 ) . ' ' . ( -$s * .9 ) . ' ' . ( -$s * 1.3 ) . ' 0 ' . ( -2 * $s ) . '" fill="none" stroke="' . $col . '" stroke-width="1.2"/>';
		};
		$rows = static function ( $x, $y, $n, $w, $step = 13 ) use ( $f, $r, $ink ): string {
			$o = '';
			$l = array( .62, .8, .5, .7, .58, .75 );
			for ( $i = 0; $i < $n; $i++ ) {
				$o .= $f( $x, $y + $i * $step, $i, 11 ) . $r( $x + 16, $y + $i * $step + 1.5, round( ( $w - 16 ) * $l[ $i % 6 ] ), 4, 2, $ink );
			}
			return $o;
		};
		$car  = static function ( $x, $y, $col ): string {
			return '<path d="M' . $x . ' ' . $y . 'l3.500 3.500 3.500-3.500" fill="none" stroke="' . $col . '" stroke-width="1.600" stroke-linecap="round"/>';
		};
		$in   = '';
		switch ( $k ) {
			case 'pills':
				$in = $r( 8, 36, 44, 20, 10, $main ) . $t( 30, 49.5, 'English', 9, '#fff', true ) . $r( 57, 36, 44, 20, 10, '#fff', $soft ) . $t( 79, 49.5, 'Italiano' ) . $r( 106, 36, 46, 20, 10, '#fff', $soft ) . $t( 129, 49.5, 'Deutsch' );
				break;
			case 'segmented':
				$in = $r( 8, 34, 144, 24, 7, '#e3e5ec' ) . $r( 11, 37, 45, 18, 5, '#fff', '#d4d7e0' ) . $t( 33.5, 49.5, 'English', 9, $main, true ) . $t( 80, 49.5, 'Italiano' ) . $t( 128, 49.5, 'Deutsch' );
				break;
			case 'tabs':
				$in = $r( 8, 57, 144, 1.5, 0, $soft ) . $r( 8, 55.5, 46, 3, 0, $main ) . $t( 31, 48, 'English', 9, $main, true ) . $t( 80, 48, 'Italiano' ) . $t( 128, 48, 'Deutsch' );
				break;
			case 'text':
				$in = $t( 31, 50, 'English', 10, $ink, true ) . $t( 80, 50, 'Italiano', 10 ) . $t( 128, 50, 'Deutsch', 10 );
				break;
			case 'codes':
				$in = $t( 36, 51, 'EN', 13, $main, true ) . $t( 58, 51, '/', 13, $soft ) . $t( 80, 51, 'IT', 13 ) . $t( 102, 51, '/', 13, $soft ) . $t( 124, 51, 'DE', 13 ) . $r( 27, 55, 18, 2, 1, $main );
				break;
			case 'flags':
				$in = $ring( 35, 46, 10.5, 0 ) . '<circle cx="35" cy="46" r="14.5" fill="none" stroke="' . $main . '" stroke-width="2"/>' . $ring( 65, 46, 10.5, 1 ) . $ring( 95, 46, 10.5, 2 ) . $ring( 125, 46, 10.5, 3 );
				break;
			case 'toggle':
				$in = $t( 42, 51, 'EN', 13, $ink, true ) . $r( 60, 35, 40, 22, 11, $main ) . '<circle cx="71" cy="46" r="8" fill="#fff"/>' . $t( 118, 51, 'IT', 13, '#8a8d99' );
				break;
			case 'cards':
				for ( $i = 0; $i < 6; $i++ ) {
					$x   = 14 + ( $i % 3 ) * 46;
					$y   = 10 + (int) floor( $i / 3 ) * 40;
					$in .= $r( $x, $y, 40, 34, 5, 0 === $i ? '#eef0fd' : '#fff', 0 === $i ? $main : $soft ) . $f( $x + 12, $y + 7, $i, 16 ) . $r( $x + 8, $y + 23, 24, 4, 2, $ink );
				}
				break;
			case 'columns':
				$in = $rows( 12, 16, 5, 44 ) . $rows( 62, 16, 5, 44 ) . $rows( 112, 16, 5, 44 );
				break;
			case 'list':
				for ( $i = 0; $i < 4; $i++ ) {
					$in .= $f( 40, 14 + $i * 19, $i, 13 ) . $r( 60, 16 + $i * 19, array( 40, 54, 34, 46 )[ $i ], 5, 2.5, 0 === $i ? $main : $ink ) . ( $i < 3 ? $r( 38, 27.5 + $i * 19, 84, 1, 0, $soft ) : '' );
				}
				break;
			case 'dropdown':
				$in = $r( 36, 8, 88, 20, 5, '#fff', $soft ) . $f( 43, 13.5, 0, 13 ) . $t( 62, 21.5, 'Italiano', 9, $ink, true, false ) . $car( 111, 16, $ink ) . $r( 36, 32, 88, 56, 5, '#fff', $soft ) . $rows( 43, 40, 4, 76 );
				break;
			case 'chip':
				$in = $r( 52, 8, 56, 22, 11, '#fff', $soft ) . $ring( 64, 19, 7, 0, '#fff' ) . $t( 84, 22.5, 'IT', 10, $ink, true ) . $car( 95, 17, $ink ) . $r( 34, 34, 92, 54, 7, '#fff', $soft ) . $rows( 42, 42, 3, 60, 15 ) . $t( 116, 47.5, 'IT', 7, '#8a8d99' ) . $t( 116, 62.5, 'FR', 7, '#8a8d99' ) . $t( 116, 77.5, 'DE', 7, '#8a8d99' );
				break;
			case 'globe':
				$in = $glob( 80, 20, 10, $main ) . $r( 40, 36, 80, 52, 7, '#fff', $soft ) . $r( 48, 45, 40, 5, 2.5, $ink ) . $r( 48, 59, 52, 5, 2.5, $ink ) . $r( 48, 73, 34, 5, 2.5, $ink );
				break;
			case 'edge':
				$in = $r( 30, 8, 100, 80, 4, '#fff', $soft ) . $r( 38, 18, 50, 5, 2.5, '#e3e5ec' ) . $r( 38, 29, 62, 4, 2, '#e3e5ec' ) . $r( 38, 38, 56, 4, 2, '#e3e5ec' ) . $r( 108, 30, 22, 36, 5, $main ) . $glob( 119, 42, 6, '#fff' ) . $t( 119, 60, 'EN', 8, '#fff', true );
				break;
			case 'accordion':
				$in = $r( 26, 10, 108, 20, 5, '#e3e5ec' ) . $f( 33, 15.5, 0, 13 ) . $t( 52, 23.5, 'Italiano', 9, $ink, true, false ) . $car( 120, 18.5, $ink ) . $rows( 34, 39, 4, 90 );
				break;
			case 'window':
				$in = $r( 12, 6, 136, 84, 4, '#fff', $soft ) . $r( 22, 14, 48, 6, 3, $ink ) . '<path d="M132 13l7 7M139 13l-7 7" stroke="' . $ink . '" stroke-width="1.500" stroke-linecap="round"/>' . $r( 22, 26, 116, 11, 4, '#f3f4f8', $soft );
				for ( $i = 0; $i < 6; $i++ ) {
					$x   = 22 + ( $i % 3 ) * 40;
					$y   = 43 + (int) floor( $i / 3 ) * 21;
					$in .= $r( $x, $y, 36, 16, 4, 0 === $i ? '#eef0fd' : '#fff', 0 === $i ? $main : $soft ) . $f( $x + 5, $y + 4.5, $i, 10 ) . $r( $x + 18, $y + 6, 13, 4, 2, $ink );
				}
				break;
			case 'drawer':
				$in = $r( 12, 6, 136, 84, 4, '#8a8d99' ) . $r( 86, 6, 62, 84, 4, '#fff', $soft ) . $r( 94, 14, 28, 5, 2.5, $ink ) . '<path d="M136 13l5 5M141 13l-5 5" stroke="' . $ink . '" stroke-width="1.300" stroke-linecap="round"/>' . $rows( 94, 28, 4, 46, 14 );
				break;
			case 'sheet':
				$in = $r( 54, 4, 52, 88, 7, '#8a8d99', $soft ) . $r( 55, 42, 50, 49, 7, '#fff' ) . $r( 74, 46, 12, 2, 1, $soft ) . $rows( 61, 54, 3, 38, 12 );
				break;
			default: // Classic
				$in = $f( 14, 41, 0, 14 ) . $t( 32, 49.5, 'Italiano', 9, $ink, true, false ) . $f( 86, 41, 1, 14 ) . $t( 104, 49.5, 'Français', 9, $main, false, false );
		}
		return '<svg viewBox="0 0 160 96" width="160" height="96" aria-hidden="true" focusable="false">' . $in . '</svg>';
	}

	/**
	 * The phone (burger) menu: form, position, and the check on the real page. Printed inside «In my header menu».
	 *
	 * @param array<string,mixed> $sw     Profile.
	 * @param string[]            $labels First-level items of the menu.
	 */
	public static function burger( array $sw, array $labels ): void {
		$form = (string) ( $sw['burger_form'] ?? '' );
		$pos  = (string) ( $sw['burger_pos'] ?? '' );
		$all  = self::names();
		?>
		<div class="trr-sw-burger" data-trr-group>
			<h3><?php esc_html_e( 'Phone menu (☰)', 'translate-rocket' ); ?> <?php Admin::info_static( __( 'On phones most themes hide the menu behind the ☰ button. The languages go in there too, with a form made for fingers. The check opens your real home page as a phone does, presses ☰ and looks for the languages: it says honestly what it sees.', 'translate-rocket' ), Admin::doc( '/features/language-switcher/' ) ); ?></h3>
			<p class="trr-sw-check"><button type="button" class="button" id="trr-sw-check"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> <?php esc_html_e( 'Check my phone menu', 'translate-rocket' ); ?></button></p>
			<div id="trr-sw-check-out" role="status" aria-live="polite" hidden></div>
			<div class="trr-adv">
				<p class="trr-sw-row"><label for="sw_burger_form"><?php esc_html_e( 'Form in the phone menu', 'translate-rocket' ); ?></label>
					<select name="sw_burger_form" id="sw_burger_form" data-def="">
						<option value="" <?php selected( $form, '' ); ?>><?php esc_html_e( 'Automatic, from the design', 'translate-rocket' ); ?></option>
						<?php foreach ( SwitcherDesigns::BURGER as $k ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $form, $k ); ?>><?php echo esc_html( 'flags' === $k ? __( 'Row of flags', 'translate-rocket' ) : $all[ $k ][0] ); ?></option>
						<?php endforeach; ?>
					</select></p>
				<p class="trr-sw-row"><label for="sw_burger_pos"><?php esc_html_e( 'Where in the phone menu', 'translate-rocket' ); ?></label>
					<select name="sw_burger_pos" id="sw_burger_pos" data-def="">
						<option value="" <?php selected( $pos, '' ); ?>><?php esc_html_e( 'As in the header', 'translate-rocket' ); ?></option>
						<option value="start" <?php selected( $pos, 'start' ); ?>><?php esc_html_e( 'At the top', 'translate-rocket' ); ?></option>
						<option value="end" <?php selected( $pos, 'end' ); ?>><?php esc_html_e( 'At the bottom', 'translate-rocket' ); ?></option>
						<?php if ( $labels ) : ?>
							<option value="after" <?php selected( $pos, 'after' ); ?>><?php esc_html_e( 'After an item…', 'translate-rocket' ); ?></option>
						<?php endif; ?>
					</select>
					<?php if ( $labels ) : ?>
						<select name="sw_burger_after" id="sw_burger_after" aria-label="<?php esc_attr_e( 'After this item', 'translate-rocket' ); ?>">
							<?php foreach ( $labels as $l ) : ?>
								<option value="<?php echo esc_attr( $l ); ?>" <?php selected( (string) ( $sw['burger_after'] ?? '' ), $l ); ?>><?php echo esc_html( $l ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?></p>
				<p><input type="hidden" name="sw_burger_shown" value="1" /><label><input type="checkbox" name="sw_phone_float" id="sw_phone_float" value="1" data-def="" <?php checked( ! empty( $sw['phone_float'] ) ); ?> /> <?php esc_html_e( 'Float on phones too', 'translate-rocket' ); ?></label> <?php Admin::info_static( __( 'The way out when the theme keeps its phone menu for itself: on phones the switcher also floats in the bottom corner. On computers it stays only in the header.', 'translate-rocket' ) ); ?></p>
				<?php self::reset(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * «Reset» of a group.
	 */
	private static function reset(): void {
		echo '<p class="trr-sw-reset-p"><button type="button" class="button-link trr-sw-reset"><span class="dashicons dashicons-undo" aria-hidden="true"></span> ' . esc_html__( 'Reset this group', 'translate-rocket' ) . '</button></p>';
	}

	/**
	 * Start of a group.
	 *
	 * @param string $id    Id.
	 * @param string $title Title.
	 * @param string $sub   What is inside.
	 * @param string $info  Explanation.
	 * @param string $class More classes.
	 */
	private static function open( string $id, string $title, string $sub, string $info, string $class = '' ): void {
		echo '<details class="trr-sw-grp trr-adv ' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" data-trr-group><summary><span class="trr-sw-grp-t">' . esc_html( $title ) . '</span> <span class="description">' . esc_html( $sub ) . '</span></summary><div class="trr-sw-grp-in"><p class="description">' . esc_html( $info ) . '</p>';
	}

	/**
	 * End of a group.
	 */
	private static function close(): void {
		self::reset();
		echo '</div></details>';
	}

	/**
	 * One row: label and field.
	 *
	 * @param string $for   Id of the field.
	 * @param string $label Label.
	 * @param string $field Field, already escaped.
	 * @param string $class More classes.
	 */
	private static function row( string $for, string $label, string $field, string $class = '' ): void {
		echo '<p class="trr-sw-row ' . esc_attr( $class ) . '"><label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label> ' . $field . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by select()/colour(), escaped there.
	}

	/**
	 * A select.
	 *
	 * @param string               $id   Id and name.
	 * @param string               $now  Value.
	 * @param array<string,string> $opts Options.
	 */
	private static function select( string $id, string $now, array $opts ): string {
		$o = '';
		foreach ( $opts as $v => $l ) {
			$o .= '<option value="' . esc_attr( (string) $v ) . '"' . selected( $now, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" data-def="' . esc_attr( (string) key( $opts ) ) . '">' . $o . '</select>';
	}

	/**
	 * A colour: the picker and its code, as the other colours of the screen.
	 *
	 * @param string $id    Id and name.
	 * @param string $label Label.
	 * @param string $now   Value.
	 */
	private static function colour( string $id, string $label, string $now ): string {
		return '<span class="trr-sw-colour"><input type="color" class="trr-color-pick" value="' . esc_attr( preg_match( '/^#[0-9a-f]{6}$/i', $now ) ? $now : '#ffffff' ) . '" data-for="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $label ) . '" />'
			. '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $now ) . '" placeholder="#333333" class="trr-color" data-def="" /></span>';
	}

	/**
	 * The groups of options, after «More style options».
	 *
	 * @param array<string,mixed> $sw Profile.
	 */
	public static function options( array $sw ): void {
		$g     = static function ( string $k ) use ( $sw ): string {
			return is_scalar( $sw[ $k ] ?? '' ) ? (string) ( $sw[ $k ] ?? '' ) : '';
		};
		$parts = array_filter( (array) ( $sw['parts'] ?? array() ), 'is_string' );
		$names = self::names();

		self::open( 'trr-grp-parts', __( 'What each language shows', 'translate-rocket' ), __( 'names, code, flag', 'translate-rocket' ), __( 'Tick what you want to see, in any combination. With nothing ticked, each design shows what suits it.', 'translate-rocket' ), 'trr-only-design' );
		echo '<input type="hidden" name="sw_parts_shown" value="1" /><p class="trr-sw-checks">';
		foreach ( array(
			'flag'    => __( 'Flag', 'translate-rocket' ),
			'native'  => __( 'Its own name (Deutsch)', 'translate-rocket' ),
			'page'    => __( 'Name in the language of the page (German, Tedesco…)', 'translate-rocket' ),
			'english' => __( 'English name (German)', 'translate-rocket' ),
			'code'    => __( 'Code (DE)', 'translate-rocket' ),
		) as $k => $l ) {
			echo '<label><input type="checkbox" name="sw_parts[]" value="' . esc_attr( $k ) . '" data-def=""' . checked( in_array( $k, $parts, true ), true, false ) . ' /> ' . esc_html( $l ) . '</label>';
		}
		echo '</p>';
		if ( ! class_exists( '\Locale' ) ) {
			echo '<p class="description">' . esc_html__( 'Your server has no «intl» extension of PHP, so the name in the language of the page is not available: the language’s own name is shown instead.', 'translate-rocket' ) . '</p>';
		}
		self::close();

		self::open( 'trr-grp-order', __( 'Order and hidden languages', 'translate-rocket' ), __( 'which come first, which stay out', 'translate-rocket' ), __( 'Drag a language, or use the arrows. Untick one to keep it out of the switcher: its pages stay online and in search engines. The language being read is always shown.', 'translate-rocket' ) );
		$langs  = SwitcherDesigns::arrange( self::languages(), '', array( 'order' => $sw['order'] ?? array() ) );
		$hidden = array_filter( (array) ( $sw['hidden'] ?? array() ), 'is_string' );
		echo '<input type="hidden" name="sw_order_shown" value="1" /><ul class="trr-sw-order" data-first="' . esc_attr( implode( ',', self::languages() ) ) . '">';
		foreach ( $langs as $code ) {
			$name = Languages::label( $code );
			echo '<li draggable="true" data-code="' . esc_attr( $code ) . '"><span class="dashicons dashicons-menu trr-sw-grip" aria-hidden="true"></span><input type="hidden" name="sw_order[]" value="' . esc_attr( $code ) . '" />'
				. '<label><input type="checkbox" name="sw_shown[]" value="' . esc_attr( $code ) . '"' . checked( ! in_array( $code, $hidden, true ), true, false ) . ' /> ' . esc_html( $name ) . '</label>'
				. '<span class="trr-sw-moves"><button type="button" class="button-link trr-sw-up" aria-label="' . esc_attr( __( 'Move up', 'translate-rocket' ) . ': ' . $name ) . '"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>'
				. '<button type="button" class="button-link trr-sw-down" aria-label="' . esc_attr( __( 'Move down', 'translate-rocket' ) . ': ' . $name ) . '"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button></span></li>';
		}
		echo '</ul>';
		self::close();

		self::open( 'trr-grp-flags', __( 'Flags', 'translate-rocket' ), __( 'shape and size', 'translate-rocket' ), __( 'For every flag of this switcher. Your own flags, chosen in «Languages», take the same shape.', 'translate-rocket' ) );
		self::row(
			'sw_flag_shape',
			__( 'Shape', 'translate-rocket' ),
			self::select(
				'sw_flag_shape',
				$g( 'flag_shape' ),
				array(
					''        => __( 'As in the design', 'translate-rocket' ),
					'rect'    => __( 'Rectangle', 'translate-rocket' ),
					'rounded' => __( 'Rounded rectangle', 'translate-rocket' ),
					'square'  => __( 'Square', 'translate-rocket' ),
					'circle'  => __( 'Circle', 'translate-rocket' ),
				)
			)
		);
		$size = (int) $g( 'flag_size' );
		self::row( 'sw_flag_size', __( 'Width in pixels', 'translate-rocket' ), '<input type="number" id="sw_flag_size" name="sw_flag_size" min="12" max="64" class="small-text" data-def="" value="' . ( $size > 0 ? (int) $size : '' ) . '" placeholder="22" />' );
		self::close();

		self::open( 'trr-grp-btn', __( 'Button and search', 'translate-rocket' ), __( 'for the designs that open', 'translate-rocket' ), __( 'What the button says before it is opened, and when a search field helps to find a language.', 'translate-rocket' ), 'trr-only-design' );
		self::row(
			'sw_btn',
			__( 'The button shows', 'translate-rocket' ),
			self::select(
				'sw_btn',
				$g( 'btn' ),
				array(
					''           => __( 'As in the design', 'translate-rocket' ),
					'current'    => __( 'Flag and current language', 'translate-rocket' ),
					'code'       => __( 'Flag and code', 'translate-rocket' ),
					'globe'      => __( 'Globe only', 'translate-rocket' ),
					'globe_code' => __( 'Globe and code', 'translate-rocket' ),
					'globe_name' => __( 'Globe and current language', 'translate-rocket' ),
					'globe_word' => __( 'Globe and a word', 'translate-rocket' ),
					'word'       => __( 'A word', 'translate-rocket' ),
				)
			)
		);
		self::row( 'sw_btn_word', __( 'The word', 'translate-rocket' ), '<input type="text" id="sw_btn_word" name="sw_btn_word" maxlength="40" class="regular-text" data-def="" value="' . esc_attr( $g( 'dd_label_text' ) ) . '" placeholder="' . esc_attr__( 'Language', 'translate-rocket' ) . '" />', 'trr-sw-word' );
		self::row(
			'sw_search',
			__( 'Search field', 'translate-rocket' ),
			self::select(
				'sw_search',
				$g( 'search' ),
				array(
					'auto' => __( 'Automatic: from 10 languages', 'translate-rocket' ),
					'on'   => __( 'Always', 'translate-rocket' ),
					'off'  => __( 'Never', 'translate-rocket' ),
				)
			)
		);
		self::close();

		$phone = array( '' => __( 'Same as on the computer', 'translate-rocket' ) );
		foreach ( $names as $k => $n ) {
			$phone[ $k ] = $n[0];
		}
		self::open( 'trr-grp-phone', __( 'Another design on phones', 'translate-rocket' ), __( 'below 783 pixels', 'translate-rocket' ), __( 'For example a row of names on the computer and a bottom sheet on the phone. In the header the phone has the ☰ menu, with its own form in «Placement».', 'translate-rocket' ) );
		self::row( 'sw_design_phone', __( 'Design on phones', 'translate-rocket' ), self::select( 'sw_design_phone', SwitcherDesigns::clean( $sw['design_phone'] ?? '' ), $phone ) );
		self::close();

		self::open( 'trr-grp-now', __( 'Current language', 'translate-rocket' ), __( 'its own colours', 'translate-rocket' ), __( 'The language being read stands out by itself. Give it your colours here; if you choose only the background, the text is made readable for you.', 'translate-rocket' ) );
		self::row( 'sw_cur_text', __( 'Text colour', 'translate-rocket' ), self::colour( 'sw_cur_text', __( 'Text colour', 'translate-rocket' ), $g( 'cur_text' ) ) );
		self::row( 'sw_cur_bg', __( 'Background colour', 'translate-rocket' ), self::colour( 'sw_cur_bg', __( 'Background colour', 'translate-rocket' ), $g( 'cur_bg' ) ) );
		self::close();

		self::open( 'trr-grp-dark', __( 'Dark colours', 'translate-rocket' ), __( 'for dark sites and dark devices', 'translate-rocket' ), __( '«Follow the device» uses these colours when the visitor’s phone or computer is in dark mode: choose it only if your theme turns dark too.', 'translate-rocket' ), 'trr-only-design' );
		self::row(
			'sw_dark',
			__( 'Use dark colours', 'translate-rocket' ),
			self::select(
				'sw_dark',
				$g( 'dark' ),
				array(
					'off'  => __( 'Never', 'translate-rocket' ),
					'auto' => __( 'Follow the device', 'translate-rocket' ),
					'on'   => __( 'Always', 'translate-rocket' ),
				)
			)
		);
		foreach ( array(
			'dark_text'   => __( 'Text colour', 'translate-rocket' ),
			'dark_bg'     => __( 'Background colour', 'translate-rocket' ),
			'dark_border' => __( 'Border colour', 'translate-rocket' ),
			'dark_hover'  => __( 'Background colour (hover)', 'translate-rocket' ),
		) as $k => $l ) {
			self::row( 'sw_' . $k, $l, self::colour( 'sw_' . $k, $l, $g( $k ) ) );
		}
		self::close();

		self::open( 'trr-grp-space', __( 'Space', 'translate-rocket' ), __( 'between and inside the languages', 'translate-rocket' ), __( 'On phones every language stays at least 44 pixels tall, so it is easy to touch.', 'translate-rocket' ), 'trr-only-design' );
		self::row( 'sw_gap', __( 'Between the languages (pixels)', 'translate-rocket' ), '<input type="number" id="sw_gap" name="sw_gap" min="0" max="60" class="small-text" data-def="" value="' . esc_attr( $g( 'gap' ) ) . '" placeholder="6" />' );
		self::row(
			'sw_pad',
			__( 'Inside each language', 'translate-rocket' ),
			self::select(
				'sw_pad',
				$g( 'pad' ),
				array(
					''        => __( 'Normal', 'translate-rocket' ),
					'compact' => __( 'Compact', 'translate-rocket' ),
					'roomy'   => __( 'Roomy', 'translate-rocket' ),
				)
			)
		);
		self::close();
	}

	/**
	 * What the form sent for the designs, checked one by one. A key at its default is not stored at all, so the
	 * settings of who never touches the designs stay as they were.
	 *
	 * @param array<string,mixed> $sw Profile so far.
	 * @return array<string,mixed>
	 */
	public static function from_post( array $sw ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Admin::switcher_from_post() is called after the nonce check.
		if ( empty( $_POST['sw_design_shown'] ) ) {
			return $sw;
		}
		$text = static function ( string $k ): string {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		};
		$list = static function ( string $k ): array {
			return isset( $_POST[ $k ] ) && is_array( $_POST[ $k ] ) ? array_values( array_unique( array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST[ $k ] ), 'is_string' ) ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map.
		};
		$pick = static function ( string $k, array $ok ) use ( $text ): string {
			$v = $text( $k );
			return in_array( $v, $ok, true ) ? $v : '';
		};
		$new  = array(
			'design'       => SwitcherDesigns::clean( $text( 'sw_design' ) ),
			'design_phone' => SwitcherDesigns::clean( $text( 'sw_design_phone' ) ),
			'flag_shape'   => $pick( 'sw_flag_shape', array( 'rect', 'rounded', 'square', 'circle' ) ),
			'flag_size'    => '' !== $text( 'sw_flag_size' ) && (int) $text( 'sw_flag_size' ) > 0 ? max( 12, min( 64, (int) $text( 'sw_flag_size' ) ) ) : '',
			'btn'          => $pick( 'sw_btn', array( 'current', 'code', 'globe', 'globe_code', 'globe_name', 'globe_word', 'word' ) ),
			'search'       => $pick( 'sw_search', array( 'on', 'off' ) ),
			'dark'         => $pick( 'sw_dark', array( 'auto', 'on' ) ),
			'gap'          => preg_match( '/^\d{1,2}$/', $text( 'sw_gap' ) ) ? (string) min( 60, (int) $text( 'sw_gap' ) ) : '',
			'pad'          => $pick( 'sw_pad', array( 'compact', 'roomy' ) ),
		);
		foreach ( array( 'cur_text', 'cur_bg', 'dark_text', 'dark_bg', 'dark_border', 'dark_hover' ) as $k ) {
			$new[ $k ] = (string) sanitize_hex_color( $text( 'sw_' . $k ) );
		}
		if ( isset( $_POST['sw_parts_shown'] ) ) {
			$new['parts'] = array_values( array_intersect( SwitcherDesigns::PARTS, $list( 'sw_parts' ) ) );
		}
		if ( isset( $_POST['sw_order_shown'] ) ) {
			$langs         = self::languages();
			$order         = array_values( array_intersect( $list( 'sw_order' ), $langs ) );
			$new['order']  = $order === $langs ? array() : $order;
			$hidden        = array_values( array_diff( $order, $list( 'sw_shown' ) ) );
			$new['hidden'] = count( $hidden ) < count( $langs ) ? $hidden : array(); // all of them out means none
		}
		if ( isset( $_POST['sw_burger_shown'] ) ) {
			$new['burger_form']  = $pick( 'sw_burger_form', SwitcherDesigns::BURGER );
			$new['burger_pos']   = $pick( 'sw_burger_pos', array( 'start', 'end', 'after' ) );
			$new['burger_after'] = 'after' === $new['burger_pos'] ? $text( 'sw_burger_after' ) : '';
			$new['phone_float']  = '' !== $text( 'sw_phone_float' ) ? true : '';
		}
		foreach ( $new as $k => $v ) {
			if ( '' === $v || array() === $v ) {
				unset( $sw[ $k ] );
			} else {
				$sw[ $k ] = $v;
			}
		}
		if ( '' !== $new['design'] && isset( $_POST['sw_btn_word'] ) ) {
			$sw['dd_label_text'] = mb_substr( $text( 'sw_btn_word' ), 0, 40 );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $sw;
	}

	/**
	 * Class of the form: which parts of the screen belong to the chosen design.
	 *
	 * @param array<string,mixed> $sw Profile.
	 */
	public static function form_class( array $sw ): string {
		return '' !== SwitcherDesigns::clean( $sw['design'] ?? '' ) ? 'trr-sw-form is-design' : 'trr-sw-form is-classic';
	}
}
