<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
require FPAY_DIR . 'templates/fresh-page-styles.php';
require FPAY_DIR . 'templates/customer-styles.php';
?>
<main id="fpay-fresh-page" class="fpay-fresh-portal" role="main"><div class="fpay-fresh-inner"><?php echo do_shortcode( '[fpay_portal_cliente_novo]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div></main>
<?php get_footer();
