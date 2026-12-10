<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
require FELIPIX_DIR . 'templates/fresh-page-styles.php';
?>
<main id="felipix-fresh-page" class="felipix-fresh-checkout" role="main"><div class="felipix-fresh-inner"><?php echo do_shortcode( '[felipix_checkout_novo]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></main>
<?php get_footer();
