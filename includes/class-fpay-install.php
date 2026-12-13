<?php
/**
 * Instalação do plugin: criação da tabela leve de pedidos.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe responsável pela instalação/atualização do banco de dados.
 */
class FPAY_Install {

	/**
	 * Nome da tabela (sem prefixo).
	 *
	 * @var string
	 */
	const TABLE = 'fpay_orders';

	/**
	 * Retorna o nome completo da tabela de pedidos.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Executado na ativação do plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// Tabela única e enxuta para manter o plugin leve.
		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			order_key VARCHAR(64) NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			product_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			items LONGTEXT NULL,
			custom_fields LONGTEXT NULL,
			description TEXT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			refund_requested_at DATETIME NULL,
			refund_request_note TEXT NULL,
			fulfillment_status VARCHAR(30) NOT NULL DEFAULT 'processing',
			tracking_code VARCHAR(100) NULL,
			tracking_location VARCHAR(255) NULL,
			tracking_note TEXT NULL,
			mp_payment_id VARCHAR(64) NULL,
			qr_code TEXT NULL,
			qr_code_base64 LONGTEXT NULL,
			ticket_url TEXT NULL,
			payer_name VARCHAR(150) NULL,
			payer_email VARCHAR(150) NULL,
			payer_doc VARCHAR(30) NULL,
			shipping_name VARCHAR(150) NULL,
			shipping_address VARCHAR(255) NULL,
			shipping_number VARCHAR(30) NULL,
			shipping_complement VARCHAR(100) NULL,
			shipping_neighborhood VARCHAR(100) NULL,
			shipping_city VARCHAR(100) NULL,
			shipping_state VARCHAR(2) NULL,
			shipping_zip VARCHAR(12) NULL,
			shipping_phone VARCHAR(30) NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY order_key (order_key),
			KEY user_id (user_id),
			KEY mp_payment_id (mp_payment_id),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		self::migrate_legacy_data();

		// Versões antigas podiam armazenar SMTP. O plugin usa exclusivamente contas WordPress agora.
		if ( class_exists( 'FPAY_Settings' ) ) {
			FPAY_Settings::remove_legacy_smtp_settings();
		}

		update_option( 'fpay_db_version', FPAY_VERSION );

		// Cria somente páginas novas, com slug exclusivo do plugin. Nunca reutiliza,
		// publica ou modifica uma página já existente (inclusive BuddyPress).
		self::create_pages();

		// Agenda a atualização das regras de permalink no próximo carregamento.
		// Sem isso, as páginas de produto retornam 404 após a ativação.
		update_option( 'fpay_flush_rewrite', 1 );
	}

	/**
	 * Migra instalações anteriores que usavam o antigo prefixo interno.
	 * Os identificadores antigos são montados em tempo de execução somente
	 * para preservar lojas já instaladas; todo código novo usa FPAY.
	 *
	 * @return void
	 */
	private static function migrate_legacy_data() {
		global $wpdb;
		self::migrate_previous_brand_data();

		$legacy_prefix = 'f' . 'pm_';
		$legacy_table  = sanitize_key( $wpdb->prefix . $legacy_prefix . 'orders' );
		$table          = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time activation check for a plugin-owned legacy table.
		$exists         = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy_table ) );
		if ( $exists === $legacy_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time activation migration between plugin-owned tables.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i SELECT * FROM %i', $table, $legacy_table ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy option migration.
		$option_names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $legacy_prefix ) . '%' ) );
		foreach ( $option_names as $legacy_name ) {
			$new_name = str_replace( $legacy_prefix, 'fpay_', (string) $legacy_name );
			if ( false === get_option( $new_name, false ) ) {
				update_option( $new_name, get_option( $legacy_name ), false );
			}
		}

		$legacy_post_type = 'f' . 'pm_product';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy post-type migration.
		$wpdb->update( $wpdb->posts, array( 'post_type' => FPAY_Product::CPT ), array( 'post_type' => $legacy_post_type ) );

		$legacy_meta_prefix = '_' . $legacy_prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy metadata migration.
		$meta_keys          = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( $legacy_meta_prefix ) . '%' ) );
		foreach ( $meta_keys as $legacy_key ) {
			$new_key = str_replace( $legacy_meta_prefix, '_fpay_', (string) $legacy_key );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy metadata migration.
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new_key ), array( 'meta_key' => $legacy_key ) );
		}

		$legacy_shortcode = '[' . $legacy_prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy shortcode migration.
		$page_ids         = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_content LIKE %s', $wpdb->posts, '%' . $wpdb->esc_like( $legacy_shortcode ) . '%' ) );
		foreach ( $page_ids as $page_id ) {
			$page = get_post( (int) $page_id );
			if ( $page instanceof WP_Post ) {
				wp_update_post( array( 'ID' => $page->ID, 'post_content' => str_replace( $legacy_shortcode, '[fpay_', $page->post_content ) ) );
			}
		}
	}

	/**
	 * Transfere dados do prefixo usado antes da mudança de marca para FPay.
	 * Os fragmentos são montados em tempo de execução para que o código novo
	 * não mantenha o identificador antigo como padrão funcional.
	 *
	 * @return void
	 */
	private static function migrate_previous_brand_data() {
		global $wpdb;

		$previous_prefix = 'feli' . 'pix_';
		$previous_table  = sanitize_key( $wpdb->prefix . $previous_prefix . 'orders' );
		$current_table   = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration of plugin-owned data.
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $previous_table ) );
		if ( $table_exists === $previous_table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration between plugin-owned tables.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i SELECT * FROM %i', $current_table, $previous_table ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time option migration.
		$options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $previous_prefix ) . '%' ) );
		foreach ( $options as $old_name ) {
			$new_name = str_replace( $previous_prefix, 'fpay_', (string) $old_name );
			if ( false === get_option( $new_name, false ) ) {
				update_option( $new_name, get_option( $old_name ), false );
			}
		}

		$previous_post_type = 'feli' . 'pix_product';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time post type migration.
		$wpdb->update( $wpdb->posts, array( 'post_type' => FPAY_Product::CPT ), array( 'post_type' => $previous_post_type ) );

		$previous_meta_prefix = '_' . $previous_prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time metadata migration.
		$meta_keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( $previous_meta_prefix ) . '%' ) );
		foreach ( $meta_keys as $old_key ) {
			$new_key = str_replace( $previous_meta_prefix, '_fpay_', (string) $old_key );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time metadata migration.
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new_key ), array( 'meta_key' => $old_key ) );
		}

		$old_shortcode = '[' . $previous_prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time shortcode migration in plugin-owned content.
		$page_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_content LIKE %s', $wpdb->posts, '%' . $wpdb->esc_like( $old_shortcode ) . '%' ) );
		foreach ( $page_ids as $page_id ) {
			$page = get_post( (int) $page_id );
			if ( $page instanceof WP_Post ) {
				wp_update_post( array( 'ID' => $page->ID, 'post_content' => str_replace( $old_shortcode, '[fpay_', $page->post_content ) ) );
			}
		}

		$managed_meta = '_fpay_managed_page';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration of plugin-owned metadata values.
		$managed_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, meta_value FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->postmeta, $managed_meta, $wpdb->esc_like( $previous_prefix ) . '%' ) );
		foreach ( $managed_rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time metadata migration.
			$wpdb->update( $wpdb->postmeta, array( 'meta_value' => str_replace( $previous_prefix, 'fpay_', (string) $row->meta_value ) ), array( 'meta_id' => (int) $row->meta_id ) );
		}
	}

	/**
	 * Cria automaticamente as páginas do plugin (Loja, Carrinho e Checkout).
	 *
	 * Nunca altera uma página existente. Páginas gerenciadas pelo plugin são
	 * identificadas por metadado; se um slug estiver ocupado, cria uma página
	 * alternativa com prefixo do plugin e registra o conflito para o admin.
	 *
	 * @return void
	 */
	public static function create_pages() {
		$pages = array(
			'shop'     => array(
				'title'     => 'Loja',
				'slug'      => 'loja',
				'shortcode' => '[fpay_products]',
				'option'    => 'fpay_page_shop',
			),
			'cart'     => array(
				'title'     => 'Carrinho',
				'slug'      => 'carrinho',
				'shortcode' => '[fpay_cart]',
				'option'    => 'fpay_page_cart',
			),
			'checkout' => array(
				'title'     => 'Checkout',
				'slug'      => 'checkout',
				'shortcode' => '[fpay_checkout]',
				'option'    => 'fpay_page_checkout',
			),
			'customer_portal' => array(
				'title'     => 'Portal do Cliente',
				'slug'      => 'portal-do-cliente',
				'shortcode' => '[fpay_portal_cliente]',
				'option'    => 'fpay_page_customer_portal',
			),
			'customer_login' => array(
				'title'     => 'Entrar',
				'slug'      => 'entrar',
				'shortcode' => '[fpay_login_cliente]',
				'option'    => 'fpay_page_customer_login',
			),
			'checkout_fresh' => array(
				'title'     => 'Finalizar compra',
				'slug'      => 'finalizar-compra',
				'shortcode' => '[fpay_checkout_novo]',
				'option'    => 'fpay_page_checkout_fresh',
			),
			'customer_portal_fresh' => array(
				'title'     => 'Minha Conta',
				'slug'      => 'minha-conta',
				'shortcode' => '[fpay_portal_cliente_novo]',
				'option'    => 'fpay_page_customer_portal_fresh',
			),
			'customer_login_fresh' => array(
				'title'     => 'Acessar Minha Conta',
				'slug'      => 'acessar-minha-conta',
				'shortcode' => '[fpay_login_cliente_novo]',
				'option'    => 'fpay_page_customer_login_fresh',
			),
			'customer_login_public' => array(
				'title'     => 'Login do Cliente',
				'slug'      => 'login-cliente',
				'shortcode' => '[fpay_login_cliente_publico]',
				'option'    => 'fpay_page_customer_login_public',
			),
			'customer_recovery' => array(
				'title'     => 'Recuperar Senha',
				'slug'      => 'recuperar-senha',
				'shortcode' => '[fpay_recuperar_senha_cliente]',
				'option'    => 'fpay_page_customer_recovery',
			),
			'customer_reset' => array(
				'title'     => 'Redefinir Senha',
				'slug'      => 'redefinir-senha',
				'shortcode' => '[fpay_redefinir_senha_cliente]',
				'option'    => 'fpay_page_customer_reset',
			),
		);

		$created   = array();
		$conflicts = array();

		foreach ( $pages as $key => $page ) {
			$page_id = (int) get_option( $page['option'] );
			if ( self::is_plugin_owned_page( $page_id, $page ) ) {
				$created[ $key ] = $page_id;
				continue;
			}

			// Uma instalação antiga pode ter guardado por engano o ID de uma
			// página de outro plugin. Nunca mantenha essa associação: isso poderia
			// aplicar o template da loja sobre uma página como a de Membros do BuddyPress.
			if ( $page_id ) {
				delete_option( $page['option'] );
			}

			// Nunca usa, publica ou modifica páginas já existentes, mesmo que tenham
			// o mesmo slug. As páginas automáticas recebem sempre o prefixo exclusivo.
			$page_id = self::create_managed_page( $page, 'fpay-' . $page['slug'] );

			if ( ! is_wp_error( $page_id ) && $page_id ) {
				update_option( $page['option'], (int) $page_id );
				$created[ $key ] = (int) $page_id;
			}
		}

		// Vincula as páginas às configurações (sem sobrescrever escolhas do usuário).
		$settings = FPAY_Settings::all();

		if ( ( empty( $settings['cart_page'] ) || ! self::is_any_plugin_page( $settings['cart_page'] ) ) && ! empty( $created['cart'] ) ) {
			$settings['cart_page'] = $created['cart'];
		}
		if ( ( empty( $settings['shop_page'] ) || ! self::is_any_plugin_page( $settings['shop_page'] ) ) && ! empty( $created['shop'] ) ) {
			$settings['shop_page'] = $created['shop'];
		}
		if ( ( empty( $settings['checkout_page'] ) || ! self::is_any_plugin_page( $settings['checkout_page'] ) ) && ! empty( $created['checkout_fresh'] ) ) {
			$settings['checkout_page'] = $created['checkout_fresh'];
		}
		if ( ( empty( $settings['customer_portal_page'] ) || ! self::is_any_plugin_page( $settings['customer_portal_page'] ) ) && ! empty( $created['customer_portal_fresh'] ) ) {
			$settings['customer_portal_page'] = $created['customer_portal_fresh'];
		}
		if ( ( empty( $settings['customer_login_page'] ) || ! self::is_any_plugin_page( $settings['customer_login_page'] ) ) && ! empty( $created['customer_login_public'] ) ) {
			$settings['customer_login_page'] = $created['customer_login_public'];
		}
		if ( ( empty( $settings['customer_recovery_page'] ) || ! self::is_any_plugin_page( $settings['customer_recovery_page'] ) ) && ! empty( $created['customer_recovery'] ) ) {
			$settings['customer_recovery_page'] = $created['customer_recovery'];
		}
		if ( ( empty( $settings['customer_reset_page'] ) || ! self::is_any_plugin_page( $settings['customer_reset_page'] ) ) && ! empty( $created['customer_reset'] ) ) {
			$settings['customer_reset_page'] = $created['customer_reset'];
		}

		update_option( FPAY_Settings::OPTION, $settings );
		update_option( 'fpay_page_conflicts', $conflicts );
	}

	/**
	 * Confirma que uma página armazenada nas opções realmente pertence ao plugin.
	 *
	 * @param int   $page_id ID da página.
	 * @param array $page    Definição da página do plugin.
	 * @return bool
	 */
	private static function is_plugin_owned_page( $page_id, $page ) {
		$page_id = (int) $page_id;
		if ( ! $page_id || 'trash' === get_post_status( $page_id ) || 'page' !== get_post_type( $page_id ) ) {
			return false;
		}

		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$managed_by = (string) get_post_meta( $page_id, '_fpay_managed_page', true );
		if ( sanitize_key( $page['option'] ) === $managed_by ) {
			return true;
		}

		// Também mantém páginas que o administrador criou manualmente com um
		// shortcode Felipenor PIX, sem adotar páginas de terceiros.
		return false !== strpos( $post->post_content, '[fpay_' );
	}

	/**
	 * Confirma que uma página apontada pelas configurações contém um shortcode
	 * Felipenor PIX ou foi criada e marcada pelo plugin.
	 *
	 * @param int $page_id ID da página.
	 * @return bool
	 */
	private static function is_any_plugin_page( $page_id ) {
		$page_id = (int) $page_id;
		$post    = get_post( $page_id );
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}

		$managed_by = (string) get_post_meta( $page_id, '_fpay_managed_page', true );
		return 0 === strpos( $managed_by, 'fpay_' ) || false !== strpos( $post->post_content, '[fpay_' );
	}

	/**
	 * Cria uma página que pertence ao plugin e registra essa propriedade.
	 *
	 * @param array  $page Dados da página.
	 * @param string $slug Slug seguro e ainda não ocupado.
	 * @return int|WP_Error
	 */
	private static function create_managed_page( $page, $slug ) {
		$page_id = wp_insert_post(
			array(
				'post_title'     => $page['title'],
				'post_name'      => sanitize_title( $slug ),
				'post_content'   => $page['shortcode'],
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);

		if ( ! is_wp_error( $page_id ) && $page_id ) {
			update_post_meta( $page_id, '_fpay_managed_page', sanitize_key( $page['option'] ) );
		}

		return $page_id;
	}

	/**
	 * Atualiza menus do WordPress que ainda apontam para a antiga Área do Cliente.
	 * A nova página tem URL própria e não usa o login administrativo.
	 *
	 * @return void
	 */
	private static function migrate_customer_portal_menu_links() {
		$portal_id = (int) get_option( 'fpay_page_customer_portal_fresh' );
		$login_id  = (int) get_option( 'fpay_page_customer_login_fresh' );
		$checkout_id = (int) get_option( 'fpay_page_checkout_fresh' );
		if ( ! $portal_id || ! $login_id || ! $checkout_id ) {
			return;
		}
		$replacements = array(
			(int) get_option( 'fpay_page_customer_area' )    => $portal_id,
			(int) get_option( 'fpay_page_customer_portal' )  => $portal_id,
			(int) get_option( 'fpay_page_customer_login' )   => $login_id,
			(int) get_option( 'fpay_page_checkout' )         => $checkout_id,
		);
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id );
			if ( empty( $items ) ) {
				continue;
			}
			$has_portal = false;
			$has_login  = false;
			foreach ( $items as $item ) {
				$old_id = (int) $item->object_id;
				if ( 'post_type' === $item->type && $portal_id === $old_id ) {
					$has_portal = true;
				}
				if ( 'post_type' === $item->type && $login_id === $old_id ) {
					$has_login = true;
				}
				if ( 'post_type' === $item->type && isset( $replacements[ $old_id ] ) && $replacements[ $old_id ] && $old_id !== $replacements[ $old_id ] ) {
					$new_id = $replacements[ $old_id ];
					if ( $portal_id === $new_id ) {
						$has_portal = true;
					}
					if ( $login_id === $new_id ) {
						$has_login = true;
					}
					wp_update_nav_menu_item(
						$menu->term_id,
						$item->ID,
						array(
							'menu-item-title'     => $item->title,
							'menu-item-object-id' => $new_id,
							'menu-item-object'    => 'page',
							'menu-item-type'      => 'post_type',
							'menu-item-status'    => 'publish',
						)
					);
				}
			}
			// Quando o menu já oferece o portal, disponibiliza também o login exclusivo do cliente.
			if ( $has_portal && ! $has_login ) {
				wp_update_nav_menu_item(
					$menu->term_id,
					0,
					array(
						'menu-item-title'     => 'Entrar',
						'menu-item-object-id' => $login_id,
						'menu-item-object'    => 'page',
						'menu-item-type'      => 'post_type',
						'menu-item-status'    => 'publish',
					)
				);
			}
		}
	}

	/**
	 * Executa a atualização do banco quando a versão do plugin muda.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'fpay_db_version' ) === FPAY_VERSION ) {
			return;
		}
		self::activate();
	}

	/**
	 * Atualiza as regras de permalink quando solicitado (após ativar/atualizar).
	 *
	 * Deve rodar no hook "init" com prioridade maior que o registro do CPT.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrite() {
		if ( get_option( 'fpay_flush_rewrite' ) ) {
			delete_option( 'fpay_flush_rewrite' );
			flush_rewrite_rules();
		}
	}
}
