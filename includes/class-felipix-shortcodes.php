<?php
/**
 * Shortcodes da loja (vitrine, produto e carrinho) + assets e AJAX.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza a loja e o carrinho via shortcode, além do checkout PIX.
 */
class FELIPIX_Shortcodes {

	/**
	 * Construtor: registra hooks.
	 */
	public function __construct() {
		add_shortcode( 'felipix_products', array( $this, 'shortcode_products' ) );
		add_shortcode( 'felipix_checkout', array( $this, 'shortcode_checkout' ) );
		add_shortcode( 'felipix_checkout_novo', array( $this, 'shortcode_checkout' ) );
		add_shortcode( 'felipix_cart', array( $this, 'shortcode_cart' ) );
		add_shortcode( 'felipix_portal_cliente', array( $this, 'shortcode_customer_area' ) );
		add_shortcode( 'felipix_portal_cliente_novo', array( $this, 'shortcode_customer_area' ) );
		add_shortcode( 'felipix_login_cliente', array( $this, 'shortcode_customer_login' ) );
		add_shortcode( 'felipix_login_cliente_novo', array( $this, 'shortcode_customer_login' ) );
		add_shortcode( 'felipix_login_cliente_publico', array( $this, 'shortcode_customer_login' ) );
		add_shortcode( 'felipix_recuperar_senha_cliente', array( $this, 'shortcode_customer_recovery' ) );
		add_shortcode( 'felipix_redefinir_senha_cliente', array( $this, 'shortcode_customer_reset' ) );
		add_shortcode( 'felipix_area_cliente', array( $this, 'shortcode_customer_area' ) );
		add_filter( 'body_class', array( $this, 'checkout_body_class' ) );
		add_filter( 'template_include', array( $this, 'plugin_page_template' ), 99 );
		add_filter( 'the_content', array( $this, 'force_plugin_page_content' ), 1 );
		add_action( 'template_redirect', array( $this, 'disable_public_cache' ), 0 );
		add_action( 'template_redirect', array( $this, 'redirect_legacy_customer_area' ), 1 );
		add_action( 'init', array( $this, 'ensure_customer_login_page' ), 25 );
		add_action( 'init', array( $this, 'ensure_customer_recovery_pages' ), 26 );
		add_action( 'admin_post_felipix_update_customer_profile', array( $this, 'handle_customer_profile_update' ) );
		add_action( 'admin_post_felipix_request_refund', array( $this, 'handle_customer_refund_request' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_felipix_create', array( $this, 'ajax_create' ) );
		add_action( 'wp_ajax_nopriv_felipix_create', array( $this, 'ajax_create' ) );
		add_action( 'wp_ajax_felipix_cart_info', array( $this, 'ajax_cart_info' ) );
		add_action( 'wp_ajax_nopriv_felipix_cart_info', array( $this, 'ajax_cart_info' ) );
		add_action( 'admin_post_felipix_register_customer', array( $this, 'handle_customer_registration' ) );
		add_action( 'admin_post_nopriv_felipix_register_customer', array( $this, 'handle_customer_registration' ) );
		add_action( 'admin_post_felipix_customer_login', array( $this, 'handle_customer_login' ) );
		add_action( 'admin_post_nopriv_felipix_customer_login', array( $this, 'handle_customer_login' ) );
		add_action( 'admin_post_felipix_customer_recovery', array( $this, 'handle_customer_recovery' ) );
		add_action( 'admin_post_nopriv_felipix_customer_recovery', array( $this, 'handle_customer_recovery' ) );
		add_action( 'admin_post_felipix_customer_reset', array( $this, 'handle_customer_reset' ) );
		add_action( 'admin_post_nopriv_felipix_customer_reset', array( $this, 'handle_customer_reset' ) );
	}

	/**
	 * Adiciona uma classe ao body da página de checkout para neutralizar barras laterais do tema.
	 *
	 * @param array $classes Classes atuais do body.
	 * @return array
	 */
	public function checkout_body_class( $classes ) {
		if ( ! is_singular() ) {
			return $classes;
		}

		$post = get_post();
		if ( $this->is_plugin_page( 'checkout' ) ) {
			$classes[] = 'felipix-checkout-page';
		}
		if ( $this->is_plugin_page( 'customer_area' ) ) {
			$classes[] = 'felipix-customer-area-page';
		}

		return $classes;
	}

	/**
	 * Usa um template próprio nas páginas de Checkout e Área do Cliente.
	 * Isso evita que o tema aplique sua barra lateral ou conteúdo antigo a essas páginas.
	 *
	 * @param string $template Template escolhido pelo tema.
	 * @return string
	 */
	public function plugin_page_template( $template ) {
		if ( is_admin() || ! is_singular() ) {
			return $template;
		}

		if ( $this->is_plugin_page( 'checkout' ) || $this->is_plugin_page( 'customer_area' ) || $this->is_plugin_page( 'customer_login' ) ) {
			// Todas as páginas — novas e antigas — usam o template novo, isolado do layout do tema.
			$plugin_template = FELIPIX_DIR . 'templates/checkout-fresh.php';
			if ( $this->is_plugin_page( 'customer_area' ) ) {
				$plugin_template = FELIPIX_DIR . 'templates/customer-portal-fresh.php';
			} elseif ( $this->is_plugin_page( 'customer_login' ) ) {
				$plugin_template = FELIPIX_DIR . 'templates/customer-login-fresh.php';
			}
			if ( file_exists( $plugin_template ) ) {
				return $plugin_template;
			}
		}

		return $template;
	}

	/**
	 * Identifica uma página oficial do plugin, mesmo que seu conteúdo antigo tenha sido alterado.
	 *
	 * @param string $page Tipo da página: checkout ou customer_area.
	 * @return bool
	 */
	private function is_plugin_page( $page ) {
		if ( ! is_singular( 'page' ) ) {
			return false;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( 'checkout' === $page ) {
			$page_id = (int) FELIPIX_Settings::get( 'checkout_page' );
			return ( $page_id === (int) $post->ID && $this->is_managed_plugin_page( $post ) )
				|| has_shortcode( $post->post_content, 'felipix_checkout' )
				|| has_shortcode( $post->post_content, 'felipix_checkout_novo' );
		}

		if ( 'customer_area' === $page ) {
			$page_ids = array(
				(int) get_option( 'felipix_page_customer_portal_fresh' ),
				(int) get_option( 'felipix_page_customer_portal' ),
				(int) get_option( 'felipix_page_customer_area' ),
			);
			return ( in_array( (int) $post->ID, $page_ids, true ) && $this->is_managed_plugin_page( $post ) )
				|| has_shortcode( $post->post_content, 'felipix_portal_cliente_novo' )
				|| has_shortcode( $post->post_content, 'felipix_portal_cliente' )
				|| has_shortcode( $post->post_content, 'felipix_area_cliente' );
		}

		if ( 'customer_login' === $page ) {
			$page_ids = array(
				(int) get_option( 'felipix_page_customer_login_fresh' ),
				(int) get_option( 'felipix_page_customer_login' ),
				(int) get_option( 'felipix_page_customer_login_public' ),
			);
			return ( in_array( (int) $post->ID, $page_ids, true ) && $this->is_managed_plugin_page( $post ) )
				|| has_shortcode( $post->post_content, 'felipix_login_cliente_novo' )
				|| has_shortcode( $post->post_content, 'felipix_login_cliente_publico' )
				|| has_shortcode( $post->post_content, 'felipix_recuperar_senha_cliente' )
				|| has_shortcode( $post->post_content, 'felipix_redefinir_senha_cliente' )
				|| has_shortcode( $post->post_content, 'felipix_login_cliente' );
		}

		return false;
	}

	/**
	 * Verifica se uma página foi criada pelo plugin. Um ID salvo sozinho nunca
	 * é suficiente, pois instalações antigas podem ter guardado uma página de
	 * outro plugin, como a página de Membros do BuddyPress.
	 *
	 * @param WP_Post $post Página atual.
	 * @return bool
	 */
	private function is_managed_plugin_page( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$managed_by = (string) get_post_meta( $post->ID, '_felipix_managed_page', true );
		return 0 === strpos( $managed_by, 'felipix_' );
	}

	/**
	 * Verifica se a página aberta é uma das novas páginas independentes.
	 *
	 * @param string $page Tipo da página.
	 * @return bool
	 */
	private function is_fresh_page( $page ) {
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$options = array(
			'checkout'       => 'felipix_page_checkout_fresh',
			'customer_area'  => 'felipix_page_customer_portal_fresh',
			'customer_login' => 'felipix_page_customer_login_fresh',
		);
		return isset( $options[ $page ] ) && (int) get_option( $options[ $page ] ) === (int) $post->ID;
	}

	/**
	 * Garante a interface atual nas páginas oficiais, sem depender do texto salvo antes da atualização.
	 *
	 * @param string $content Conteúdo da página.
	 * @return string
	 */
	public function force_plugin_page_content( $content ) {
		if ( is_admin() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		if ( $this->is_plugin_page( 'checkout' ) ) {
			return $this->shortcode_checkout( array() );
		}
		return $content;
	}

	/**
	 * Impede que caches públicos sirvam uma versão antiga para visitantes deslogados.
	 *
	 * @return void
	 */
	public function disable_public_cache() {
		if ( is_admin() || ( ! $this->is_plugin_page( 'checkout' ) && ! $this->is_plugin_page( 'customer_area' ) && ! $this->is_plugin_page( 'customer_login' ) ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Required constant recognized by cache plugins.
		}
		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Required constant recognized by cache plugins.
		}
		if ( ! defined( 'DONOTMINIFY' ) ) {
			define( 'DONOTMINIFY', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Required constant recognized by cache plugins.
		}
		nocache_headers();
	}

	/**
	 * Redireciona a URL antiga para o novo portal, criado com uma URL sem cache legado.
	 *
	 * @return void
	 */
	public function redirect_legacy_customer_area() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}

		$current_id = (int) get_queried_object_id();
		$portal_id  = (int) get_option( 'felipix_page_customer_portal_fresh' );
		$login_id   = (int) get_option( 'felipix_page_customer_login_fresh' );
		$checkout_id = (int) get_option( 'felipix_page_checkout_fresh' );
		$legacy_portals = array( (int) get_option( 'felipix_page_customer_area' ), (int) get_option( 'felipix_page_customer_portal' ) );
		$legacy_logins  = array( (int) get_option( 'felipix_page_customer_login' ) );
		$legacy_checkouts = array( (int) get_option( 'felipix_page_checkout' ) );
		if ( $portal_id && in_array( $current_id, $legacy_portals, true ) && $this->is_managed_plugin_page( get_post( $current_id ) ) ) {
			wp_safe_redirect( get_permalink( $portal_id ), 302 );
			exit;
		}
		if ( $login_id && in_array( $current_id, $legacy_logins, true ) && $this->is_managed_plugin_page( get_post( $current_id ) ) ) {
			wp_safe_redirect( get_permalink( $login_id ), 302 );
			exit;
		}
		if ( $checkout_id && in_array( $current_id, $legacy_checkouts, true ) && $current_id !== $checkout_id && $this->is_managed_plugin_page( get_post( $current_id ) ) ) {
			wp_safe_redirect( get_permalink( $checkout_id ), 302 );
			exit;
		}
	}

	/**
	 * Carrega CSS/JS apenas em páginas que usam os shortcodes da loja.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		global $post;

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$has = has_shortcode( $post->post_content, 'felipix_products' )
			|| has_shortcode( $post->post_content, 'felipix_checkout' )
			|| has_shortcode( $post->post_content, 'felipix_cart' )
			|| has_shortcode( $post->post_content, 'felipix_portal_cliente' )
			|| has_shortcode( $post->post_content, 'felipix_login_cliente' )
			|| (int) get_option( 'felipix_privacy_page' ) === (int) $post->ID
			|| $this->is_plugin_page( 'checkout' )
			|| $this->is_plugin_page( 'customer_area' )
			|| $this->is_plugin_page( 'customer_login' );

		if ( ! $has ) {
			return;
		}

		wp_enqueue_style( 'felipix-frontend', FELIPIX_URL . 'assets/css/frontend.css', array(), FELIPIX_VERSION );
		wp_enqueue_script( 'felipix-checkout', FELIPIX_URL . 'assets/js/checkout.js', array(), FELIPIX_VERSION, true );

		$shop_page     = (int) FELIPIX_Settings::get( 'shop_page' );
		$cart_page     = (int) FELIPIX_Settings::get( 'cart_page' );
		$checkout_page = (int) FELIPIX_Settings::get( 'checkout_page' );

		wp_localize_script(
			'felipix-checkout',
			'FELIPIX_CFG',
			array(
				'ajax_url'     => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'felipix_nonce' ),
				'shop_url'     => $shop_page ? get_permalink( $shop_page ) : '',
				'cart_url'     => $cart_page ? get_permalink( $cart_page ) : '',
				'checkout_url' => $checkout_page ? get_permalink( $checkout_page ) : '',
				'i18n'         => array(
					'name'       => 'Seu nome completo',
					'email'      => 'Seu e-mail',
					'doc'        => 'Seu CPF (somente números)',
					'submit'     => 'Gerar QR Code PIX',
					'loading'    => 'Gerando pagamento...',
					'scan'       => 'Escaneie o QR Code no app do seu banco:',
					'copy'       => 'Copiar código PIX',
					'copied'     => 'Código copiado!',
					'pending'    => 'Aguardando confirmação do pagamento...',
					'paid'       => 'Pagamento confirmado! Obrigado. 💚',
					'expected'   => 'Valor a pagar',
					'error'      => 'Não foi possível gerar o PIX. Tente novamente.',
					'ticket'     => 'Abrir comprovante',
					'add'        => 'Adicionar ao carrinho',
					'added'      => 'Adicionado ao carrinho!',
					'view_cart'  => 'Ver carrinho',
					'finalize'   => 'Finalizar compra',
					'empty'      => 'Seu carrinho está vazio.',
					'total'      => 'Total',
					'remove'     => 'Remover',
					'esgotado'   => 'Esgotado',
					'unlimited'  => 'Disponível',
				),
			)
		);
	}

	/**
	 * Shortcode [felipix_products] — vitrine.
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public function shortcode_products( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit' => 24,
			),
			$atts,
			'felipix_products'
		);

		$query = new WP_Query(
			array(
				'post_type'      => FELIPIX_Product::CPT,
				'posts_per_page' => absint( $atts['limit'] ),
				'post_status'    => 'publish',
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		if ( ! $query->have_posts() ) {
			return '<p class="felipix-empty">Nenhum produto cadastrado ainda.</p>';
		}

		ob_start();
		?>
		<div class="felipix-storefront">
			<header class="felipix-storefront__hero">
				<span class="felipix-storefront__eyebrow">Compra simples e segura</span>
				<h2>Encontre o que você procura</h2>
				<p>Escolha seus produtos, monte seu carrinho e pague por PIX em poucos passos.</p>
			</header>
			<div class="felipix-storefront__tools">
				<label class="felipix-storefront__search" for="felipix_product_search">
					<span>Pesquisar produtos</span>
					<input type="search" id="felipix_product_search" placeholder="O que você procura?" data-felipix-product-search />
				</label>
				<p class="felipix-storefront__count" data-felipix-product-count></p>
			</div>
			<div class="felipix-grid">
		<?php
		while ( $query->have_posts() ) {
			$query->the_post();
			echo $this->render_card( get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div></div>';
		wp_reset_postdata();

		return ob_get_clean();
	}

	/**
	 * Shortcode [felipix_checkout] — página de checkout (carrinho completo).
	 * Com o atributo id, exibe um único produto.
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public function shortcode_checkout( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'felipix_checkout'
		);

		$product_id = absint( $atts['id'] );

		// Sem "id": página de checkout do carrinho.
		if ( ! $product_id ) {
			return $this->render_checkout_page();
		}

		$post = get_post( $product_id );

		if ( ! $post || FELIPIX_Product::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
			return '<p class="felipix-empty">Produto não encontrado.</p>';
		}

		return '<div class="felipix-grid felipix-grid--single">' . $this->render_card( $product_id, true ) . '</div>';
	}

	/**
	 * Shortcode [felipix_cart] — página do carrinho.
	 *
	 * @return string
	 */
	public function shortcode_cart() {
		$checkout_page = (int) FELIPIX_Settings::get( 'checkout_page' );
		$checkout_url  = $checkout_page ? get_permalink( $checkout_page ) : '#';

		ob_start();
		?>
		<div class="felipix-cart felipix-cart--page" data-felipix-cart>
			<h3 class="felipix-cart__title">Seu carrinho</h3>
			<div class="felipix-cart__items" data-felipix-cart-items></div>
			<p class="felipix-empty" data-felipix-cart-empty hidden>Seu carrinho está vazio.</p>

			<div class="felipix-cart__footer" data-felipix-cart-footer hidden>
				<div class="felipix-cart__total">
					Total: <span data-felipix-cart-total></span>
				</div>
				<a class="felipix-btn" data-felipix-go-checkout href="<?php echo esc_url( $checkout_url ); ?>"><?php echo esc_html( 'Finalizar compra' ); ?></a>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renderiza a página de checkout (resumo do carrinho + dados + PIX).
	 *
	 * @return string
	 */
	public function render_checkout_page() {
		ob_start();
		?>
		<div class="felipix-cart felipix-checkout felipix-cart--page" data-felipix-cart>
			<h3 class="felipix-cart__title">Finalizar compra</h3>
			<div class="felipix-cart__items" data-felipix-cart-items></div>
			<p class="felipix-empty" data-felipix-cart-empty hidden>Seu carrinho está vazio.</p>

			<div class="felipix-cart__footer" data-felipix-cart-footer hidden>
				<div class="felipix-cart__total">
					Total: <span data-felipix-cart-total></span>
				</div>

				<form class="felipix-form" data-felipix-cart-form>
					<label for="felipix_c_name"><?php echo esc_html( 'Seu nome completo' ); ?></label>
					<input type="text" id="felipix_c_name" name="name" placeholder="Seu nome completo" />
					<label for="felipix_c_email"><?php echo esc_html( 'Seu e-mail' ); ?></label>
					<input type="email" id="felipix_c_email" name="email" placeholder="Seu e-mail" />
					<label for="felipix_c_doc"><?php echo esc_html( 'Seu CPF (somente números)' ); ?></label>
					<input type="text" id="felipix_c_doc" name="doc" inputmode="numeric" maxlength="11" placeholder="Seu CPF (somente números)" />
					<?php if ( ! is_user_logged_in() && get_option( 'users_can_register' ) ) : ?>
						<div class="felipix-account-create">
							<h4>Crie sua conta para acompanhar pedidos</h4>
							<p>Opcional: escolha uma senha e sua conta será criada ao finalizar a compra. Depois, entre na Área do Cliente para acompanhar seus pedidos.</p>
							<label for="felipix_c_account_password">Senha da conta</label>
							<input type="password" id="felipix_c_account_password" name="account_password" minlength="8" autocomplete="new-password" placeholder="Mínimo de 8 caracteres" />
						</div>
					<?php elseif ( ! is_user_logged_in() ) : ?>
						<p class="felipix-area__hint">O cadastro de clientes está desativado neste site. Peça ao responsável pela loja para ativá-lo.</p>
					<?php endif; ?>

					<div class="felipix-shipping" data-felipix-shipping hidden>
						<h4 class="felipix-shipping__title">Endereço de entrega</h4>
						<label for="felipix_s_name">Nome do destinatário</label>
						<input type="text" id="felipix_s_name" name="shipping_name" placeholder="Nome do destinatário" />
						<label for="felipix_s_address">Endereço (rua, avenida)</label>
						<input type="text" id="felipix_s_address" name="shipping_address" placeholder="Rua, avenida..." />
						<div class="felipix-shipping__row">
							<div>
								<label for="felipix_s_number">Número</label>
								<input type="text" id="felipix_s_number" name="shipping_number" placeholder="Número" />
							</div>
							<div>
								<label for="felipix_s_complement">Complemento</label>
								<input type="text" id="felipix_s_complement" name="shipping_complement" placeholder="Apto, bloco..." />
							</div>
						</div>
						<div class="felipix-shipping__row">
							<div>
								<label for="felipix_s_neighborhood">Bairro</label>
								<input type="text" id="felipix_s_neighborhood" name="shipping_neighborhood" placeholder="Bairro" />
							</div>
							<div>
								<label for="felipix_s_zip">CEP</label>
								<input type="text" id="felipix_s_zip" name="shipping_zip" placeholder="00000-000" />
							</div>
						</div>
						<div class="felipix-shipping__row">
							<div>
								<label for="felipix_s_city">Cidade</label>
								<input type="text" id="felipix_s_city" name="shipping_city" placeholder="Cidade" />
							</div>
							<div>
								<label for="felipix_s_state">UF</label>
								<input type="text" id="felipix_s_state" name="shipping_state" maxlength="2" placeholder="UF" />
							</div>
						</div>
						<label for="felipix_s_phone">Telefone para contato</label>
						<input type="text" id="felipix_s_phone" name="shipping_phone" placeholder="(00) 00000-0000" />
					</div>

					<?php $this->render_custom_fields(); ?>
					<?php $this->render_payment_method_selector(); ?>
					<button type="submit" class="felipix-btn" data-felipix-cart-submit>Continuar para pagamento seguro</button>
					<div class="felipix-status" data-felipix-cart-status></div>
				</form>
			</div>

			<div data-felipix-cart-result></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Mostra apenas os meios que o administrador habilitou. A mesma lista é
	 * conferida no AJAX antes de qualquer chamada à API.
	 *
	 * @return void
	 */
	private function render_payment_method_selector() {
		$methods = FELIPIX_MercadoPago::enabled_payment_methods();
		$labels  = array(
			'pix'         => array( 'PIX', 'Pagamento instantâneo no site com QR Code e copia e cola.' ),
			'credit_card' => array( 'Cartão', 'Crédito, débito quando disponível e parcelas definidas pelo Mercado Pago.' ),
			'boleto'      => array( 'Boleto bancário', 'O boleto será emitido pelo Mercado Pago no ambiente seguro.' ),
		);
		if ( empty( $methods ) ) {
			echo '<p class="felipix-status felipix-status--error">Nenhuma forma de pagamento está disponível. Avise o responsável pela loja.</p>';
			return;
		}
		?>
		<fieldset class="felipix-payment-methods"><legend>Como deseja pagar?</legend>
			<?php foreach ( $methods as $index => $method ) : ?>
				<label class="felipix-payment-method">
					<input type="radio" name="payment_method" value="<?php echo esc_attr( $method ); ?>" <?php checked( 0, $index ); ?> />
					<span><strong><?php echo esc_html( $labels[ $method ][0] ); ?></strong><small><?php echo esc_html( $labels[ $method ][1] ); ?></small></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Renderiza os campos personalizados do checkout (configurados no painel).
	 *
	 * @return void
	 */
	private function render_custom_fields() {
		$fields = FELIPIX_Fields::get_fields();
		if ( empty( $fields ) ) {
			return;
		}

		foreach ( $fields as $field ) {
			$label    = isset( $field['label'] ) ? $field['label'] : '';
			$type     = isset( $field['type'] ) ? $field['type'] : 'text';
			$required = ! empty( $field['required'] );
			if ( '' === $label ) {
				continue;
			}

			echo '<label>' . esc_html( $label ) . ( $required ? ' *' : '' ) . '</label>';
			$attrs = ' data-felipix-cf data-label="' . esc_attr( $label ) . '"' . ( $required ? ' data-required="1"' : '' );

			switch ( $type ) {
				case 'textarea':
					echo '<textarea' . $attrs . ' rows="3"></textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					break;
				case 'select':
					echo '<select' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<option value="">— Selecione —</option>';
					foreach ( FELIPIX_Fields::get_options( $field ) as $option ) {
						echo '<option value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
					}
					echo '</select>';
					break;
				case 'checkbox':
					echo '<label class="felipix-cf-checkbox"><input type="checkbox"' . $attrs . ' value="Sim" /> ' . esc_html( $label ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					break;
				default:
					echo '<input type="text"' . $attrs . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	/**
	 * Shortcode [felipix_area_cliente] — portal de conta do cliente.
	 *
	 * @return string
	 */
	public function shortcode_customer_area() {
		$inline_style = $this->customer_inline_style();
		if ( is_user_logged_in() ) {
			$user   = wp_get_current_user();
			$orders = FELIPIX_Orders::get_by_user( $user->ID );
			$labels = FELIPIX_Orders::status_labels();

			ob_start();
			?>
			<div id="felipix-customer-portal" class="felipix-area felipix-area--account felipix-area--portal">
				<div class="felipix-portal__brand"><span class="felipix-portal__mark">✓</span><span>Portal do Cliente</span></div>
				<h2 class="felipix-area__title">Minha conta</h2>
				<p class="felipix-area__hint">Você está conectado como <strong><?php echo esc_html( $user->user_email ); ?></strong>. Estes são os pedidos vinculados à sua conta.</p>
				<div class="felipix-area__results">
					<h3>Dados da conta</h3>
					<form class="felipix-form felipix-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="felipix_update_customer_profile" />
						<?php wp_nonce_field( 'felipix_update_customer_profile' ); ?>
						<label>Nome</label><input type="text" name="name" value="<?php echo esc_attr( $user->display_name ); ?>" required />
						<label>E-mail</label><input type="email" name="email" value="<?php echo esc_attr( $user->user_email ); ?>" required />
						<label>Endereço</label><input type="text" name="address" value="<?php echo esc_attr( get_user_meta( $user->ID, 'felipix_address', true ) ); ?>" placeholder="Rua, número, complemento" />
						<label>Cidade</label><input type="text" name="city" value="<?php echo esc_attr( get_user_meta( $user->ID, 'felipix_city', true ) ); ?>" />
						<label>CEP</label><input type="text" name="zip" value="<?php echo esc_attr( get_user_meta( $user->ID, 'felipix_zip', true ) ); ?>" />
						<label>Nova senha <small>(deixe em branco para manter)</small></label><input type="password" name="password" minlength="8" autocomplete="new-password" />
						<button type="submit" class="felipix-btn">Salvar meus dados</button>
					</form>
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect status; it does not modify or expose data. ?>
					<?php if ( isset( $_GET['felipix_profile_updated'] ) ) : ?><p class="felipix-status is-paid">Dados atualizados com sucesso.</p><?php endif; ?>
					<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect status; it does not modify or expose data. ?>
					<?php if ( isset( $_GET['felipix_profile_error'] ) ) : ?><p class="felipix-status is-error">Não foi possível atualizar os dados. Confira o e-mail e a senha.</p><?php endif; ?>
					<h3>Meus pedidos</h3>
					<?php if ( empty( $orders ) ) : ?>
						<p class="felipix-empty">Nenhum pedido encontrado para esta conta.</p>
					<?php else : ?>
						<?php foreach ( $orders as $order ) : ?>
							<div class="felipix-area__order">
								<div class="felipix-area__order-head">
									<strong>Pedido <?php echo esc_html( $order['order_key'] ); ?></strong>
									<span class="felipix-area__badge<?php echo 'paid' === $order['status'] ? ' is-paid' : ''; ?>"><?php echo esc_html( isset( $labels[ $order['status'] ] ) ? $labels[ $order['status'] ] : $order['status'] ); ?></span>
								</div>
								<?php if ( ! empty( $order['description'] ) ) : ?><div class="felipix-area__order-desc"><?php echo esc_html( $order['description'] ); ?></div><?php endif; ?>
								<div class="felipix-area__order-meta"><span>R$ <?php echo esc_html( number_format( (float) $order['amount'], 2, ',', '.' ) ); ?></span><span><?php echo esc_html( $order['created_at'] ); ?></span></div>
								<?php if ( ! empty( $order['shipping_address'] ) ) : ?>
									<div class="felipix-area__delivery"><strong>Entrega:</strong> <?php echo esc_html( isset( FELIPIX_Orders::fulfillment_labels()[ $order['fulfillment_status'] ] ) ? FELIPIX_Orders::fulfillment_labels()[ $order['fulfillment_status'] ] : 'Em preparação' ); ?><?php if ( ! empty( $order['tracking_location'] ) ) : ?><br /><strong>Onde está:</strong> <?php echo esc_html( $order['tracking_location'] ); ?><?php endif; ?><?php if ( ! empty( $order['tracking_code'] ) ) : ?><br /><strong>Rastreio:</strong> <?php echo esc_html( $order['tracking_code'] ); ?><?php endif; ?><?php if ( ! empty( $order['tracking_note'] ) ) : ?><br /><?php echo esc_html( $order['tracking_note'] ); ?><?php endif; ?></div>
								<?php endif; ?>
								<?php if ( 'paid' === $order['status'] ) : ?>
									<form class="felipix-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="felipix_request_refund" />
										<input type="hidden" name="order_id" value="<?php echo esc_attr( (string) $order['id'] ); ?>" />
										<?php wp_nonce_field( 'felipix_request_refund_' . (int) $order['id'] ); ?>
										<label>Motivo do reembolso</label><textarea name="note" rows="2" required></textarea>
										<button type="submit" class="felipix-btn">Solicitar reembolso</button>
									</form>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<p><a class="felipix-area__account-link" href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>">Sair da conta</a></p>
			</div>
			<?php
			return $inline_style . ob_get_clean();
		}

		ob_start();
		?>
		<div id="felipix-customer-portal" class="felipix-area felipix-area--portal">
			<div class="felipix-portal__brand"><span class="felipix-portal__mark">✓</span><span>Portal do Cliente</span></div>
			<h2 class="felipix-area__title">Acompanhe suas compras</h2>
			<p class="felipix-area__hint">Crie sua conta ou entre para acompanhar seus pedidos. Esta área não usa código por e-mail.</p>
			<p class="felipix-area__account-note">Já possui uma conta? Entre para ver pedidos, pagamentos e entrega.</p>
			<a class="felipix-btn felipix-login-link" href="<?php echo esc_url( $this->customer_login_url() ); ?>">Entrar para acessar seus pedidos</a>
			<?php $this->render_customer_registration_notice(); ?>
			<?php if ( get_option( 'users_can_register' ) ) : ?>
				<div class="felipix-account-register">
					<h4>Não possui conta? Crie agora</h4>
					<p>Defina uma senha para acessar e acompanhar suas próximas compras.</p>
				<form class="felipix-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="felipix_register_customer" />
					<?php wp_nonce_field( 'felipix_register_customer' ); ?>
					<label for="felipix_account_name">Seu nome</label>
					<input type="text" id="felipix_account_name" name="name" required />
					<label for="felipix_account_email">Seu e-mail</label>
					<input type="email" id="felipix_account_email" name="email" required />
					<label for="felipix_account_password">Senha</label>
					<input type="password" id="felipix_account_password" name="password" minlength="8" autocomplete="new-password" required />
					<button type="submit" class="felipix-btn">Criar minha conta</button>
				</form>
				</div>
			<?php else : ?>
				<p class="felipix-status is-error">O cadastro de novos clientes está desativado. Entre em contato com a loja ou tente novamente mais tarde.</p>
			<?php endif; ?>
		</div>
		<?php
		return $inline_style . ob_get_clean();
	}

	/** Atualiza os dados do próprio cliente conectado. */
	public function handle_customer_profile_update() {
		if ( ! is_user_logged_in() ) { wp_die( 'Acesso não autorizado.' ); }
		check_admin_referer( 'felipix_update_customer_profile' );
		$user_id = get_current_user_id();
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must not be altered before WordPress hashes it.
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$data = array( 'ID' => $user_id, 'user_email' => $email, 'display_name' => $name, 'nickname' => $name );
		if ( '' !== $password ) { $data['user_pass'] = $password; }
		$updated = is_email( $email ) && '' !== $name && ( '' === $password || strlen( $password ) >= 8 ) ? wp_update_user( $data ) : new WP_Error( 'invalid_profile' );
		$redirect = $this->customer_portal_url();
		if ( is_wp_error( $updated ) ) { wp_safe_redirect( add_query_arg( 'felipix_profile_error', '1', $redirect ) ); exit; }
		foreach ( array( 'address', 'city', 'zip' ) as $field ) { update_user_meta( $user_id, 'felipix_' . $field, isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '' ); }
		wp_safe_redirect( add_query_arg( 'felipix_profile_updated', '1', $redirect ) ); exit;
	}

	/** Registra uma solicitação de reembolso para o pedido do próprio cliente. */
	public function handle_customer_refund_request() {
		if ( ! is_user_logged_in() ) { wp_die( 'Acesso não autorizado.' ); }
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		check_admin_referer( 'felipix_request_refund_' . $order_id );
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		FELIPIX_Orders::request_refund( $order_id, get_current_user_id(), $note );
		wp_safe_redirect( add_query_arg( 'felipix_refund_requested', '1', $this->customer_portal_url() ) ); exit;
	}

	/**
	 * Shortcode [felipix_login_cliente] — login exclusivo da área de clientes.
	 *
	 * @return string
	 */
	public function shortcode_customer_login() {
		$inline_style = $this->customer_inline_style();
		// Não depende de permalink ou de uma página extra: o botão amarelo abre
		// a recuperação na própria página pública de login.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public route selector; it does not change data.
		if ( isset( $_GET['felipix_account_view'] ) && 'recovery' === sanitize_key( wp_unslash( $_GET['felipix_account_view'] ) ) ) {
			return $this->shortcode_customer_recovery();
		}
		if ( is_user_logged_in() ) {
			return $inline_style . '<div id="felipix-customer-login" class="felipix-area felipix-area--portal"><div class="felipix-portal__brand"><span class="felipix-portal__mark">✓</span><span>Minha conta</span></div><h2 class="felipix-area__title">Você já está conectado</h2><p class="felipix-area__hint">Acesse seus pedidos e acompanhe suas compras.</p><p><a class="felipix-btn" href="' . esc_url( $this->customer_portal_url() ) . '">Ir para meus pedidos</a></p></div>';
		}

		ob_start();
		?>
		<div id="felipix-customer-login" class="felipix-area felipix-area--portal">
			<div class="felipix-portal__brand"><span class="felipix-portal__mark">✓</span><span>Portal do Cliente</span></div>
			<h2 class="felipix-area__title">Que bom ter você de volta</h2>
			<p class="felipix-area__hint">Entre para acompanhar pedidos, pagamentos e informações de entrega.</p>
			<?php $this->render_customer_login_notice(); ?>
			<form class="felipix-form felipix-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="felipix_customer_login" />
				<?php wp_nonce_field( 'felipix_customer_login' ); ?>
				<label for="felipix_login_email">E-mail</label>
				<input type="email" id="felipix_login_email" name="email" autocomplete="email" required />
				<label for="felipix_login_password">Senha</label>
				<input type="password" id="felipix_login_password" name="password" autocomplete="current-password" required />
				<label class="felipix-portal__remember"><input type="checkbox" name="remember" value="1" /> Manter minha sessão conectada</label>
				<button type="submit" class="felipix-btn">Entrar na minha conta</button>
				<a class="felipix-forgot-password" href="<?php echo esc_url( $this->customer_recovery_url() ); ?>">Esqueci minha senha</a>
			</form>
			<p class="felipix-portal__footer">Ainda não possui conta? <a href="<?php echo esc_url( $this->customer_portal_url() ); ?>">Criar minha conta</a></p>
		</div>
		<?php
		return $inline_style . ob_get_clean();
	}

	/**
	 * Retorna a URL do portal do cliente.
	 *
	 * @return string
	 */
	private function customer_portal_url() {
		$page_id = (int) FELIPIX_Settings::get( 'customer_portal_page' );
		if ( ! $page_id ) {
			$page_id = (int) get_option( 'felipix_page_customer_portal_fresh' );
		}
		return $page_id ? get_permalink( $page_id ) : home_url( '/' );
	}

	/**
	 * Retorna a URL da página exclusiva de login do cliente.
	 *
	 * @return string
	 */
	private function customer_login_url() {
		$page_id = (int) FELIPIX_Settings::get( 'customer_login_page' );
		if ( ! $page_id ) {
			$page_id = $this->ensure_customer_login_page();
		}
		if ( ! $page_id ) {
			$page_id = (int) get_option( 'felipix_page_customer_login_fresh' );
		}
		return $page_id ? get_permalink( $page_id ) : $this->customer_portal_url();
	}

	/**
	 * URL pública de recuperação de senha.
	 *
	 * @return string
	 */
	private function customer_recovery_url() {
		// A página/shortcode de recuperação também é criada automaticamente,
		// mas esta URL usa a tela de login como rota principal. Assim o botão
		// continua funcionando mesmo que o tema, cache ou permalinks bloqueiem
		// páginas auxiliares recém-criadas.
		$page_id = (int) FELIPIX_Settings::get( 'customer_recovery_page' );
		if ( ! $page_id ) {
			$page_id = $this->ensure_customer_account_page( 'recovery' );
		}
		return $page_id ? get_permalink( $page_id ) : add_query_arg( 'felipix_account_view', 'recovery', $this->customer_login_url() );
	}

	/**
	 * Retorna ou cria páginas auxiliares da conta do cliente.
	 *
	 * @param string $type recovery ou reset.
	 * @return int
	 */
	private function ensure_customer_account_page( $type ) {
		$pages = array(
			'recovery' => array( 'option' => 'felipix_page_customer_recovery', 'slug' => 'recuperar-senha', 'title' => 'Recuperar Senha', 'shortcode' => '[felipix_recuperar_senha_cliente]' ),
			'reset'    => array( 'option' => 'felipix_page_customer_reset', 'slug' => 'redefinir-senha', 'title' => 'Redefinir Senha', 'shortcode' => '[felipix_redefinir_senha_cliente]' ),
		);
		if ( ! isset( $pages[ $type ] ) ) {
			return 0;
		}
		$page = $pages[ $type ];
		$page_id = (int) get_option( $page['option'] );
		if ( $page_id && 'trash' !== get_post_status( $page_id ) && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}
		$existing = get_page_by_path( $page['slug'], OBJECT, 'page' );
		if ( $existing ) {
			// Nunca transforma conteúdo de outra pessoa em uma página do plugin.
			$page_id = false !== strpos( $existing->post_content, $page['shortcode'] ) ? (int) $existing->ID : 0;
		}
		if ( ! $page_id ) {
			$page_id = wp_insert_post( array( 'post_title' => $page['title'], 'post_name' => 'felipix-' . $page['slug'], 'post_content' => $page['shortcode'], 'post_status' => 'publish', 'post_type' => 'page', 'comment_status' => 'closed', 'ping_status' => 'closed' ) );
		} else {
			update_post_meta( $page_id, '_felipix_managed_page', sanitize_key( $page['option'] ) );
		}
		if ( ! is_wp_error( $page_id ) && $page_id ) {
			update_post_meta( $page_id, '_felipix_managed_page', sanitize_key( $page['option'] ) );
			update_option( $page['option'], (int) $page_id );
			return (int) $page_id;
		}
		return 0;
	}

	/**
	 * Formulário público para solicitar recuperação de senha.
	 *
	 * @return string
	 */
	public function shortcode_customer_recovery() {
		$style = $this->customer_inline_style();
		ob_start();
		?>
		<div id="felipix-customer-login" class="felipix-area felipix-area--portal">
			<div class="felipix-portal__brand"><span class="felipix-portal__mark">?</span><span>Recuperar senha</span></div>
			<h2 class="felipix-area__title">Esqueceu sua senha?</h2>
			<p class="felipix-area__hint">Informe o e-mail da sua conta. Enviaremos um link seguro para você criar uma nova senha.</p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public post-redirect status. ?>
			<?php if ( isset( $_GET['felipix_assistance_requested'] ) && 'sent' === sanitize_key( wp_unslash( $_GET['felipix_assistance_requested'] ) ) ) : ?>
				<p class="felipix-status is-paid">Se existir uma conta com este e-mail, sua solicitação foi registrada e o aviso foi enviado ao e-mail administrativo do dono da loja.</p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public post-redirect status. ?>
			<?php elseif ( isset( $_GET['felipix_assistance_requested'] ) ) : ?>
				<p class="felipix-status is-error">Se existir uma conta com este e-mail, sua solicitação foi registrada no painel da loja, mas o aviso por e-mail ao dono não foi enviado. O dono ainda pode atender o pedido em “Solicitações de senha” no painel.</p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public post-redirect status. ?>
			<?php elseif ( isset( $_GET['felipix_recovery_sent'] ) ) : ?>
				<p class="felipix-status is-paid">Se existir uma conta com este e-mail, enviamos as instruções de recuperação.</p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public post-redirect status. ?>
			<?php elseif ( isset( $_GET['felipix_recovery_error'] ) ) : ?>
				<p class="felipix-status is-error">Não foi possível enviar o e-mail de recuperação. Você pode solicitar uma nova senha diretamente ao dono da loja abaixo.</p>
				<form class="felipix-form felipix-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="felipix_request_password_assistance" />
					<?php wp_nonce_field( 'felipix_request_password_assistance' ); ?>
					<label for="felipix_assistance_email">E-mail da sua conta</label>
					<input type="email" id="felipix_assistance_email" name="email" autocomplete="email" required />
					<button type="submit" class="felipix-btn">Solicitar nova senha ao dono da loja</button>
				</form>
			<?php endif; ?>
			<form class="felipix-form felipix-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="felipix_customer_recovery" />
				<?php wp_nonce_field( 'felipix_customer_recovery' ); ?>
				<label for="felipix_recovery_email">E-mail</label>
				<input type="email" id="felipix_recovery_email" name="email" autocomplete="email" required />
				<button type="submit" class="felipix-btn">Enviar link de recuperação</button>
			</form>
			<p class="felipix-portal__footer"><a href="<?php echo esc_url( $this->customer_login_url() ); ?>">Voltar para o login</a></p>
		</div>
		<?php
		return $style . ob_get_clean();
	}

	/**
	 * Formulário público para definir a nova senha.
	 *
	 * @return string
	 */
	public function shortcode_customer_reset() {
		$style = $this->customer_inline_style();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public password-reset key validated by check_password_reset_key() below.
		$login = isset( $_GET['login'] ) ? sanitize_user( wp_unslash( $_GET['login'] ), true ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public password-reset key validated by check_password_reset_key() below.
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$user  = ( $login && $key ) ? check_password_reset_key( $key, $login ) : new WP_Error( 'invalid_key' );
		if ( is_wp_error( $user ) ) {
			return $style . '<div id="felipix-customer-login" class="felipix-area felipix-area--portal"><h2 class="felipix-area__title">Link inválido ou expirado</h2><p class="felipix-area__hint">Solicite um novo link de recuperação para continuar.</p><a class="felipix-btn" href="' . esc_url( $this->customer_recovery_url() ) . '">Recuperar senha</a></div>';
		}
		ob_start();
		?>
		<div id="felipix-customer-login" class="felipix-area felipix-area--portal"><div class="felipix-portal__brand"><span class="felipix-portal__mark">✓</span><span>Nova senha</span></div><h2 class="felipix-area__title">Crie uma nova senha</h2><p class="felipix-area__hint">Escolha uma senha forte com pelo menos 8 caracteres.</p><form class="felipix-form felipix-portal__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="felipix_customer_reset" /><input type="hidden" name="login" value="<?php echo esc_attr( $login ); ?>" /><input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>" /><?php wp_nonce_field( 'felipix_customer_reset' ); ?><label for="felipix_reset_password">Nova senha</label><input type="password" id="felipix_reset_password" name="password" minlength="8" autocomplete="new-password" required /><button type="submit" class="felipix-btn">Salvar nova senha</button></form></div>
		<?php
		return $style . ob_get_clean();
	}

	/**
	 * Garante que a página de login público exista, mesmo em instalações atualizadas antigas.
	 *
	 * @return int ID da página.
	 */
	public function ensure_customer_login_page() {
		$page_id = (int) get_option( 'felipix_page_customer_login_public' );
		if ( $page_id && 'trash' !== get_post_status( $page_id ) && 'page' === get_post_type( $page_id ) ) {
			return $page_id;
		}

		$existing = get_page_by_path( 'login-cliente', OBJECT, 'page' );
		if ( $existing ) {
			$page_id = false !== strpos( $existing->post_content, '[felipix_login_cliente_publico]' ) ? (int) $existing->ID : 0;
		}
		if ( ! $page_id ) {
			$page_id = wp_insert_post(
				array(
					'post_title'     => 'Login do Cliente',
					'post_name'      => 'felipix-login-cliente',
					'post_content'   => '[felipix_login_cliente_publico]',
					'post_status'    => 'publish',
					'post_type'      => 'page',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				)
			);
		} else {
			update_post_meta( $page_id, '_felipix_managed_page', 'felipix_page_customer_login_public' );
		}

		if ( ! is_wp_error( $page_id ) && $page_id ) {
			update_post_meta( $page_id, '_felipix_managed_page', 'felipix_page_customer_login_public' );
			update_option( 'felipix_page_customer_login_public', (int) $page_id );
			return (int) $page_id;
		}

		return 0;
	}

	/**
	 * Cria ou repara as duas páginas de recuperação em instalações já existentes.
	 *
	 * @return void
	 */
	public function ensure_customer_recovery_pages() {
		$this->ensure_customer_account_page( 'recovery' );
		$this->ensure_customer_account_page( 'reset' );
	}

	/**
	 * Estilo autossuficiente, inclusive quando o shortcode estiver em uma página criada pelo usuário.
	 *
	 * @return string
	 */
	private function customer_inline_style() {
		return '';
	}

	/**
	 * Renderiza o card/slide de um produto.
	 *
	 * @param int  $product_id ID do produto.
	 * @param bool $single     Se é a exibição de um único produto (detalhe).
	 * @return string
	 */
	public function render_card( $product_id, $single = false ) {
		$price             = FELIPIX_Product::get_price( $product_id );
		$old_price         = FELIPIX_Product::get_old_price( $product_id );
		$installments      = FELIPIX_Product::get_installments( $product_id );
		$installments_mode = FELIPIX_Product::get_installments_mode( $product_id );
		if ( $price <= 0 ) {
			return '';
		}

		$stock     = FELIPIX_Product::get_stock( $product_id );
		$sold_out  = ( null !== $stock && $stock <= 0 );
		$max       = ( null === $stock ) ? 0 : $stock;
		$images    = FELIPIX_Product::get_gallery_urls( $product_id, $single ? 'large' : 'medium' );
		$desc      = FELIPIX_Product::get_short_desc( $product_id );
		$title     = get_the_title( $product_id );
		$type      = FELIPIX_Product::get_type( $product_id );
		$type_label = 'digital' === $type ? 'Digital' : 'Físico';

		ob_start();
		?>
		<div class="felipix-card<?php echo $single ? ' felipix-card--single' : ''; ?>" data-felipix-product="<?php echo esc_attr( $product_id ); ?>" data-felipix-product-search-text="<?php echo esc_attr( strtolower( $title . ' ' . $desc . ' ' . $type_label ) ); ?>">
			<?php if ( $images ) : ?>
				<div class="felipix-slider" data-felipix-slider>
					<div class="felipix-slider__track">
						<?php foreach ( $images as $index => $url ) : ?>
							<img class="felipix-slider__img<?php echo 0 === $index ? ' is-active' : ''; ?>"
								src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
						<?php endforeach; ?>
					</div>
					<?php if ( count( $images ) > 1 ) : ?>
						<button type="button" class="felipix-slider__nav felipix-slider__nav--prev" data-felipix-slide="prev" aria-label="Anterior">&lsaquo;</button>
						<button type="button" class="felipix-slider__nav felipix-slider__nav--next" data-felipix-slide="next" aria-label="Próximo">&rsaquo;</button>
						<div class="felipix-slider__dots">
							<?php foreach ( $images as $index => $url ) : ?>
								<button type="button" class="felipix-slider__dot<?php echo 0 === $index ? ' is-active' : ''; ?>" data-felipix-dot="<?php echo esc_attr( $index ); ?>" aria-label="Ir para imagem <?php echo esc_attr( $index + 1 ); ?>"></button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<h3 class="felipix-card__title"><?php echo esc_html( $title ); ?>
				<span class="felipix-card__type felipix-card__type--<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $type_label ); ?></span>
			</h3>
			<div class="felipix-card__desc"><?php echo esc_html( $desc ); ?></div>
			<?php if ( $single ) : ?>
				<div class="felipix-card__content"><?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress content filter. ?><?php echo wp_kses_post( apply_filters( 'the_content', get_post_field( 'post_content', $product_id ) ) ); ?></div>
			<?php endif; ?>
			<div class="felipix-card__price">
				<?php if ( $old_price > 0 ) : ?>
					<span class="felipix-card__old-price">De R$ <?php echo esc_html( number_format( $old_price, 2, ',', '.' ) ); ?></span>
				<?php endif; ?>
				<span class="felipix-card__current-price">R$ <?php echo esc_html( number_format( $price, 2, ',', '.' ) ); ?></span>
			</div>
			<?php if ( $old_price > 0 ) : ?>
				<p class="felipix-card__saving">Você economiza R$ <?php echo esc_html( number_format( $old_price - $price, 2, ',', '.' ) ); ?> (<?php echo esc_html( number_format( ( ( $old_price - $price ) / $old_price ) * 100, 0 ) ); ?>% OFF)</p>
			<?php endif; ?>
			<?php if ( $installments > 1 ) : ?>
				<div class="felipix-card__installments" data-felipix-installments data-price="<?php echo esc_attr( number_format( $price, 2, '.', '' ) ); ?>">
					<span class="felipix-card__installments-label">Cartão em breve:</span>
					<?php if ( 'choice' === $installments_mode ) : ?>
						<label>Escolha as parcelas
							<select data-felipix-installment-choice aria-label="Escolha a quantidade de parcelas">
								<?php for ( $installment = 1; $installment <= $installments; $installment++ ) : ?>
									<option value="<?php echo esc_attr( $installment ); ?>"><?php echo esc_html( $installment ); ?>x de R$ <?php echo esc_html( number_format( $price / $installment, 2, ',', '.' ) ); ?></option>
								<?php endfor; ?>
							</select>
						</label>
					<?php else : ?>
						<strong><?php echo esc_html( $installments ); ?>x de R$ <?php echo esc_html( number_format( $price / $installments, 2, ',', '.' ) ); ?> sem juros</strong>
					<?php endif; ?>
					<small>Disponível quando o cartão de crédito for adicionado. Hoje, o pagamento é via PIX à vista.</small>
				</div>
			<?php endif; ?>

			<?php if ( $sold_out ) : ?>
				<div class="felipix-card__stock felipix-card__stock--out">Esgotado</div>
				<button type="button" class="felipix-btn" disabled>Esgotado</button>
			<?php else : ?>
				<?php if ( null !== $stock ) : ?>
					<div class="felipix-card__stock"><?php echo esc_html( $stock ); ?> em estoque</div>
				<?php endif; ?>
				<div class="felipix-qty">
					<button type="button" data-felipix-minus aria-label="Diminuir">&minus;</button>
					<input type="number" value="1" min="1" <?php echo $max ? 'max="' . esc_attr( $max ) . '"' : ''; ?> data-felipix-qty-input />
					<button type="button" data-felipix-plus aria-label="Aumentar">&plus;</button>
				</div>
				<button type="button" class="felipix-btn"
					data-felipix-add
					data-id="<?php echo esc_attr( $product_id ); ?>"
					data-title="<?php echo esc_attr( $title ); ?>"
					data-price="<?php echo esc_attr( number_format( $price, 2, '.', '' ) ); ?>"
					data-max="<?php echo esc_attr( $max ); ?>">
					Adicionar ao carrinho
				</button>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Valida os itens enviados e devolve os dados confiáveis (preços do servidor).
	 *
	 * @param array $raw Itens brutos [{id, qty}].
	 * @return array|WP_Error { items, total }
	 */
	private function resolve_items( $raw ) {
		$resolved = array();
		$total    = 0.0;

		foreach ( (array) $raw as $item ) {
			$id  = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$qty = isset( $item['qty'] ) ? absint( $item['qty'] ) : 1;
			if ( ! $id || $qty < 1 ) {
				continue;
			}

			$post = get_post( $id );
			if ( ! $post || FELIPIX_Product::CPT !== $post->post_type || 'publish' !== $post->post_status ) {
				continue;
			}

			$price = FELIPIX_Product::get_price( $id );
			if ( $price <= 0 ) {
				continue;
			}

			$stock = FELIPIX_Product::get_stock( $id );
			if ( null !== $stock ) {
				if ( $stock <= 0 ) {
					continue;
				}
				$qty = min( $qty, $stock );
			}

			$subtotal = $price * $qty;
			$total   += $subtotal;

			$resolved[] = array(
				'id'       => $id,
				'title'    => $post->post_title,
				'price'    => $price,
				'qty'      => $qty,
				'subtotal' => $subtotal,
			);
		}

		if ( empty( $resolved ) ) {
			return new WP_Error( 'felipix_empty_cart', 'Carrinho vazio ou produtos indisponíveis.' );
		}

		return array(
			'items' => $resolved,
			'total' => $total,
		);
	}

	/**
	 * Lê e decodifica os itens enviados pelo navegador.
	 *
	 * @return array
	 */
	private function read_items_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handlers validate felipix_nonce before calling this method.
		if ( isset( $_POST['items'] ) ) {
			// O JSON é validado abaixo item a item em resolve_items(). Aplicar
			// sanitize_text_field() antes de json_decode() pode alterar a carga
			// JSON enviada por alguns proxies/hospedagens e esvaziar o carrinho.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The AJAX handlers validate felipix_nonce before calling this method; JSON is decoded and each item is validated by resolve_items().
			$raw_items = wp_unslash( $_POST['items'] );
			$decoded   = is_string( $raw_items ) ? json_decode( $raw_items, true ) : array();
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		// Compatibilidade com o envio de um único produto.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handlers validate felipix_nonce before calling this method.
		if ( isset( $_POST['product_id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handlers validate felipix_nonce before calling this method.
			$qty = isset( $_POST['qty'] ) ? absint( wp_unslash( $_POST['qty'] ) ) : 1;
			return array(
				array(
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handlers validate felipix_nonce before calling this method.
					'id'  => absint( wp_unslash( $_POST['product_id'] ) ),
					'qty' => max( 1, $qty ),
				),
			);
		}

		return array();
	}

	/**
	 * Lê e sanitiza os campos personalizados enviados pelo navegador.
	 *
	 * @return array Lista de { label, value }.
	 */
	private function read_custom_fields_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handler validates felipix_nonce before calling this method.
		if ( ! isset( $_POST['fields'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handler validates felipix_nonce before calling this method.
		$decoded = json_decode( sanitize_text_field( wp_unslash( $_POST['fields'] ) ), true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$fields = array();
		foreach ( array_slice( $decoded, 0, 20 ) as $field ) {
			$label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
			$value = isset( $field['value'] ) ? sanitize_textarea_field( $field['value'] ) : '';
			if ( '' === $label ) {
				continue;
			}
			$fields[] = array(
				'label' => $label,
				'value' => $value,
			);
		}

		return $fields;
	}

	/**
	 * Lê os campos de endereço de entrega enviados pelo checkout.
	 *
	 * @return array
	 */
	private function read_shipping_from_request() {
		$map = array(
			'name'         => 'shipping_name',
			'address'      => 'shipping_address',
			'number'       => 'shipping_number',
			'complement'   => 'shipping_complement',
			'neighborhood' => 'shipping_neighborhood',
			'city'         => 'shipping_city',
			'state'        => 'shipping_state',
			'zip'          => 'shipping_zip',
			'phone'        => 'shipping_phone',
		);

		$out = array();
		foreach ( $map as $key => $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handler validates felipix_nonce before calling this method.
			$out[ $key ] = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
		}
		$out['state'] = strtoupper( $out['state'] );
		$out['zip']   = preg_replace( '/\D/', '', $out['zip'] );

		return $out;
	}

	/**
	 * AJAX: retorna dados atualizados do carrinho (preços e totais do servidor).
	 *
	 * @return void
	 */
	public function ajax_cart_info() {
		check_ajax_referer( 'felipix_nonce', 'nonce' );

		$result = $this->resolve_items( $this->read_items_from_request() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_success( array( 'items' => array(), 'total' => '0,00', 'empty' => true ) );
		}

		$out = array();
		$requires_address = false;
		foreach ( $result['items'] as $item ) {
			$images = FELIPIX_Product::get_gallery_urls( $item['id'], 'thumbnail' );
			$type   = FELIPIX_Product::get_type( $item['id'] );
			if ( 'physical' === $type ) {
				$requires_address = true;
			}
			$out[]  = array(
				'id'              => $item['id'],
				'title'           => $item['title'],
				'price'           => number_format( $item['price'], 2, ',', '.' ),
				'subtotal'        => number_format( $item['subtotal'], 2, ',', '.' ),
				'price_raw'       => $item['price'],
				'qty'             => $item['qty'],
				'image'           => $images ? $images[0] : '',
				'type'            => $type,
			);
		}

		wp_send_json_success(
			array(
				'items'            => $out,
				'total'            => number_format( $result['total'], 2, ',', '.' ),
				'empty'            => false,
				'requires_address' => $requires_address,
			)
		);
	}

	/**
	 * Cria uma conta WordPress para compras futuras, sem depender de e-mail.
	 *
	 * @param string $name     Nome do cliente.
	 * @param string $email    E-mail do cliente.
	 * @param string $password Senha escolhida pelo cliente.
	 * @return int|WP_Error ID do usuário ou erro.
	 */
	private function create_customer_account( $name, $email, $password ) {
		if ( ! get_option( 'users_can_register' ) ) {
			return new WP_Error( 'felipix_account_registration_disabled', 'O cadastro de clientes está desativado neste site.' );
		}
		if ( ! is_email( $email ) || strlen( $password ) < 8 ) {
			return new WP_Error( 'felipix_account_invalid', 'Informe um e-mail válido e uma senha com pelo menos 8 caracteres.' );
		}
		if ( email_exists( $email ) ) {
			return new WP_Error( 'felipix_account_exists', 'Já existe uma conta com este e-mail. Entre na sua conta para continuar.' );
		}

		$parts    = explode( '@', $email );
		$base     = sanitize_user( $parts[0], true );
		$base     = $base ? $base : 'cliente';
		$username = 'felipix_' . $base;
		$index    = 1;
		while ( username_exists( $username ) ) {
			$username = 'felipix_' . $base . $index;
			++$index;
		}

		$user_id = wp_create_user( $username, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $name,
				'nickname'     => $name,
			)
		);
		$signon = wp_signon(
			array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => true,
			),
			is_ssl()
		);
		if ( is_wp_error( $signon ) ) {
			return new WP_Error( 'felipix_account_login_failed', 'A conta foi criada, mas não foi possível iniciar a sessão automaticamente. Entre usando seu e-mail e senha.' );
		}

		return (int) $user_id;
	}

	/**
	 * Processa a criação de conta pelo formulário da Área do Cliente.
	 *
	 * @return void
	 */
	public function handle_customer_registration() {
		check_admin_referer( 'felipix_register_customer' );
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must remain intact and is only passed to wp_create_user.
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$redirect = $this->customer_portal_url();
		if ( '' === $name ) {
			wp_safe_redirect( add_query_arg( 'felipix_account_error', 'Informe seu nome.', $redirect ) );
			exit;
		}

		$user_id = $this->create_customer_account( $name, $email, $password );
		if ( is_wp_error( $user_id ) ) {
			wp_safe_redirect( add_query_arg( 'felipix_account_error', $user_id->get_error_message(), $redirect ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'felipix_account_created', '1', $redirect ) );
		exit;
	}

	/**
	 * Exibe o retorno da criação de conta no portal do cliente.
	 *
	 * @return void
	 */
	private function render_customer_registration_notice() {
		if ( isset( $_GET['felipix_account_error'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect message; content is sanitized and escaped before output.
			echo '<p class="felipix-status is-error">' . esc_html( sanitize_text_field( wp_unslash( $_GET['felipix_account_error'] ) ) ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect status; it does not modify or expose data.
		} elseif ( isset( $_GET['felipix_account_created'] ) ) {
			echo '<p class="felipix-status is-paid">Conta criada com sucesso. Você já está conectado.</p>';
		}
	}

	/**
	 * Processa o login feito na página exclusiva de clientes.
	 *
	 * @return void
	 */
	public function handle_customer_login() {
		check_admin_referer( 'felipix_customer_login' );
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must remain intact for wp_signon().
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$remember = ! empty( $_POST['remember'] );
		$redirect = $this->customer_login_url();

		$user = $email ? get_user_by( 'email', $email ) : false;
		if ( ! $user || '' === $password ) {
			wp_safe_redirect( add_query_arg( 'felipix_login_error', 'E-mail ou senha inválidos.', $redirect ) );
			exit;
		}

		$signon = wp_signon(
			array(
				'user_login'    => $user->user_login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);
		if ( is_wp_error( $signon ) ) {
			wp_safe_redirect( add_query_arg( 'felipix_login_error', 'E-mail ou senha inválidos.', $redirect ) );
			exit;
		}

		wp_safe_redirect( $this->customer_portal_url() );
		exit;
	}

	/**
	 * Envia a recuperação usando o fluxo nativo do WordPress, mantendo o
	 * destino da redefinição na página pública do cliente.
	 *
	 * @return void
	 */
	public function handle_customer_recovery() {
		check_admin_referer( 'felipix_customer_recovery' );
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$redirect = $this->customer_recovery_url();
		$user     = $email ? get_user_by( 'email', $email ) : false;
		if ( $user ) {
			$reset_page_id  = (int) FELIPIX_Settings::get( 'customer_reset_page' );
			if ( ! $reset_page_id ) {
				$reset_page_id = $this->ensure_customer_account_page( 'reset' );
			}
			$reset_page_url = $reset_page_id ? get_permalink( $reset_page_id ) : '';
			if ( $reset_page_url && function_exists( 'retrieve_password' ) ) {
				$message_filter = static function ( $message, $key, $user_login, $user_data ) use ( $reset_page_url ) {
					$reset_url = add_query_arg(
						array(
							'key'   => rawurlencode( $key ),
							'login' => rawurlencode( $user_login ),
						),
						$reset_page_url
					);
					$site_name = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
					return sprintf( "Olá,\n\nUma redefinição de senha foi solicitada para a sua conta em %s.\n\nPara criar uma nova senha, acesse este link:\n%s\n\nSe você não solicitou a redefinição, ignore esta mensagem.", $site_name, $reset_url );
				};
				add_filter( 'retrieve_password_message', $message_filter, 10, 4 );
				$sent = retrieve_password( $user->user_login );
				remove_filter( 'retrieve_password_message', $message_filter, 10 );
				if ( is_wp_error( $sent ) || ! $sent ) {
					wp_safe_redirect( add_query_arg( 'felipix_recovery_error', '1', $redirect ) );
					exit;
				}
			}
		}
		wp_safe_redirect( add_query_arg( 'felipix_recovery_sent', '1', $redirect ) );
		exit;
	}

	/**
	 * Redefine a senha diretamente no portal do cliente.
	 *
	 * @return void
	 */
	public function handle_customer_reset() {
		check_admin_referer( 'felipix_customer_reset' );
		$login    = isset( $_POST['login'] ) ? sanitize_user( wp_unslash( $_POST['login'] ), true ) : '';
		$key      = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must remain intact for reset_password().
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$user     = ( $login && $key ) ? check_password_reset_key( $key, $login ) : new WP_Error( 'invalid_key' );
		if ( ! is_wp_error( $user ) && strlen( $password ) >= 8 ) {
			reset_password( $user, $password );
			wp_safe_redirect( add_query_arg( 'felipix_password_reset', '1', $this->customer_login_url() ) );
			exit;
		}
		wp_safe_redirect( $this->customer_recovery_url() );
		exit;
	}

	/**
	 * Exibe erros do login de cliente sem expor detalhes da conta.
	 *
	 * @return void
	 */
	private function render_customer_login_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect status; it does not modify or expose data.
		if ( isset( $_GET['felipix_login_error'] ) ) {
			echo '<p class="felipix-status is-error">E-mail ou senha inválidos. Tente novamente.</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Generic post-redirect status; it does not modify or expose data.
		} elseif ( isset( $_GET['felipix_password_reset'] ) ) {
			echo '<p class="felipix-status is-paid">Senha alterada com sucesso. Agora você pode entrar.</p>';
		}
	}

	/**
	 * AJAX: cria o pedido local e o pagamento autorizado no Mercado Pago.
	 *
	 * @return void
	 */
	public function ajax_create() {
		check_ajax_referer( 'felipix_nonce', 'nonce' );

		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$doc   = isset( $_POST['doc'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['doc'] ) ) ) : '';
		$payment_method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : 'pix';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must remain intact and is only passed to wp_create_user.
		$account_password = isset( $_POST['account_password'] ) ? (string) wp_unslash( $_POST['account_password'] ) : '';

		if ( '' === $name || ! is_email( $email ) || 11 !== strlen( $doc ) ) {
			wp_send_json_error( array( 'message' => 'Preencha nome, e-mail válido e CPF (11 números).' ) );
		}
		if ( ! in_array( $payment_method, FELIPIX_MercadoPago::enabled_payment_methods(), true ) ) {
			wp_send_json_error( array( 'message' => 'A forma de pagamento selecionada não está disponível.' ) );
		}

		$result = $this->resolve_items( $this->read_items_from_request() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$user_id = 0;
		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();
			if ( strtolower( $current_user->user_email ) === strtolower( $email ) ) {
				$user_id = (int) $current_user->ID;
			}
		} elseif ( '' !== $account_password ) {
			$user_id = $this->create_customer_account( $name, $email, $account_password );
			if ( is_wp_error( $user_id ) ) {
				wp_send_json_error( array( 'message' => $user_id->get_error_message() ) );
			}
		}

		$titles      = wp_list_pluck( $result['items'], 'title' );
		$description = implode( ', ', array_slice( $titles, 0, 5 ) );
		$store_name  = FELIPIX_Settings::get( 'store_name' );
		if ( $store_name ) {
			$description .= ' — ' . $store_name;
		}

		$first_item = $result['items'][0];

		$shipping = $this->read_shipping_from_request();

		$order = FELIPIX_Orders::create_order(
			array(
				'user_id'               => $user_id,
				'product_id'            => $first_item['id'],
				'description'           => $description,
				'amount'                => $result['total'],
				'items'                 => $result['items'],
				'custom_fields'         => $this->read_custom_fields_from_request(),
				'payer_name'            => $name,
				'payer_email'           => $email,
				'payer_doc'             => $doc,
				'shipping_name'         => $shipping['name'],
				'shipping_address'      => $shipping['address'],
				'shipping_number'       => $shipping['number'],
				'shipping_complement'   => $shipping['complement'],
				'shipping_neighborhood' => $shipping['neighborhood'],
				'shipping_city'         => $shipping['city'],
				'shipping_state'        => $shipping['state'],
				'shipping_zip'          => $shipping['zip'],
				'shipping_phone'        => $shipping['phone'],
			)
		);

		if ( is_wp_error( $order ) ) {
			wp_send_json_error( array( 'message' => $order->get_error_message() ) );
		}

		$name_parts = preg_split( '/\s+/', trim( $name ) );
		$first_name = $name_parts[0];
		$last_name  = count( $name_parts ) > 1 ? implode( ' ', array_slice( $name_parts, 1 ) ) : $first_name;

		if ( 'pix' !== $payment_method ) {
			$preference = FELIPIX_MercadoPago::create_checkout_preference(
				array(
					'payment_method'  => $payment_method,
					'items'           => $result['items'],
					'external_ref'    => $order['order_key'],
					'notification_url' => FELIPIX_Orders::webhook_url(),
					'payer'           => array( 'email' => $email ),
					'back_urls'       => array(
						'success' => home_url( '/' ),
						'pending' => home_url( '/' ),
						'failure' => home_url( '/' ),
					),
				)
			);
			if ( is_wp_error( $preference ) ) {
				wp_send_json_error( array( 'message' => $preference->get_error_message() ) );
			}
			$checkout_url = FELIPIX_MercadoPago::is_test_mode()
				? ( isset( $preference['sandbox_init_point'] ) ? esc_url_raw( $preference['sandbox_init_point'] ) : '' )
				: ( isset( $preference['init_point'] ) ? esc_url_raw( $preference['init_point'] ) : '' );
			if ( '' === $checkout_url ) {
				wp_send_json_error( array( 'message' => 'O Mercado Pago não retornou um link de pagamento válido para esta modalidade.' ) );
			}
			FELIPIX_Orders::update_order(
				$order['id'],
				array(
					'mp_payment_id' => isset( $preference['id'] ) ? (string) $preference['id'] : '',
					'status'        => 'pending',
				)
			);
			wp_send_json_success(
				array(
					'checkout_url' => $checkout_url,
					'amount'       => number_format( $result['total'], 2, ',', '.' ),
					'payment_method' => $payment_method,
				)
			);
		}

		$payment = FELIPIX_MercadoPago::create_pix(
			array(
				'amount'           => $result['total'],
				'description'      => $description,
				'external_ref'     => $order['order_key'],
				'notification_url' => FELIPIX_Orders::webhook_url(),
				'payer'            => array(
					'email'      => $email,
					'doc'        => $doc,
					'first_name' => $first_name,
					'last_name'  => $last_name,
				),
			)
		);

		if ( is_wp_error( $payment ) ) {
			wp_send_json_error( array( 'message' => $payment->get_error_message() ) );
		}

		$pix = FELIPIX_MercadoPago::extract_pix_data( $payment );

		FELIPIX_Orders::update_order(
			$order['id'],
			array(
				'mp_payment_id'  => isset( $payment['id'] ) ? (string) $payment['id'] : '',
				'qr_code'        => $pix['qr_code'],
				'qr_code_base64' => $pix['qr_code_base64'],
				'ticket_url'     => $pix['ticket_url'],
				'status'         => FELIPIX_Orders::map_status( isset( $payment['status'] ) ? $payment['status'] : 'pending' ),
			)
		);

		wp_send_json_success(
			array(
				'order_key'      => $order['order_key'],
				'qr_code'        => $pix['qr_code'],
				'qr_code_base64' => $pix['qr_code_base64'],
				'ticket_url'     => $pix['ticket_url'],
				'amount'         => number_format( $result['total'], 2, ',', '.' ),
			)
		);
	}
}
