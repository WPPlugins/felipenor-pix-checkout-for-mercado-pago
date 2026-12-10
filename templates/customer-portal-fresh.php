<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
require FELIPIX_DIR . 'templates/fresh-page-styles.php';
require FELIPIX_DIR . 'templates/customer-styles.php';
?>
<main id="felipix-fresh-page" class="felipix-fresh-portal" role="main"><div class="felipix-fresh-inner"><?php echo do_shortcode( '[felipix_portal_cliente_novo]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></main>
<?php get_footer();
