<?php
/**
 * The page shown at the address of a page that opens at a set time: the site's own header and footer, and between them
 * only what TranslateRocket\Publish\Door::content() writes. The page still to open is not loaded here.
 *
 * @package TranslateRocket
 */

defined( 'ABSPATH' ) || exit;

$trrocket_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
$trrocket_content     = \TranslateRocket\Publish\Door::content(); // first, so that its style goes in the head
$trrocket_style       = '<style>.trrocket-door{box-sizing:border-box;width:100%;max-width:760px;min-height:50vh;margin:0 auto;padding:clamp(32px,8vh,96px) 16px;display:flex;flex-direction:column;justify-content:center;text-align:center;overflow-wrap:anywhere}.trrocket-door .trrocket-door-title{margin:0 0 .8em;text-align:center}.trrocket-door .trrocket-cd--bar{border-radius:8px}</style>';

if ( $trrocket_block_theme ) {
	// The parts are drawn before the head: their blocks add their styles to it.
	ob_start();
	block_template_part( 'header' );
	$trrocket_header = ob_get_clean();
	ob_start();
	block_template_part( 'footer' );
	$trrocket_footer = ob_get_clean();
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
<div class="wp-site-blocks">
	<?php
	// phpcs:disable WordPress.Security.EscapeOutput -- the theme's own parts, drawn by WordPress; our own HTML, escaped where it is written.
	echo '' !== trim( (string) $trrocket_header ) ? '<header class="wp-block-template-part">' . $trrocket_header . '</header>' : '';
	echo $trrocket_style . $trrocket_content;
	echo '' !== trim( (string) $trrocket_footer ) ? '<footer class="wp-block-template-part">' . $trrocket_footer . '</footer>' : '';
	// phpcs:enable
	?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
} else {
	get_header();
	echo $trrocket_style . $trrocket_content; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where it is written
	get_footer();
}
