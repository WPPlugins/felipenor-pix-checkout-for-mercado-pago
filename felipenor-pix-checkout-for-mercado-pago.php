<?php
/**
 * Plugin Name:       Felipenor PIX Checkout for Mercado Pago
 * Plugin URI:        https://felipenor.github.io/felipenor-pix-checkout-for-mercado-pago/
 * Description:       Receba pagamentos via PIX usando o Mercado Pago de forma simples e ultraleve. Inclui uma lojinha leve (produtos + checkout) sem o peso do WooCommerce. Créditos: Felipenor.
 * Version:           1.15.31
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

define( 'FPAY_VERSION', '1.15.31' );
define( 'FPAY_FILE', __FILE__ );
define( 'FPAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'FPAY_URL', plugin_dir_url( __FILE__ ) );
define( 'FPAY_AUTHOR', 'Felipenor' );
define( 'FPAY_AUTHOR_URI', 'https://linkbio.co/Felipenor' );

require_once FPAY_DIR . 'includes/class-fpay-install.php';
require_once FPAY_DIR . 'includes/class-fpay-settings.php';
require_once FPAY_DIR . 'includes/class-fpay-dark-mode.php';
require_once FPAY_DIR . 'includes/class-fpay-fields.php';
require_once FPAY_DIR . 'includes/class-fpay-mercadopago.php';
require_once FPAY_DIR . 'includes/class-fpay-orders.php';
require_once FPAY_DIR . 'includes/class-fpay-product.php';
require_once FPAY_DIR . 'includes/class-fpay-shortcodes.php';
require_once FPAY_DIR . 'includes/class-fpay-admin.php';

/**
 * Registra o hook de ativação (cria a tabela de pedidos).
 */
register_activation_hook( __FILE__, array( 'FPAY_Install', 'activate' ) );

/**
 * Inicializa todos os módulos do plugin.
 *
 * @return void
 */
function fpay_bootstrap() {
	FPAY_Install::maybe_upgrade();

	new FPAY_Settings();
	new FPAY_Dark_Mode();
	new FPAY_Product();
	new FPAY_Orders();
	new FPAY_Shortcodes();
	new FPAY_Admin();
}
add_action( 'plugins_loaded', 'fpay_bootstrap' );

// Atualiza as regras de permalink após o CPT ser registrado (evita 404 no produto).
add_action( 'init', array( 'FPAY_Install', 'maybe_flush_rewrite' ), 20 );
