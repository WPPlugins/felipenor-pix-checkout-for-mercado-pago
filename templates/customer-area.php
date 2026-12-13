<?php
/**
 * Portal de conta do cliente, sem consulta por e-mail ou SMTP.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
require FPAY_DIR . 'templates/customer-styles.php';
?>
<main id="primary" class="site-main fpay-plugin-page-template fpay-customer-portal-template" role="main">
	<div class="fpay-plugin-page-template__inner">
		<?php echo do_shortcode( '[fpay_portal_cliente]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
