<?php
/**
 * Template protegido para as páginas oficiais do plugin.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="site-main felipix-plugin-page-template" role="main">
	<div class="felipix-plugin-page-template__inner">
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
