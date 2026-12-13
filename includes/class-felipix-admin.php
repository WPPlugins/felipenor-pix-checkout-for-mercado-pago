<?php
/**
 * Painel administrativo do plugin: menu, páginas de gestão e Área do Cliente.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estrutura o menu e as telas administrativas do plugin.
 */
class FELIPIX_Admin {

	/**
	 * Opção que armazena solicitações manuais de acesso do cliente.
	 *
	 * @var string
	 */
	const PASSWORD_ASSISTANCE_OPTION = 'felipix_password_assistance_requests';

	/**
	 * Slug do menu principal.
	 *
	 * @var string
	 */
	const MENU = 'felipix-dashboard';

	/**
	 * Construtor: registra hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_fields' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_extra_settings' ) );
		add_action( 'admin_notices', array( $this, 'donation_notice' ) );
		add_action( 'admin_post_felipix_request_password_assistance', array( $this, 'handle_password_assistance_request' ) );
		add_action( 'admin_post_nopriv_felipix_request_password_assistance', array( $this, 'handle_password_assistance_request' ) );
		add_action( 'admin_post_felipix_complete_password_assistance', array( $this, 'handle_password_assistance_completion' ) );
		add_action( 'admin_post_felipix_delete_completed_password_assistance', array( $this, 'handle_delete_completed_password_assistance' ) );
	}

	/**
	 * Carrega scripts administrativos somente nas telas do plugin.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; no data is changed from this query value.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( 'felipix-password-assistance', 'felipix-forms' ), true ) ) {
			return;
		}

		wp_enqueue_script( 'felipix-admin-tools', FELIPIX_URL . 'assets/js/admin.js', array( 'jquery' ), FELIPIX_VERSION, true );
		if ( 'felipix-password-assistance' === $page ) {
			wp_add_inline_script( 'felipix-admin-tools', "(function(){var alphabet='ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%*-_';document.addEventListener('click',function(event){var button=event.target.closest('.felipix-generate-password');if(!button){return;}var input=document.getElementById(button.getAttribute('data-felipix-password-target'));if(!input){return;}var values=new Uint32Array(16);if(window.crypto&&window.crypto.getRandomValues){window.crypto.getRandomValues(values);}else{for(var i=0;i<values.length;i++){values[i]=Math.floor(Math.random()*4294967296);}}var password='';for(var j=0;j<values.length;j++){password+=alphabet.charAt(values[j]%alphabet.length);}input.value=password;input.focus();input.select();});}());", 'after' );
		}
	}

	/**
	 * Registra o menu principal e os submenus.
	 *
	 * @return void
	 */
	public function register_menu() {
		$password_requests = $this->pending_password_assistance_count();
		$password_title    = 'Solicitações de senha';
		if ( $password_requests > 0 ) {
			$password_title .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span></span>', $password_requests );
		}

		add_menu_page(
			'Painel',
			'Felipenor PIX Checkout',
			'manage_options',
			self::MENU,
			array( $this, 'render_dashboard' ),
			'dashicons-store',
			56
		);

		$submenus = array(
			array( 'Painel', 'Painel', self::MENU, 'render_dashboard' ),
			array( 'Clientes', 'Clientes', 'felipix-customers', 'render_customers' ),
			array( 'Solicitações de senha', $password_title, 'felipix-password-assistance', 'render_password_assistance' ),
			array( 'Loja', 'Loja', 'felipix-store', 'render_store' ),
			array( 'Checkout', 'Checkout', 'felipix-checkout-page', 'render_checkout' ),
			array( 'Carrinho', 'Carrinho', 'felipix-cart-page', 'render_cart' ),
			array( 'Portal do Cliente', 'Portal do Cliente', 'felipix-customer-area', 'render_customer_area' ),
			array( 'Formulários Personalizados', 'Formulários Personalizados', 'felipix-forms', 'render_forms' ),
			array( 'Endereço', 'Endereço', 'felipix-address', 'render_address' ),
			array( 'Entrega Digital', 'Entrega Digital', 'felipix-digital-delivery', 'render_digital_delivery' ),
		);

		foreach ( $submenus as $item ) {
			add_submenu_page(
				self::MENU,
				$item[0],
				$item[1],
				'manage_options',
				$item[2],
				array( $this, $item[3] )
			);
		}
	}

	/**
	 * Retorna o ID de uma página do plugin (opção ou configuração).
	 *
	 * @param string $option  Nome da opção.
	 * @param string $setting Nome da configuração (opcional).
	 * @return int
	 */
	private function page_id( $option, $setting = '' ) {
		$id = (int) get_option( $option );
		if ( ! $id && $setting ) {
			$id = (int) FELIPIX_Settings::get( $setting );
		}
		return $id;
	}

	/**
	 * Renderiza um card com o link da página + shortcode.
	 *
	 * @param string $title       Título exibido quando a página não existe.
	 * @param int    $page_id     ID da página.
	 * @param string $shortcode   Shortcode da página.
	 * @param string $description Descrição.
	 * @return void
	 */
	private function page_card( $title, $page_id, $shortcode, $description ) {
		$post = $page_id ? get_post( $page_id ) : null;
		?>
		<div class="card" style="max-width:680px;padding:16px 20px;">
			<h2 style="margin-top:0;"><?php echo esc_html( $post ? $post->post_title : $title ); ?></h2>
			<p><?php echo esc_html( $description ); ?></p>
			<p>Shortcode: <code><?php echo esc_html( $shortcode ); ?></code></p>
			<?php if ( $post ) : ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener">Ver página</a>
					<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $page_id ) ); ?>">Editar página</a>
				</p>
			<?php else : ?>
				<p><em>A página ainda não existe. Crie uma página e insira o shortcode acima (ou reative o plugin para criá-la automaticamente).</em></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Retorna as solicitações de ajuda de senha armazenadas pelo plugin.
	 *
	 * @return array
	 */
	private function password_assistance_requests() {
		$requests = get_option( self::PASSWORD_ASSISTANCE_OPTION, array() );
		return is_array( $requests ) ? $requests : array();
	}

	/**
	 * Conta solicitações manuais que ainda precisam de atendimento.
	 *
	 * @return int
	 */
	private function pending_password_assistance_count() {
		$count = 0;
		foreach ( $this->password_assistance_requests() as $request ) {
			if ( isset( $request['status'] ) && 'pending' === $request['status'] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Registra um pedido público para o administrador redefinir a senha.
	 * Não confirma se o e-mail possui conta, evitando enumeração de usuários.
	 *
	 * @return void
	 */
	public function handle_password_assistance_request() {
		check_admin_referer( 'felipix_request_password_assistance' );
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$redirect = wp_validate_redirect( wp_get_referer(), home_url( '/' ) );
		$user     = $email ? get_user_by( 'email', $email ) : false;
		$mail_sent = false;

		if ( $user ) {
			$requests = $this->password_assistance_requests();
			$exists   = false;
			foreach ( $requests as $request ) {
				if ( ! empty( $request['user_id'] ) && (int) $request['user_id'] === (int) $user->ID && 'pending' === $request['status'] ) {
					$exists = true;
					break;
				}
			}
			if ( ! $exists ) {
				$requests[] = array(
					'id'           => wp_generate_uuid4(),
					'user_id'      => (int) $user->ID,
					'email'        => $user->user_email,
					'requested_at' => current_time( 'mysql' ),
					'status'       => 'pending',
				);
				update_option( self::PASSWORD_ASSISTANCE_OPTION, $requests, false );
				$admin_email = sanitize_email( get_option( 'admin_email' ) );
				if ( is_email( $admin_email ) ) {
					$subject   = sprintf( '[%s] Nova solicitação de senha', wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
					$admin_url = admin_url( 'admin.php?page=felipix-password-assistance' );
					$body      = "Um cliente solicitou uma nova senha.\n\nE-mail da conta: {$user->user_email}\n\nAbra Solicitações de senha para definir uma nova senha e preparar a mensagem ao cliente:\n{$admin_url}";
					$mail_sent = wp_mail( $admin_email, $subject, $body );
				}
			}
		}

		$notice = $mail_sent ? 'sent' : 'saved';
		wp_safe_redirect( add_query_arg( 'felipix_assistance_requested', $notice, $redirect ) );
		exit;
	}

	/**
	 * Redefine manualmente uma senha solicitada e salva uma mensagem temporária para cópia.
	 *
	 * @return void
	 */
	public function handle_password_assistance_completion() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para alterar senhas.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}
		check_admin_referer( 'felipix_complete_password_assistance' );

		$request_id = isset( $_POST['request_id'] ) ? sanitize_text_field( wp_unslash( $_POST['request_id'] ) ) : '';
		$user_id    = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$new_email  = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must not be modified before reset_password().
		$password = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
		$user     = $user_id ? get_user_by( 'id', $user_id ) : false;
		$redirect = admin_url( 'admin.php?page=felipix-password-assistance' );

		if ( ! $user || ! is_email( $new_email ) || strlen( $password ) < 8 ) {
			wp_safe_redirect( add_query_arg( 'felipix_assistance_error', '1', $redirect ) );
			exit;
		}
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			wp_die( esc_html__( 'Você não tem permissão para alterar esta conta.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$owner = get_user_by( 'email', $new_email );
		if ( $owner && (int) $owner->ID !== (int) $user->ID ) {
			wp_safe_redirect( add_query_arg( 'felipix_assistance_error', 'email', $redirect ) );
			exit;
		}

		$updated = wp_update_user( array( 'ID' => $user->ID, 'user_email' => $new_email ) );
		if ( is_wp_error( $updated ) ) {
			wp_safe_redirect( add_query_arg( 'felipix_assistance_error', '1', $redirect ) );
			exit;
		}

		reset_password( get_user_by( 'id', $user->ID ), $password );
		$requests = $this->password_assistance_requests();
		foreach ( $requests as &$request ) {
			if ( ! empty( $request['id'] ) && hash_equals( (string) $request['id'], $request_id ) ) {
				$request['status']       = 'completed';
				$request['completed_at'] = current_time( 'mysql' );
			}
		}
		unset( $request );
		update_option( self::PASSWORD_ASSISTANCE_OPTION, $requests, false );

		$login_page = (int) get_option( 'felipix_page_customer_login_public' );
		$login_url  = $login_page ? get_permalink( $login_page ) : home_url( '/' );
		$message    = "Olá,\n\nSua senha foi redefinida pela loja.\n\nE-mail de acesso: {$new_email}\nSenha temporária: {$password}\n\nEntre na sua conta por aqui: {$login_url}\n\nPor segurança, altere a senha depois de entrar.";
		set_transient( 'felipix_password_assistance_message_' . get_current_user_id(), $message, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'felipix_assistance_completed', '1', $redirect ) );
		exit;
	}

	/**
	 * Removes a single request only after it has been completed.
	 *
	 * @return void
	 */
	public function handle_delete_completed_password_assistance() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para apagar solicitações.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}
		check_admin_referer( 'felipix_delete_completed_password_assistance' );
		$request_id = isset( $_POST['request_id'] ) ? sanitize_text_field( wp_unslash( $_POST['request_id'] ) ) : '';
		$requests   = $this->password_assistance_requests();
		$deleted    = false;

		foreach ( $requests as $index => $request ) {
			if ( ! empty( $request['id'] ) && hash_equals( (string) $request['id'], $request_id ) && isset( $request['status'] ) && 'completed' === $request['status'] ) {
				unset( $requests[ $index ] );
				$deleted = true;
				break;
			}
		}

		if ( $deleted ) {
			update_option( self::PASSWORD_ASSISTANCE_OPTION, array_values( $requests ), false );
		}
		wp_safe_redirect( add_query_arg( 'felipix_assistance_deleted', $deleted ? '1' : '0', admin_url( 'admin.php?page=felipix-password-assistance' ) ) );
		exit;
	}

	/**
	 * Renderiza a tela administrativa de solicitações de senha.
	 *
	 * @return void
	 */
	public function render_password_assistance() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$requests = array_reverse( $this->password_assistance_requests() );
		$message  = get_transient( 'felipix_password_assistance_message_' . get_current_user_id() );
		if ( $message ) {
			delete_transient( 'felipix_password_assistance_message_' . get_current_user_id() );
		}
		?>
		<div class="wrap">
			<h1>Solicitações de nova senha</h1>
			<p>Quando o e-mail automático não funcionar, o cliente pode pedir ajuda pela tela de recuperação. Defina a nova senha abaixo e copie a mensagem pronta para enviar manualmente ao cliente.</p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This only renders a generic post-redirect notice. ?>
			<?php if ( isset( $_GET['felipix_assistance_error'] ) ) : ?>
				<div class="notice notice-error"><p>Não foi possível atualizar a conta. Use um e-mail válido, que ainda não pertença a outro usuário, e uma senha com pelo menos 8 caracteres.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['felipix_assistance_deleted'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['felipix_assistance_deleted'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Solicitação concluída apagada com sucesso.</p></div>
			<?php endif; ?>
			<?php if ( $message ) : ?>
				<div class="notice notice-success"><p><strong>Conta atualizada.</strong> Copie a mensagem abaixo e envie ao cliente por um canal seguro.</p></div>
				<textarea class="large-text code" rows="9" readonly><?php echo esc_textarea( $message ); ?></textarea>
			<?php endif; ?>
			<?php if ( empty( $requests ) ) : ?>
				<p>Nenhuma solicitação de nova senha foi recebida.</p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th>Cliente</th><th>Solicitado em</th><th>Status</th><th>Ação</th></tr></thead>
					<tbody>
						<?php foreach ( $requests as $request ) : ?>
							<?php $user = ! empty( $request['user_id'] ) ? get_user_by( 'id', (int) $request['user_id'] ) : false; ?>
							<tr>
								<td><?php echo esc_html( ! empty( $request['email'] ) ? $request['email'] : '' ); ?></td>
								<td><?php echo esc_html( ! empty( $request['requested_at'] ) ? $request['requested_at'] : '' ); ?></td>
								<td><?php echo esc_html( 'completed' === $request['status'] ? 'Concluída' : 'Pendente' ); ?></td>
								<td>
									<?php if ( $user && 'pending' === $request['status'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="felipix_complete_password_assistance" />
											<input type="hidden" name="request_id" value="<?php echo esc_attr( $request['id'] ); ?>" />
											<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>" />
											<?php wp_nonce_field( 'felipix_complete_password_assistance' ); ?>
											<p><label>E-mail <input type="email" name="email" value="<?php echo esc_attr( $user->user_email ); ?>" required /></label></p>
											<?php $password_field_id = 'felipix-password-' . sanitize_html_class( $request['id'] ); ?>
											<p>
												<label for="<?php echo esc_attr( $password_field_id ); ?>">Nova senha</label><br />
												<input type="text" id="<?php echo esc_attr( $password_field_id ); ?>" class="regular-text felipix-generated-password" name="password" minlength="8" autocomplete="new-password" required />
												<button type="button" class="button felipix-generate-password" data-felipix-password-target="<?php echo esc_attr( $password_field_id ); ?>">Gerar senha segura</button>
											</p>
											<button type="submit" class="button button-primary">Atualizar conta e gerar mensagem</button>
										</form>
									<?php elseif ( ! $user ) : ?>
										Conta não encontrada.
								<?php else : ?>
									<strong>Concluída.</strong>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block; margin-left:8px;">
										<input type="hidden" name="action" value="felipix_delete_completed_password_assistance" />
										<input type="hidden" name="request_id" value="<?php echo esc_attr( $request['id'] ); ?>" />
										<?php wp_nonce_field( 'felipix_delete_completed_password_assistance' ); ?>
										<button type="submit" class="button button-secondary">Apagar solicitação</button>
									</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Página "Painel" (visão geral).
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats    = FELIPIX_Orders::stats();
		$counts   = wp_count_posts( FELIPIX_Product::CPT );
		$products = isset( $counts->publish ) ? (int) $counts->publish : 0;
		$recent   = FELIPIX_Orders::get_orders( 5 );
		?>
		<div class="wrap">
			<h1>Felipenor PIX Checkout — Painel</h1>
			<p>
				Receba pagamentos via PIX de forma leve. Créditos:
				<a href="<?php echo esc_url( FELIPIX_AUTHOR_URI ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( FELIPIX_AUTHOR ); ?></strong></a>.
			</p>

			<div style="display:flex;gap:16px;flex-wrap:wrap;margin:18px 0;">
				<?php
				$this->stat_card( 'Produtos publicados', $products );
				$this->stat_card( 'Pedidos pagos', $stats['paid'] );
				$this->stat_card( 'Pedidos pendentes', $stats['pending'] );
				$this->stat_card( 'Faturamento (pago)', 'R$ ' . number_format( $stats['revenue'], 2, ',', '.' ) );
				?>
			</div>

			<h2>Pedidos recentes</h2>
			<table class="widefat striped">
				<thead>
					<tr><th>Pedido</th><th>Cliente</th><th>Valor</th><th>Status</th><th>Data</th><th>Ações</th></tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent ) ) : ?>
						<tr><td colspan="6">Nenhum pedido ainda.</td></tr>
					<?php else : ?>
						<?php foreach ( $recent as $order ) : ?>
							<tr>
								<td><code><?php echo esc_html( $order['order_key'] ); ?></code></td>
								<td><?php echo esc_html( $order['payer_name'] ); ?><br /><small><?php echo esc_html( $order['payer_email'] ); ?></small></td>
								<td>R$ <?php echo esc_html( number_format( (float) $order['amount'], 2, ',', '.' ) ); ?></td>
								<td><?php FELIPIX_Orders::render_status_form( $order ); ?></td>
								<td><?php echo esc_html( $order['created_at'] ); ?></td>
								<td><?php FELIPIX_Orders::render_delete_form( (int) $order['id'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2>Acesso rápido</h2>
			<p>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=felipix-orders' ) ); ?>">Pedidos</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . FELIPIX_Product::CPT ) ); ?>">Produtos</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=felipix-settings' ) ); ?>">Configurações</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=felipix-forms' ) ); ?>">Formulários Personalizados</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Renderiza um bloco de estatística.
	 *
	 * @param string     $label Rótulo.
	 * @param int|string $value Valor.
	 * @return void
	 */
	private function stat_card( $label, $value ) {
		?>
		<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 22px;min-width:180px;">
			<div style="font-size:26px;font-weight:700;color:#009ee3;"><?php echo esc_html( (string) $value ); ?></div>
			<div style="color:#50575e;"><?php echo esc_html( $label ); ?></div>
		</div>
		<?php
	}

	/**
	 * Página "Clientes".
	 *
	 * @return void
	 */
	public function render_customers() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$customers = FELIPIX_Orders::get_customers();
		?>
		<div class="wrap">
			<h1>Clientes</h1>
			<p>Clientes gerados automaticamente a partir dos pedidos, agrupados por e-mail. Ao apagar um cliente, todos os pedidos associados a ele também serão apagados.</p>
			<table class="widefat striped">
				<thead>
					<tr><th>Cliente</th><th>E-mail</th><th>CPF</th><th>Pedidos</th><th>Total gasto</th><th>Último pedido</th><th>Ações</th></tr>
				</thead>
				<tbody>
					<?php if ( empty( $customers ) ) : ?>
						<tr><td colspan="7">Nenhum cliente ainda.</td></tr>
					<?php else : ?>
						<?php foreach ( $customers as $customer ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $customer['payer_name'] ); ?></strong></td>
								<td><?php echo esc_html( $customer['payer_email'] ); ?></td>
								<td><?php echo esc_html( $customer['payer_doc'] ); ?></td>
								<td><?php echo esc_html( (int) $customer['orders_count'] ); ?></td>
								<td>R$ <?php echo esc_html( number_format( (float) $customer['total_spent'], 2, ',', '.' ) ); ?></td>
								<td><?php echo esc_html( $customer['last_order'] ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin:0 6px 6px 0;">
										<input type="hidden" name="action" value="felipix_update_customer" />
										<input type="hidden" name="felipix_current_email" value="<?php echo esc_attr( $customer['payer_email'] ); ?>" />
										<?php wp_nonce_field( 'felipix_update_customer' ); ?>
										<label class="screen-reader-text" for="felipix_customer_name_<?php echo esc_attr( md5( $customer['payer_email'] ) ); ?>">Nome</label>
										<input type="text" id="felipix_customer_name_<?php echo esc_attr( md5( $customer['payer_email'] ) ); ?>" name="felipix_customer_name" value="<?php echo esc_attr( $customer['payer_name'] ); ?>" placeholder="Nome" />
										<input type="email" name="felipix_customer_email" value="<?php echo esc_attr( $customer['payer_email'] ); ?>" placeholder="E-mail" />
										<input type="text" name="felipix_customer_doc" value="<?php echo esc_attr( $customer['payer_doc'] ); ?>" placeholder="CPF" />
										<button type="submit" class="button">Salvar</button>
									</form>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
										<input type="hidden" name="action" value="felipix_delete_customer" />
										<input type="hidden" name="felipix_customer_email" value="<?php echo esc_attr( $customer['payer_email'] ); ?>" />
										<?php wp_nonce_field( 'felipix_delete_customer' ); ?>
										<button type="submit" class="button button-link-delete" onclick="return window.confirm('Tem certeza? Todos os pedidos deste cliente serão apagados permanentemente.');">Apagar</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Página "Loja".
	 *
	 * @return void
	 */
	public function render_store() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page_id = $this->page_id( 'felipix_page_shop' );
		?>
		<div class="wrap">
			<h1>Loja</h1>
			<?php
			$this->page_card(
				'Loja',
				$page_id,
				'[felipix_products]',
				'Página que exibe a vitrine de produtos com slides, resumo, quantidade e o botão "Adicionar ao carrinho".'
			);
			?>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . FELIPIX_Product::CPT ) ); ?>">Gerenciar produtos</a></p>
		</div>
		<?php
	}

	/**
	 * Página "Checkout".
	 *
	 * @return void
	 */
	public function render_checkout() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page_id = $this->page_id( 'felipix_page_checkout', 'checkout_page' );
		?>
		<div class="wrap">
			<h1>Checkout</h1>
			<?php
			$this->page_card(
				'Checkout',
				$page_id,
				'[felipix_checkout]',
				'Página onde o cliente confere o carrinho, informa os dados e gera o QR Code PIX.'
			);
			?>
		</div>
		<?php
	}

	/**
	 * Página "Carrinho".
	 *
	 * @return void
	 */
	public function render_cart() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page_id = $this->page_id( 'felipix_page_cart', 'cart_page' );
		?>
		<div class="wrap">
			<h1>Carrinho</h1>
			<?php
			$this->page_card(
				'Carrinho',
				$page_id,
				'[felipix_cart]',
				'Página que lista os itens do carrinho e leva o cliente para o checkout.'
			);
			?>
		</div>
		<?php
	}

	/**
	 * Página "Portal do Cliente".
	 *
	 * @return void
	 */
	public function render_customer_area() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page_id = $this->page_id( 'felipix_page_customer_portal_fresh' );
		?>
		<div class="wrap">
			<h1>Portal do Cliente</h1>
			<?php
			$this->page_card(
				'Portal do Cliente',
				$page_id,
				'[felipix_portal_cliente]',
				'Nova página independente: o cliente cria uma conta ou entra para acompanhar os pedidos vinculados.'
			);
			$this->page_card(
				'Entrar',
				$this->page_id( 'felipix_page_customer_login_public' ),
				'[felipix_login_cliente_publico]',
				'Página exclusiva de login para clientes. Não encaminha o comprador para a tela administrativa do WordPress.'
			);
			$this->page_card(
				'Finalizar compra',
				$this->page_id( 'felipix_page_checkout_fresh' ),
				'[felipix_checkout_novo]',
				'Novo checkout independente, centralizado e separado das páginas antigas.'
			);
			?>
		</div>
		<?php
	}

	/**
	 * Página "Formulários Personalizados".
	 *
	 * @return void
	 */
	public function render_forms() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$fields = FELIPIX_Fields::get_fields();
		$types  = FELIPIX_Fields::types();
		?>
		<div class="wrap">
			<h1>Formulários Personalizados</h1>
			<p>Adicione campos extras ao formulário de checkout (ex.: observação, tamanho, cor). Eles aparecem abaixo dos dados do cliente e as respostas ficam salvas em cada pedido.</p>

			<form method="post">
				<?php wp_nonce_field( 'felipix_save_fields', 'felipix_fields_nonce' ); ?>
				<table class="widefat striped" id="felipix-fields-table">
					<thead>
						<tr>
							<th>Rótulo</th>
							<th>Tipo</th>
							<th>Obrigatório</th>
							<th>Opções (para "Lista de opções")</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $fields as $index => $field ) : ?>
							<tr class="felipix-field-row"><?php echo $this->field_row_html( $index, $field, $types ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p><button type="button" class="button" id="felipix-add-field">+ Adicionar campo</button></p>
				<?php submit_button( 'Salvar campos' ); ?>
			</form>
		</div>

		<?php
		$fields_script = "(function(){var tpl=" . wp_json_encode( $this->field_row_html( '__INDEX__', array(), $types ) ) . ";var tbody=document.querySelector('#felipix-fields-table tbody');var counter=" . (int) count( $fields ) . ";var add=document.getElementById('felipix-add-field');if(!tbody||!add){return;}add.addEventListener('click',function(){var tr=document.createElement('tr');tr.className='felipix-field-row';tr.innerHTML=tpl.replace(/__INDEX__/g,counter++);tbody.appendChild(tr);});tbody.addEventListener('click',function(event){var button=event.target.closest('.felipix-remove-field');if(!button){return;}event.preventDefault();button.closest('tr').remove();});}());";
		wp_add_inline_script( 'felipix-admin-tools', $fields_script, 'after' );
	}

	/**
	 * Renderiza a página de endereço da loja.
	 *
	 * @return void
	 */
	public function render_address() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$fields = array( 'name', 'address', 'number', 'complement', 'neighborhood', 'city', 'state', 'zip', 'phone', 'email' );
		$values = array();
		foreach ( $fields as $field ) {
			$values[ $field ] = (string) get_option( 'felipix_store_' . $field, '' );
		}
		?>
		<div class="wrap">
			<h1>Endereço</h1>
			<p>Configure o endereço da sua loja. Esse endereço aparece como remetente em notas fiscais, etiquetas e na comunicação com o cliente.</p>

			<form method="post">
				<?php wp_nonce_field( 'felipix_save_address', 'felipix_address_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="felipix_store_name">Nome da loja / destinatário</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_name" name="felipix_store_name" value="<?php echo esc_attr( $values['name'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_email">E-mail de contato</label></th>
						<td><input type="email" class="regular-text" id="felipix_store_email" name="felipix_store_email" value="<?php echo esc_attr( $values['email'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_phone">Telefone</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_phone" name="felipix_store_phone" value="<?php echo esc_attr( $values['phone'] ); ?>" placeholder="(00) 00000-0000" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_address">Endereço (rua, avenida)</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_address" name="felipix_store_address" value="<?php echo esc_attr( $values['address'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_number">Número</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_number" name="felipix_store_number" value="<?php echo esc_attr( $values['number'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_complement">Complemento</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_complement" name="felipix_store_complement" value="<?php echo esc_attr( $values['complement'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_neighborhood">Bairro</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_neighborhood" name="felipix_store_neighborhood" value="<?php echo esc_attr( $values['neighborhood'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_city">Cidade</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_city" name="felipix_store_city" value="<?php echo esc_attr( $values['city'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_state">UF</label></th>
						<td><input type="text" class="small-text" id="felipix_store_state" name="felipix_store_state" maxlength="2" value="<?php echo esc_attr( $values['state'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="felipix_store_zip">CEP</label></th>
						<td><input type="text" class="regular-text" id="felipix_store_zip" name="felipix_store_zip" value="<?php echo esc_attr( $values['zip'] ); ?>" placeholder="00000-000" /></td>
					</tr>
				</table>
				<?php submit_button( 'Salvar endereço' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Renderiza a página de entrega digital.
	 *
	 * @return void
	 */
	public function render_digital_delivery() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$message = (string) get_option( 'felipix_digital_message', '' );
		if ( '' === $message ) {
			$message = "Olá! Obrigado pela sua compra.\n\nSeu produto digital será entregue em breve. Caso tenha alguma dúvida, entre em contato conosco.";
		}
		?>
		<div class="wrap">
			<h1>Entrega Digital</h1>
			<p>Para produtos <strong>digitais</strong>, nenhum endereço de entrega é pedido no checkout. Use esta tela para configurar a mensagem padrão de entrega e conferir as orientações.</p>

			<div class="card" style="max-width:720px;padding:16px 20px;">
				<h2 style="margin-top:0;">Como funciona</h2>
				<ol style="margin-left:18px;">
					<li>Cadastre o produto como <strong>Produto digital</strong> na tela de edição do produto.</li>
					<li>No checkout, o cliente preenche apenas nome, e-mail e CPF (sem endereço).</li>
					<li>Após o pagamento confirmado, envie o arquivo/link de acesso para o e-mail do cliente.</li>
					<li>Use a mensagem abaixo como modelo para o e-mail de entrega.</li>
				</ol>
			</div>

			<form method="post" style="max-width:720px;margin-top:20px;">
				<?php wp_nonce_field( 'felipix_save_digital', 'felipix_digital_nonce' ); ?>
				<h2>Mensagem padrão de entrega digital</h2>
				<p>Texto que você pode copiar e enviar ao cliente após a confirmação do pagamento de produtos digitais.</p>
				<textarea name="felipix_digital_message" rows="8" class="large-text" placeholder="Mensagem de entrega..."><?php echo esc_textarea( $message ); ?></textarea>
				<?php submit_button( 'Salvar mensagem' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * HTML das células (td) de uma linha de campo.
	 *
	 * @param int|string $index Índice do campo (pode ser __INDEX__ para o template).
	 * @param array      $field Configuração do campo.
	 * @param array      $types Tipos disponíveis.
	 * @return string
	 */
	private function field_row_html( $index, $field, $types ) {
		$label    = isset( $field['label'] ) ? $field['label'] : '';
		$type     = isset( $field['type'] ) ? $field['type'] : 'text';
		$required = ! empty( $field['required'] );
		$options  = isset( $field['options'] ) ? $field['options'] : '';
		$name     = 'felipix_field[' . $index . ']';

		$html  = '<td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[label]" value="' . esc_attr( $label ) . '" placeholder="Ex.: Observação" /></td>';
		$html .= '<td><select name="' . esc_attr( $name ) . '[type]">';
		foreach ( $types as $key => $label_type ) {
			$html .= '<option value="' . esc_attr( $key ) . '" ' . selected( $type, $key, false ) . '>' . esc_html( $label_type ) . '</option>';
		}
		$html .= '</select></td>';
		$html .= '<td style="text-align:center;"><input type="checkbox" name="' . esc_attr( $name ) . '[required]" value="1" ' . checked( $required, true, false ) . ' /></td>';
		$html .= '<td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[options]" value="' . esc_attr( $options ) . '" placeholder="Opção 1, Opção 2, Opção 3" /></td>';
		$html .= '<td><button type="button" class="button felipix-remove-field">Remover</button></td>';

		return $html;
	}

	/**
	 * Salva os campos personalizados quando o formulário é enviado.
	 *
	 * @return void
	 */
	public function maybe_save_fields() {
		if ( ! isset( $_POST['felipix_fields_nonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['felipix_fields_nonce'] ) ), 'felipix_save_fields' ) ) {
			return;
		}

		$rows   = isset( $_POST['felipix_field'] ) && is_array( $_POST['felipix_field'] ) ? map_deep( wp_unslash( $_POST['felipix_field'] ), 'sanitize_text_field' ) : array();
		$fields = array();
		$types  = FELIPIX_Fields::types();

		foreach ( $rows as $row ) {
			$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
			if ( '' === $label ) {
				continue;
			}
			$type = isset( $row['type'] ) && array_key_exists( $row['type'], $types ) ? $row['type'] : 'text';
			$fields[] = array(
				'label'    => $label,
				'type'     => $type,
				'required' => ! empty( $row['required'] ) ? 1 : 0,
				'options'  => isset( $row['options'] ) ? sanitize_text_field( $row['options'] ) : '',
			);
		}

		FELIPIX_Fields::save_fields( $fields );

		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-success is-dismissible"><p>Campos salvos.</p></div>';
			}
		);
	}

	/**
	 * Salva as configurações de endereço da loja e de entrega digital.
	 *
	 * @return void
	 */
	public function maybe_save_extra_settings() {
		if ( isset( $_POST['felipix_address_nonce'] ) && current_user_can( 'manage_options' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['felipix_address_nonce'] ) ), 'felipix_save_address' ) ) {
			$fields = array( 'name', 'address', 'number', 'complement', 'neighborhood', 'city', 'state', 'zip', 'phone', 'email' );
			foreach ( $fields as $field ) {
				$value = isset( $_POST[ 'felipix_store_' . $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'felipix_store_' . $field ] ) ) : '';
				if ( 'state' === $field ) {
					$value = strtoupper( $value );
				}
				if ( 'zip' === $field ) {
					$value = preg_replace( '/\D/', '', $value );
				}
				if ( 'email' === $field ) {
					$value = sanitize_email( $value );
				}
				update_option( 'felipix_store_' . $field, $value );
			}
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-success is-dismissible"><p>Endereço salvo.</p></div>';
				}
			);
		}

		if ( isset( $_POST['felipix_digital_nonce'] ) && current_user_can( 'manage_options' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['felipix_digital_nonce'] ) ), 'felipix_save_digital' ) ) {
			$message = isset( $_POST['felipix_digital_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['felipix_digital_message'] ) ) : '';
			update_option( 'felipix_digital_message', $message );
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-success is-dismissible"><p>Mensagem de entrega digital salva.</p></div>';
				}
			);
		}
	}

	/**
	 * Exibe o aviso de doação nas telas administrativas do plugin.
	 *
	 * @return void
	 */
	public function donation_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$screen_id   = isset( $screen->id ) ? $screen->id : '';
		$post_type   = isset( $screen->post_type ) ? $screen->post_type : '';
		$is_felipix_page = false !== strpos( $screen_id, 'felipix' ) || FELIPIX_Product::CPT === $post_type;
		if ( ! $is_felipix_page ) {
			return;
		}
		?>
		<div class="notice notice-info felipix-donation">
			<p>
				<strong>Obrigado por usar o nosso plugin!</strong> Por favor, nos ajude com o desenvolvimento dele doando qualquer valor via PIX em
				<a href="https://livepix.gg/felipenor" target="_blank" rel="noopener"><strong>https://livepix.gg/felipenor</strong></a>,
				pois disponibilizamos ele de graça, mas precisamos de ajuda para cobrir custos. Caso você queira contribuir com o projeto, toda ajuda é bem-vinda e ficaremos muito felizes. 💚 Caso deseje conhecer mais sobre o criador do plugin,
				<a href="https://linkbio.co/Felipenor" target="_blank" rel="noopener">clique aqui</a>.
				<a class="button button-primary" style="margin-left:8px" href="https://wordpress.org/support/plugin/felipenor-pix-checkout-for-mercado-pago/reviews/" target="_blank" rel="noopener">Avaliar o plugin</a>
			</p>
		</div>
		<?php
	}

}
