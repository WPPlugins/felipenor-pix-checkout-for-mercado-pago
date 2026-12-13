<?php
/**
 * Configurações do plugin e menus de administração.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gerencia a tela de configurações e o menu administrativo.
 */
class FELIPIX_Settings {

	/**
	 * Nome da opção que armazena todas as configurações.
	 *
	 * @var string
	 */
	const OPTION = 'felipix_settings';

	/**
	 * Construtor: registra os hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_felipix_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'admin_post_felipix_create_plugin_page', array( $this, 'handle_create_plugin_page' ) );
		add_action( 'admin_post_felipix_create_privacy_page', array( $this, 'handle_create_privacy_page' ) );
		add_action( 'admin_post_felipix_apply_privacy_template', array( $this, 'handle_apply_privacy_template' ) );
		add_action( 'admin_notices', array( $this, 'cache_clear_notice' ) );
		add_action( 'admin_notices', array( $this, 'page_conflict_notice' ) );
		add_filter( 'admin_footer_text', array( $this, 'footer_credits' ) );
	}

	/**
	 * Valores padrão das configurações.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'test_mode'         => 1,
			'public_key'        => '',
			'access_token'      => '',
			'test_public_key'   => '',
			'test_access_token' => '',
			// Meios de pagamento são validados novamente no servidor antes de criar a cobrança.
			'payment_methods'   => array( 'pix', 'credit_card', 'boleto' ),
			'max_installments'  => 12,
			'store_name'        => get_bloginfo( 'name' ),
			'shop_page'         => 0,
			'cart_page'         => 0,
			'checkout_page'     => 0,
			'customer_portal_page' => 0,
			'customer_login_page' => 0,
			'customer_recovery_page' => 0,
			'customer_reset_page' => 0,
			// Dark Mode is opt-in. Existing installations remain visually unchanged.
			'dark_mode_enabled' => 0,
			'dark_mode_default' => 'light',
			'dark_mode_allow_toggle' => 1,
			'dark_mode_persist' => 1,
			'dark_mode_side' => 'right',
			'dark_mode_bottom' => 88,
			'dark_mode_offset' => 18,
			'dark_mode_cart_gap' => 14,
			'dark_mode_above_cart' => 1,
			'dark_mode_width' => 48,
			'dark_mode_height' => 48,
			'dark_mode_icon_size' => 22,
			'dark_mode_radius' => 80,
			'dark_mode_padding' => 10,
			'dark_mode_mobile_side' => 'right',
			'dark_mode_mobile_bottom' => 82,
			'dark_mode_mobile_offset' => 14,
			'dark_mode_mobile_width' => 44,
			'dark_mode_mobile_height' => 44,
			'dark_mode_mobile_icon_size' => 20,
			'dark_mode_light_bg' => '#ffffff',
			'dark_mode_dark_bg' => '#163847',
			'dark_mode_light_icon' => '#173b4a',
			'dark_mode_dark_icon' => '#ffffff',
			'dark_mode_border' => '#cfe1ea',
			'dark_mode_shadow' => '#0f4058',
			'dark_mode_opacity' => 100,
			'dark_mode_shadow_strength' => 22,
			'dark_mode_shape' => 'circle',
			'dark_mode_style' => 'sun-moon',
			'dark_mode_light_image' => 0,
			'dark_mode_dark_image' => 0,
			'dark_mode_animation' => 1,
			'dark_mode_transition' => 'smooth',
			'dark_mode_speed' => 260,
			'dark_mode_tooltip' => 1,
			'dark_mode_tooltip_dark' => 'Ativar modo escuro',
			'dark_mode_tooltip_light' => 'Ativar modo claro',
		);
	}

	/**
	 * Retorna todas as configurações (padrão + salvas).
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Retorna uma configuração específica.
	 *
	 * @param string $key     Chave.
	 * @param mixed  $default Valor padrão.
	 * @return mixed
	 */
	public static function get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Remove credenciais SMTP que possam ter sido salvas por versões antigas.
	 *
	 * @return void
	 */
	public static function remove_legacy_smtp_settings() {
		$settings = get_option( self::OPTION, array() );
		if ( ! is_array( $settings ) ) {
			return;
		}

		$keys    = array( 'smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'smtp_from_email', 'smtp_from_name' );
		$changed = false;
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $settings ) ) {
				unset( $settings[ $key] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION, $settings );
		}
	}

	/**
	 * Registra os menus no painel.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'felipix-dashboard',
			'Configurações',
			'Configurações',
			'manage_options',
			'felipix-settings',
			array( $this, 'render_page' )
		);
		add_submenu_page( 'felipix-dashboard', 'Páginas e Privacidade', 'Páginas e Privacidade', 'manage_options', 'felipix-pages', array( $this, 'render_pages_page' ) );
	}

	/** Definições das páginas públicas criadas pelo plugin. */
	private function plugin_pages() {
		return array(
			'shop' => array( 'title' => 'Loja', 'shortcode' => '[felipix_products]', 'setting' => 'shop_page' ),
			'cart' => array( 'title' => 'Carrinho', 'shortcode' => '[felipix_cart]', 'setting' => 'cart_page' ),
			'checkout' => array( 'title' => 'Checkout', 'shortcode' => '[felipix_checkout_novo]', 'setting' => 'checkout_page' ),
			'portal' => array( 'title' => 'Portal do Cliente', 'shortcode' => '[felipix_portal_cliente_novo]', 'setting' => 'customer_portal_page' ),
			'login' => array( 'title' => 'Login do Cliente', 'shortcode' => '[felipix_login_cliente_publico]', 'setting' => 'customer_login_page' ),
			'recovery' => array( 'title' => 'Recuperar Senha', 'shortcode' => '[felipix_recuperar_senha_cliente]', 'setting' => 'customer_recovery_page' ),
			'reset' => array( 'title' => 'Redefinir Senha', 'shortcode' => '[felipix_redefinir_senha_cliente]', 'setting' => 'customer_reset_page' ),
		);
	}

	/** Cria uma página nova e exclusiva, sem tocar em páginas existentes. */
	private function create_plugin_page( $key ) {
		$pages = $this->plugin_pages();
		if ( empty( $pages[ $key ] ) ) { return 0; }
		$page = $pages[ $key ];
		$page_id = wp_insert_post( array( 'post_title' => $page['title'], 'post_name' => 'felipix-' . sanitize_title( $page['title'] ), 'post_content' => $page['shortcode'], 'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed' ) );
		if ( ! is_wp_error( $page_id ) && $page_id ) { update_post_meta( $page_id, '_felipix_managed_page', $key ); return (int) $page_id; }
		return 0;
	}

	public function handle_create_plugin_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Acesso não autorizado.' ); }
		check_admin_referer( 'felipix_create_plugin_page' );
		$key = isset( $_POST['page_key'] ) ? sanitize_key( wp_unslash( $_POST['page_key'] ) ) : '';
		$page_id = $this->create_plugin_page( $key );
		$pages = $this->plugin_pages(); $settings = self::all();
		if ( $page_id && isset( $pages[ $key ] ) ) { $settings[ $pages[ $key ]['setting'] ] = $page_id; update_option( self::OPTION, $settings ); }
		$redirect = add_query_arg( array( 'created' => $page_id ? '1' : '0', '_felipix_notice' => wp_create_nonce( 'felipix_pages_notice' ) ), admin_url( 'admin.php?page=felipix-pages' ) );
		wp_safe_redirect( $redirect ); exit;
	}

	public function handle_create_privacy_page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Acesso não autorizado.' ); }
		check_admin_referer( 'felipix_create_privacy_page' );
		$content = $this->privacy_template_content();
		$page_id = wp_insert_post( array( 'post_title' => 'Política de Privacidade', 'post_name' => 'felipix-politica-de-privacidade', 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed' ) );
		if ( ! is_wp_error( $page_id ) && $page_id ) { update_option( 'felipix_privacy_page', (int) $page_id ); }
		$redirect = add_query_arg( array( 'privacy_created' => $page_id ? '1' : '0', '_felipix_notice' => wp_create_nonce( 'felipix_pages_notice' ) ), admin_url( 'admin.php?page=felipix-pages' ) );
		wp_safe_redirect( $redirect ); exit;
	}

	/**
	 * Retorna a Política de Privacidade gerenciada somente quando ela ainda existe.
	 * Se a página foi enviada para a lixeira ou excluída, remove a referência
	 * antiga para que o botão de criação apareça novamente no painel.
	 *
	 * @return int
	 */
	private function privacy_page_id() {
		$page_id = (int) get_option( 'felipix_privacy_page' );
		$page    = $page_id ? get_post( $page_id ) : null;
		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type || in_array( $page->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			if ( $page_id ) {
				delete_option( 'felipix_privacy_page' );
			}
			return 0;
		}
		return $page_id;
	}

	/** Conteúdo completo e editável da política de privacidade. */
	private function privacy_template_content() {
		$store = esc_html( get_bloginfo( 'name' ) );
		return '<div class="felipix-privacy"><header class="felipix-privacy__hero"><p class="felipix-privacy__eyebrow">TRANSPARÊNCIA E PRIVACIDADE</p><h1>Política de Privacidade</h1><p>Saiba como a <strong>' . $store . '</strong> trata os dados necessários para oferecer uma compra segura e um bom atendimento.</p></header><nav class="felipix-privacy__summary"><strong>Nesta página:</strong><a href="#dados">Dados coletados</a><a href="#uso">Como usamos</a><a href="#pagamentos">Pagamentos</a><a href="#direitos">Seus direitos</a></nav><section id="dados"><h2>1. Dados que podemos coletar</h2><p>Ao navegar, comprar ou criar uma conta, podemos solicitar somente os dados necessários para atender seu pedido e manter sua conta: nome, e-mail, CPF, telefone, endereço de entrega, produtos adquiridos, valor, situação do pedido e respostas de campos personalizados que você preencher.</p><p>Para produtos físicos, solicitamos também os dados de entrega. Para acompanhar pedidos, a conta do cliente pode armazenar nome, e-mail, endereço, cidade e CEP.</p></section><section id="uso"><h2>2. Como usamos essas informações</h2><ul><li>Processar compras e gerar cobranças PIX;</li><li>Confirmar pagamento, preparar e acompanhar entregas;</li><li>Prestar suporte, responder solicitações de reembolso e informar o andamento do pedido;</li><li>Permitir acesso seguro à Área do Cliente;</li><li>Cumprir obrigações legais, fiscais e de prevenção a fraudes quando aplicável.</li></ul></section><section id="pagamentos"><h2>3. PIX e Mercado Pago</h2><p>Os pagamentos são processados pelo Mercado Pago. Para criar e confirmar uma cobrança PIX, são enviados ao Mercado Pago os dados necessários para a transação, como valor, descrição do pedido e dados do pagador exigidos pelo serviço.</p><p>O plugin Felipenor PIX Checkout for Mercado Pago não envia dados de navegação ou análises de uso ao seu desenvolvedor. Esta loja é responsável por suas próprias credenciais, produtos, atendimento e política de privacidade.</p></section><section><h2>4. Contas, senhas e segurança</h2><p>Quando você cria uma conta, sua senha é armazenada pelo WordPress em formato protegido (hash); a loja não visualiza sua senha original. Você pode alterar seus dados e senha pela Área do Cliente. Nunca envie sua senha por mensagem para a loja.</p></section><section><h2>5. Compartilhamento e retenção</h2><p>Não vendemos dados pessoais. As informações são compartilhadas somente quando necessário para processar pagamento, entregar produtos, cumprir obrigações legais ou atender uma solicitação legítima. Os dados de pedidos podem ser mantidos pelo período necessário para suporte, registros contábeis e obrigações legais.</p></section><section id="direitos"><h2>6. Seus direitos e contato</h2><p>Você pode solicitar acesso, correção ou atualização dos seus dados, bem como tirar dúvidas sobre o tratamento das informações. Entre em contato diretamente pelos canais de atendimento desta loja. Solicitações de reembolso também podem ser feitas pela Área do Cliente para pedidos pagos.</p></section><section><h2>7. Atualizações desta política</h2><p>Esta política pode ser atualizada para refletir melhorias no site, alterações de serviços ou requisitos legais. A versão publicada nesta página é a versão válida.</p></section><footer class="felipix-privacy__footer"><p><strong>Observação ao administrador:</strong> este é um modelo informativo. Edite esta página para incluir os canais de contato, a razão social, regras de entrega e outras informações específicas da sua loja.</p></footer></div>';
	}

	/** Aplica o modelo somente mediante ação expressa do administrador. */
	public function handle_apply_privacy_template() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Acesso não autorizado.' ); }
		check_admin_referer( 'felipix_apply_privacy_template' );
		$page_id = $this->privacy_page_id();
		if ( $page_id ) { wp_update_post( array( 'ID' => $page_id, 'post_content' => $this->privacy_template_content() ) ); }
		$redirect = add_query_arg( array( 'privacy_updated' => '1', '_felipix_notice' => wp_create_nonce( 'felipix_pages_notice' ) ), admin_url( 'admin.php?page=felipix-pages' ) );
		wp_safe_redirect( $redirect ); exit;
	}

	/**
	 * Registra as opções e campos.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting( 'felipix_settings_group', self::OPTION, array( $this, 'sanitize' ) );

		add_settings_section(
			'felipix_mp_section',
			'Credenciais do Mercado Pago',
			array( $this, 'section_intro' ),
			'felipix-settings'
		);

		add_settings_field(
			'felipix_test_mode',
			'Modo de teste',
			array( $this, 'field_test_mode' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_public_key',
			'Public Key (produção)',
			array( $this, 'field_public_key' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_access_token',
			'Access Token (produção)',
			array( $this, 'field_access_token' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_test_public_key',
			'Public Key (teste)',
			array( $this, 'field_test_public_key' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_test_access_token',
			'Access Token (teste)',
			array( $this, 'field_test_access_token' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_store_name',
			'Nome da loja',
			array( $this, 'field_store_name' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_payment_methods',
			'Formas de pagamento',
			array( $this, 'field_payment_methods' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_max_installments',
			'Parcelamento no cartão',
			array( $this, 'field_max_installments' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_cart_page',
			'Página do carrinho',
			array( $this, 'field_cart_page' ),
			'felipix-settings',
			'felipix_mp_section'
		);

		add_settings_field(
			'felipix_checkout_page',
			'Página do checkout',
			array( $this, 'field_checkout_page' ),
			'felipix-settings',
			'felipix_mp_section'
		);
	}

	/**
	 * Texto introdutório da seção.
	 *
	 * @return void
	 */
	public function section_intro() {
		echo '<p>Cole abaixo as credenciais da sua conta Mercado Pago. ';
		echo 'Você encontra o <strong>Access Token</strong> e a <strong>Public Key</strong> em ';
		echo '<a href="https://www.mercadopago.com.br/developers/panel/app" target="_blank" rel="noopener">Suas integrações no Mercado Pago</a>, ';
		echo 'selecionando (ou criando) uma aplicação e depois a seção <strong>Credenciais</strong> (Teste ou Produção).</p>';
		echo '<p><em>Dica:</em> use as credenciais de <strong>teste</strong> com o modo de teste ativado para validar tudo antes de vender de verdade.</p>';
	}

	/**
	 * Campo: modo de teste.
	 *
	 * @return void
	 */
	public function field_test_mode() {
		$value = self::get( 'test_mode' );
		echo '<label><input type="checkbox" name="' . esc_attr( self::OPTION ) . '[test_mode]" value="1" ' . checked( 1, $value, false ) . ' /> Usar credenciais de teste</label>';
	}

	/**
	 * Campo: Public Key de produção.
	 *
	 * @return void
	 */
	public function field_public_key() {
		$value = self::get( 'public_key' );
		echo '<input type="text" class="regular-text code" name="' . esc_attr( self::OPTION ) . '[public_key]" value="' . esc_attr( $value ) . '" placeholder="APP_USR-..." />';
	}

	/**
	 * Campo: Access Token de produção.
	 *
	 * @return void
	 */
	public function field_access_token() {
		$value = self::get( 'access_token' );
		echo '<input type="password" class="regular-text code" autocomplete="off" name="' . esc_attr( self::OPTION ) . '[access_token]" value="' . esc_attr( $value ) . '" placeholder="APP_USR-..." />';
	}

	/**
	 * Campo: Public Key de teste.
	 *
	 * @return void
	 */
	public function field_test_public_key() {
		$value = self::get( 'test_public_key' );
		echo '<input type="text" class="regular-text code" name="' . esc_attr( self::OPTION ) . '[test_public_key]" value="' . esc_attr( $value ) . '" placeholder="TEST-..." />';
	}

	/**
	 * Campo: Access Token de teste.
	 *
	 * @return void
	 */
	public function field_test_access_token() {
		$value = self::get( 'test_access_token' );
		echo '<input type="password" class="regular-text code" autocomplete="off" name="' . esc_attr( self::OPTION ) . '[test_access_token]" value="' . esc_attr( $value ) . '" placeholder="TEST-..." />';
	}

	/**
	 * Campo: nome da loja.
	 *
	 * @return void
	 */
	public function field_store_name() {
		$value = self::get( 'store_name' );
		echo '<input type="text" class="regular-text" name="' . esc_attr( self::OPTION ) . '[store_name]" value="' . esc_attr( $value ) . '" />';
		echo '<p class="description">Aparece na descrição do pagamento enviado ao Mercado Pago.</p>';
	}

	/** Renderiza os meios de pagamento que a loja pode disponibilizar. */
	public function field_payment_methods() {
		$enabled = self::get( 'payment_methods', array( 'pix' ) );
		$enabled = is_array( $enabled ) ? $enabled : array( 'pix' );
		$options = array(
			'pix'         => 'PIX imediato',
			'credit_card' => 'Cartão de crédito e débito disponível na conta',
			'boleto'      => 'Boleto bancário',
		);
		foreach ( $options as $key => $label ) {
			echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . esc_attr( self::OPTION ) . '[payment_methods][]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $enabled, true ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '<p class="description">PIX é processado no site. Cartão e boleto abrem o Checkout Pro oficial do Mercado Pago, que mostra somente os meios liberados para a sua conta.</p>';
	}

	/** Renderiza o limite de parcelamento enviado ao Mercado Pago. */
	public function field_max_installments() {
		$value = max( 1, min( 24, absint( self::get( 'max_installments', 12 ) ) ) );
		echo '<input type="number" min="1" max="24" name="' . esc_attr( self::OPTION ) . '[max_installments]" value="' . esc_attr( (string) $value ) . '" /> vezes';
		echo '<p class="description">O Mercado Pago mostra apenas as parcelas realmente aprovadas para o cartão, valor e sua conta. Juros, quando houver, são informados por ele antes do pagamento.</p>';
	}

	/**
	 * Campo: página do carrinho.
	 *
	 * @return void
	 */
	public function field_cart_page() {
		$value = (int) self::get( 'cart_page' );
		$pages = get_pages();

		echo '<select name="' . esc_attr( self::OPTION ) . '[cart_page]">';
		echo '<option value="0">— Selecione —</option>';
		foreach ( $pages as $page ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $page->ID,
				selected( $value, (int) $page->ID, false ),
				esc_html( $page->post_title )
			);
		}
		echo '</select>';
		echo '<p class="description">Escolha a página que contém o shortcode <code>[felipix_cart]</code>. É para onde o botão do carrinho leva.</p>';
	}

	/**
	 * Campo: página do checkout.
	 *
	 * @return void
	 */
	public function field_checkout_page() {
		$value = (int) self::get( 'checkout_page' );
		$pages = get_pages();

		echo '<select name="' . esc_attr( self::OPTION ) . '[checkout_page]">';
		echo '<option value="0">— Selecione —</option>';
		foreach ( $pages as $page ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $page->ID,
				selected( $value, (int) $page->ID, false ),
				esc_html( $page->post_title )
			);
		}
		echo '</select>';
		echo '<p class="description">Escolha a página que contém o shortcode <code>[felipix_checkout]</code>. É para onde o botão "Finalizar compra" leva.</p>';
	}

	/**
	 * Sanitiza os valores enviados.
	 *
	 * @param array $input Dados do formulário.
	 * @return array
	 */
	public function sanitize( $input ) {
		$out = self::all();

		$out['test_mode']         = ! empty( $input['test_mode'] ) ? 1 : 0;
		$out['public_key']        = isset( $input['public_key'] ) ? sanitize_text_field( $input['public_key'] ) : '';
		$out['access_token']      = isset( $input['access_token'] ) ? sanitize_text_field( $input['access_token'] ) : '';
		$out['test_public_key']   = isset( $input['test_public_key'] ) ? sanitize_text_field( $input['test_public_key'] ) : '';
		$out['test_access_token'] = isset( $input['test_access_token'] ) ? sanitize_text_field( $input['test_access_token'] ) : '';
		$out['store_name']        = isset( $input['store_name'] ) ? sanitize_text_field( $input['store_name'] ) : get_bloginfo( 'name' );
		$allowed_methods          = array( 'pix', 'credit_card', 'boleto' );
		$payment_methods          = isset( $input['payment_methods'] ) && is_array( $input['payment_methods'] ) ? array_map( 'sanitize_key', wp_unslash( $input['payment_methods'] ) ) : array();
		$out['payment_methods']   = array_values( array_intersect( $allowed_methods, $payment_methods ) );
		if ( empty( $out['payment_methods'] ) ) {
			add_settings_error( self::OPTION, 'felipix_payment_methods', 'Selecione pelo menos uma forma de pagamento.' );
			$out['payment_methods'] = array( 'pix' );
		}
		$out['max_installments']  = isset( $input['max_installments'] ) ? max( 1, min( 24, absint( $input['max_installments'] ) ) ) : 12;
		// Cada página pode ser escolhida em um formulário separado. Preservar as
		// demais escolhas impede que uma seleção apague as outras.
		$out['cart_page']         = isset( $input['cart_page'] ) ? absint( $input['cart_page'] ) : (int) $out['cart_page'];
		$out['checkout_page']     = isset( $input['checkout_page'] ) ? absint( $input['checkout_page'] ) : (int) $out['checkout_page'];
		$out['shop_page']         = isset( $input['shop_page'] ) ? absint( $input['shop_page'] ) : (int) $out['shop_page'];
		foreach ( array( 'customer_portal_page', 'customer_login_page', 'customer_recovery_page', 'customer_reset_page' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : (int) $out[ $key ];
		}

		return $out;
	}

	/**
	 * Limpa o cache interno do WordPress e solicita limpeza a plugins de cache compatíveis.
	 * Serviços externos, como uma CDN, continuam precisando de limpeza no respectivo painel.
	 *
	 * @return void
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para limpar o cache.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}
		check_admin_referer( 'felipix_clear_cache' );

		wp_cache_flush();

		// Plugins de cache mais comuns expõem funções ou actions próprias para a limpeza completa.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall(); // Autoptimize.
		}

		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Action supplied by LiteSpeed Cache.
		do_action( 'wpfc_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Action supplied by WP Fastest Cache.
		do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Action supplied by Cache Enabler.

		update_option( 'felipix_cache_revision', (string) time() );
		wp_safe_redirect( add_query_arg( array( 'felipix_cache_cleared' => '1', '_felipix_notice' => wp_create_nonce( 'felipix_cache_cleared_notice' ) ), admin_url( 'admin.php?page=felipix-settings' ) ) );
		exit;
	}

	/**
	 * Mostra o resultado da limpeza de cache.
	 *
	 * @return void
	 */
	public function cache_clear_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['felipix_cache_cleared'], $_GET['_felipix_notice'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_cache_cleared_notice' ) ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>Cache do WordPress e dos plugins compatíveis foi limpo. Se você usa Cloudflare ou outra CDN, limpe também o cache no painel desse serviço.</p></div>';
	}

	/**
	 * Informa que uma página existente ocupava um slug usado pelo plugin.
	 *
	 * @return void
	 */
	public function page_conflict_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$conflicts = get_option( 'felipix_page_conflicts', array() );
		if ( ! is_array( $conflicts ) || empty( $conflicts ) ) {
			return;
		}

		$slugs = array_map( 'sanitize_title', array_values( $conflicts ) );
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( 'O plugin preservou páginas existentes que usam os slugs: %s. Para evitar perda de conteúdo, as páginas novas do plugin foram criadas com o prefixo felipix-.', implode( ', ', $slugs ) ) ) . '</p></div>';
	}

	/**
	 * Renderiza a página de configurações.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1>Felipenor PIX Checkout</h1>
			<p>
				Receba pagamentos via PIX de forma leve. Créditos:
				<a href="<?php echo esc_url( FELIPIX_AUTHOR_URI ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( FELIPIX_AUTHOR ); ?></strong></a>.
			</p>
			<?php if ( get_option( 'users_can_register' ) ) : ?>
				<div class="notice notice-success inline"><p><strong>Cadastro de clientes está ativado.</strong> Os clientes podem criar uma conta no Checkout e na Área do Cliente para acompanhar pedidos.</p></div>
			<?php else : ?>
				<div class="notice notice-warning inline"><p><strong>Ative o cadastro de clientes para permitir contas e acompanhamento de pedidos.</strong> Acesse <a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">Configurações gerais</a>, marque <strong>"Qualquer pessoa pode se registrar"</strong> em <strong>Membros</strong> e salve as alterações.</p></div>
			<?php endif; ?>
			<?php $portal_page_id = (int) get_option( 'felipix_page_customer_portal_fresh' ); ?>
			<?php if ( $portal_page_id ) : ?>
				<div class="notice notice-info inline"><p><strong>Portal atual do cliente:</strong> <a href="<?php echo esc_url( get_permalink( $portal_page_id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_permalink( $portal_page_id ) ); ?></a>. Use esta URL no menu do site; ela substitui a antiga Área do Cliente.</p></div>
			<?php endif; ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'felipix_settings_group' );
				do_settings_sections( 'felipix-settings' );
				submit_button( 'Salvar configurações' );
				?>
			</form>

			<hr />
			<h2>Limpar cache</h2>
			<p>Use esta opção depois de atualizar o plugin ou quando visitantes estiverem vendo uma versão antiga da Loja, do Checkout ou da Área do Cliente.</p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="felipix_clear_cache" />
				<?php wp_nonce_field( 'felipix_clear_cache' ); ?>
				<?php submit_button( 'Limpar caches agora', 'secondary', 'submit', false ); ?>
			</form>
			<p class="description">Limpa o cache interno do WordPress e dos plugins compatíveis. Se houver Cloudflare, hospedagem com cache ou outra CDN, entre no painel desse serviço e faça a limpeza lá também.</p>

			<hr />
			<h2>Como usar</h2>
			<p>Na ativação o plugin já cria automaticamente as páginas <strong>Loja</strong>, <strong>Carrinho</strong>, <strong>Checkout</strong> e <strong>Portal do Cliente</strong> com os shortcodes prontos.</p>
			<ol>
				<li>Informe suas credenciais do Mercado Pago acima e clique em <strong>Salvar configurações</strong>.</li>
				<li>Para permitir que clientes criem conta e acompanhem pedidos, abra <a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"><strong>Configurações gerais</strong></a>, marque <strong>"Qualquer pessoa pode se registrar"</strong> em <strong>Membros</strong> e salve as alterações.</li>
				<li>Crie seus produtos em <strong>Produtos PIX</strong> (menu lateral) e defina preço, imagens (galeria), resumo e estoque.</li>
				<li>A <strong>Loja</strong> (<code>[felipix_products]</code>) já exibe os produtos com o botão "Adicionar ao carrinho".</li>
				<li>O <strong>Carrinho</strong> (<code>[felipix_cart]</code>) lista os itens e leva ao <strong>Checkout</strong> (<code>[felipix_checkout]</code>), onde o cliente preenche os dados e gera o QR Code PIX.</li>
				<li>O <strong>Portal do Cliente</strong> (<code>[felipix_portal_cliente]</code>) permite criar uma conta, entrar e acompanhar os pedidos vinculados. O plugin não usa SMTP nem códigos por e-mail.</li>
				<li>Em <strong>Formulários Personalizados</strong> você adiciona campos extras ao checkout (ex.: observação, tamanho, cor).</li>
				<li>Opcional: use <code>[felipix_checkout id="123"]</code> para exibir um único produto com checkout direto.</li>
			</ol>
		</div>
		<?php
	}

	/** Renderiza a seleção segura de páginas e a política de privacidade. */
	public function render_pages_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$pages = $this->plugin_pages(); $settings = self::all(); $privacy_id = $this->privacy_page_id();
		$notice_is_valid = isset( $_GET['_felipix_notice'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_pages_notice' );
		?>
		<div class="wrap"><h1>Páginas e Privacidade</h1>
		<p>O plugin cria páginas próprias com slug <code>felipix-</code>. Ele nunca substitui, publica ou altera páginas existentes do site, incluindo páginas do BuddyPress.</p>
		<?php if ( $notice_is_valid && ( isset( $_GET['created'] ) || isset( $_GET['privacy_created'] ) ) ) : ?><div class="notice notice-success"><p>Página criada com sucesso. Você pode editá-la normalmente no WordPress.</p></div><?php endif; ?>
		<?php if ( $notice_is_valid && isset( $_GET['privacy_updated'] ) ) : ?><div class="notice notice-success"><p>O modelo completo foi aplicado. Você pode personalizar o texto no editor da página.</p></div><?php endif; ?>
		<table class="widefat striped"><thead><tr><th>Função</th><th>Shortcode</th><th>Página selecionada</th><th>Criar nova</th></tr></thead><tbody>
		<?php foreach ( $pages as $key => $page ) : $selected = isset( $settings[ $page['setting'] ] ) ? absint( $settings[ $page['setting'] ] ) : 0; $field_name = self::OPTION . '[' . sanitize_key( $page['setting'] ) . ']'; $available_pages = get_pages(); ?>
		<tr><td><strong><?php echo esc_html( $page['title'] ); ?></strong></td><td><code><?php echo esc_html( $page['shortcode'] ); ?></code></td><td>
		<form method="post" action="options.php"><?php settings_fields( 'felipix_settings_group' ); ?><input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[page_update_only]" value="1" /><select name="<?php echo esc_attr( $field_name ); ?>"><option value="0">— Nenhuma —</option><?php foreach ( $available_pages as $available_page ) : ?><option value="<?php echo esc_attr( (string) $available_page->ID ); ?>"<?php echo selected( $selected, $available_page->ID, false ); ?>><?php echo esc_html( $available_page->post_title ); ?></option><?php endforeach; ?></select><button class="button" type="submit">Selecionar</button></form>
		</td><td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="felipix_create_plugin_page" /><input type="hidden" name="page_key" value="<?php echo esc_attr( $key ); ?>" /><?php wp_nonce_field( 'felipix_create_plugin_page' ); ?><button class="button button-secondary">Criar página nova</button></form></td></tr>
		<?php endforeach; ?></tbody></table>
		<hr /><h2>Política de Privacidade</h2><p>Cria uma página editável explicando os dados tratados pela loja e pelo Mercado Pago.</p>
		<?php if ( $privacy_id ) : ?><p><a class="button" href="<?php echo esc_url( get_edit_post_link( $privacy_id ) ); ?>">Editar Política de Privacidade</a> <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( get_permalink( $privacy_id ) ); ?>">Ver página</a></p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="felipix_apply_privacy_template" /><?php wp_nonce_field( 'felipix_apply_privacy_template' ); ?><button class="button button-secondary">Aplicar modelo completo à página</button> <span class="description">Substitui o conteúdo atual pelo novo modelo. Faça ajustes depois no editor da página.</span></form><?php else : ?><p class="description">A página anterior não existe mais. Você pode criar novamente o modelo completo abaixo.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="felipix_create_privacy_page" /><?php wp_nonce_field( 'felipix_create_privacy_page' ); ?><button class="button button-primary">Criar página de Política de Privacidade</button></form><?php endif; ?>
		</div><?php
	}

	/**
	 * Adiciona os créditos no rodapé do painel.
	 *
	 * @param string $text Texto atual do rodapé.
	 * @return string
	 */
	public function footer_credits( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'felipix' ) ) {
			return 'Feito com carinho por <a href="' . esc_url( FELIPIX_AUTHOR_URI ) . '" target="_blank" rel="noopener">' . esc_html( FELIPIX_AUTHOR ) . '</a>.';
		}
		return $text;
	}
}
