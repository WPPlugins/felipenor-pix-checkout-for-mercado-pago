<?php
/**
 * Plugin Name:       Felipenor PIX Checkout for Mercado Pago
 * Plugin URI:        https://felipenor.github.io/felipenor-pix-checkout-for-mercado-pago/
 * Description:       Receba pagamentos via PIX usando o Mercado Pago de forma simples e ultraleve. Inclui uma lojinha leve (produtos + checkout) sem o peso do WooCommerce. Créditos: Felipenor.
 * Version:           1.15.26
 * Author:            Felipenor
 * Author URI:        https://linkbio.co/Felipenor
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       felipenor-pix-checkout-for-mercado-pago
 * Requires at least: 6.2
 * Requires PHP:      7.0
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Saída direta não é permitida.
}

define( 'FELIPIX_VERSION', '1.15.26' );
define( 'FELIPIX_FILE', __FILE__ );
define( 'FELIPIX_DIR', plugin_dir_path( __FILE__ ) );
define( 'FELIPIX_URL', plugin_dir_url( __FILE__ ) );
define( 'FELIPIX_AUTHOR', 'Felipenor' );
define( 'FELIPIX_AUTHOR_URI', 'https://linkbio.co/Felipenor' );

require_once FELIPIX_DIR . 'includes/class-felipix-install.php';
require_once FELIPIX_DIR . 'includes/class-felipix-settings.php';
require_once FELIPIX_DIR . 'includes/class-felipix-dark-mode.php';
require_once FELIPIX_DIR . 'includes/class-felipix-fields.php';
require_once FELIPIX_DIR . 'includes/class-felipix-mercadopago.php';
require_once FELIPIX_DIR . 'includes/class-felipix-orders.php';
require_once FELIPIX_DIR . 'includes/class-felipix-product.php';
require_once FELIPIX_DIR . 'includes/class-felipix-shortcodes.php';
require_once FELIPIX_DIR . 'includes/class-felipix-admin.php';

/**
 * Registra o hook de ativação (cria a tabela de pedidos).
 */
register_activation_hook( __FILE__, array( 'FELIPIX_Install', 'activate' ) );

/**
 * Inicializa todos os módulos do plugin.
 *
 * @return void
 */
function felipix_bootstrap() {
	FELIPIX_Install::maybe_upgrade();

	new FELIPIX_Settings();
	new FELIPIX_Dark_Mode();
	new FELIPIX_Product();
	new FELIPIX_Orders();
	new FELIPIX_Shortcodes();
	new FELIPIX_Admin();
}
add_action( 'plugins_loaded', 'felipix_bootstrap' );

// Atualiza as regras de permalink após o CPT ser registrado (evita 404 no produto).
add_action( 'init', array( 'FELIPIX_Install', 'maybe_flush_rewrite' ), 20 );
