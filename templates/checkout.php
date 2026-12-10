<?php
/**
 * Template exclusivo do checkout do plugin.
 *
 * Mantém o cabeçalho e o rodapé do tema, porém não usa a barra lateral,
 * garantindo que o checkout permaneça centralizado para todos os visitantes.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="site-main felipix-checkout-template" role="main">
	<div class="felipix-checkout-template__inner">
		<?php
		while ( have_posts() ) {
			the_post();
			the_content();
		}
		?>
	</div>
</main>
<?php
get_footer();
