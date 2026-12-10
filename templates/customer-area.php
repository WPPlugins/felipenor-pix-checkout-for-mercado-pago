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
require FELIPIX_DIR . 'templates/customer-styles.php';
?>
<main id="primary" class="site-main felipix-plugin-page-template felipix-customer-portal-template" role="main">
	<div class="felipix-plugin-page-template__inner">
		<?php echo do_shortcode( '[felipix_portal_cliente]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
