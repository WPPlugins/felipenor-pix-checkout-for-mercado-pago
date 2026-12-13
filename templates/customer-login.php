<?php
/**
 * Página exclusiva de login de clientes.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
require FPAY_DIR . 'templates/customer-styles.php';
?>
<main id="primary" class="site-main fpay-plugin-page-template fpay-customer-login-template" role="main">
	<div class="fpay-plugin-page-template__inner">
		<?php echo do_shortcode( '[fpay_login_cliente]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
