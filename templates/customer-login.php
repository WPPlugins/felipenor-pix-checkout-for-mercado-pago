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
require FELIPIX_DIR . 'templates/customer-styles.php';
?>
<main id="primary" class="site-main felipix-plugin-page-template felipix-customer-login-template" role="main">
	<div class="felipix-plugin-page-template__inner">
		<?php echo do_shortcode( '[felipix_login_cliente]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
