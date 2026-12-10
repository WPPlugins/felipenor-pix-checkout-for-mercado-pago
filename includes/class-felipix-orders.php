<?php
/**
 * Gerenciamento de pedidos: persistência, webhook e página administrativa.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Camada de dados e integração dos pedidos PIX.
 */
class FELIPIX_Orders {

	/**
	 * Grupo de cache exclusivo das leituras de pedidos.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'felipix_orders';

	/**
	 * Construtor: registra hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_felipix_delete_order', array( $this, 'handle_delete_order' ) );
		add_action( 'admin_post_felipix_update_order_status', array( $this, 'handle_update_order_status' ) );
		add_action( 'admin_post_felipix_update_fulfillment', array( $this, 'handle_update_fulfillment' ) );
		add_action( 'admin_post_felipix_update_customer', array( $this, 'handle_update_customer' ) );
		add_action( 'admin_post_felipix_delete_customer', array( $this, 'handle_delete_customer' ) );
		add_action( 'admin_notices', array( $this, 'order_delete_notice' ) );
		add_action( 'admin_notices', array( $this, 'order_status_notice' ) );
		add_action( 'admin_notices', array( $this, 'fulfillment_notice' ) );
		add_action( 'admin_notices', array( $this, 'customer_action_notice' ) );
		add_action( 'rest_api_init', array( $this, 'register_webhook' ) );
		add_action( 'wp_ajax_felipix_status', array( $this, 'ajax_status' ) );
		add_action( 'wp_ajax_nopriv_felipix_status', array( $this, 'ajax_status' ) );
	}

	/**
	 * Nome completo da tabela.
	 *
	 * @return string
	 */
	public static function table() {
		return FELIPIX_Install::table_name();
	}

	/**
	 * Retorna uma chave que muda sempre que um pedido é alterado.
	 *
	 * @param string $suffix Parte específica da consulta.
	 * @return string
	 */
	private static function cache_key( $suffix ) {
		$version = (string) get_option( 'felipix_orders_cache_version', '0' );
		return 'felipix_orders_' . md5( $version . '|' . $suffix );
	}

	/**
	 * Invalida leituras em cache após uma alteração nos pedidos.
	 *
	 * @return void
	 */
	private static function invalidate_cache() {
		update_option( 'felipix_orders_cache_version', (string) microtime( true ), false );
	}

	/**
	 * Mapa de status do Mercado Pago para status local.
	 *
	 * @param string $mp_status Status retornado pela API.
	 * @return string
	 */
	public static function map_status( $mp_status ) {
		switch ( $mp_status ) {
			case 'approved':
				return 'paid';
			case 'rejected':
			case 'cancelled':
				return 'rejected';
			case 'refunded':
			case 'charged_back':
				return 'refunded';
			default:
				return 'pending';
		}
	}

	/**
	 * Rótulos amigáveis dos status locais.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'pending'  => 'Aguardando pagamento',
			'paid'     => 'Pago',
			'refund_requested' => 'Reembolso solicitado',
			'rejected' => 'Recusado',
			'refunded' => 'Estornado',
			'cancelled' => 'Cancelado',
		);
	}

	/**
	 * Rótulos dos estados de entrega de produtos físicos.
	 *
	 * @return array
	 */
	public static function fulfillment_labels() {
		return array(
			'processing'         => 'Em preparação',
			'posted'             => 'Postado',
			'in_transit'         => 'Em trânsito',
			'out_for_delivery'   => 'Saiu para entrega',
			'delivered'          => 'Entregue',
			'delivery_exception' => 'Problema na entrega',
		);
	}

	/**
	 * Cria um pedido local.
	 *
	 * @param array $data Dados do pedido.
	 * @return array|WP_Error { id, order_key }
	 */
	public static function create_order( $data ) {
		global $wpdb;

		$order_key = 'FELIPIX-' . strtoupper( wp_generate_uuid4() );
		$now       = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes use the plugin's own custom table.
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'order_key'             => $order_key,
				'user_id'               => isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0,
				'product_id'            => isset( $data['product_id'] ) ? absint( $data['product_id'] ) : 0,
				'items'                 => isset( $data['items'] ) ? wp_json_encode( $data['items'] ) : '',
				'custom_fields'         => isset( $data['custom_fields'] ) ? wp_json_encode( $data['custom_fields'] ) : '',
				'description'           => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
				'amount'                => isset( $data['amount'] ) ? (float) $data['amount'] : 0,
				'status'                => 'pending',
				'payer_name'            => isset( $data['payer_name'] ) ? sanitize_text_field( $data['payer_name'] ) : '',
				'payer_email'           => isset( $data['payer_email'] ) ? sanitize_email( $data['payer_email'] ) : '',
				'payer_doc'             => isset( $data['payer_doc'] ) ? sanitize_text_field( $data['payer_doc'] ) : '',
				'shipping_name'         => isset( $data['shipping_name'] ) ? sanitize_text_field( $data['shipping_name'] ) : '',
				'shipping_address'      => isset( $data['shipping_address'] ) ? sanitize_text_field( $data['shipping_address'] ) : '',
				'shipping_number'       => isset( $data['shipping_number'] ) ? sanitize_text_field( $data['shipping_number'] ) : '',
				'shipping_complement'   => isset( $data['shipping_complement'] ) ? sanitize_text_field( $data['shipping_complement'] ) : '',
				'shipping_neighborhood' => isset( $data['shipping_neighborhood'] ) ? sanitize_text_field( $data['shipping_neighborhood'] ) : '',
				'shipping_city'         => isset( $data['shipping_city'] ) ? sanitize_text_field( $data['shipping_city'] ) : '',
				'shipping_state'        => isset( $data['shipping_state'] ) ? sanitize_text_field( $data['shipping_state'] ) : '',
				'shipping_zip'          => isset( $data['shipping_zip'] ) ? sanitize_text_field( $data['shipping_zip'] ) : '',
				'shipping_phone'        => isset( $data['shipping_phone'] ) ? sanitize_text_field( $data['shipping_phone'] ) : '',
				'created_at'            => $now,
				'updated_at'            => $now,
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_Error( 'felipix_db_error', 'Não foi possível salvar o pedido.' );
		}

		self::invalidate_cache();

		return array(
			'id'        => (int) $wpdb->insert_id,
			'order_key' => $order_key,
		);
	}

	/**
	 * Busca um pedido pela chave.
	 *
	 * @param string $order_key Chave do pedido.
	 * @return array|null
	 */
	public static function get_by_key( $order_key ) {
		global $wpdb;
		$order_key = sanitize_text_field( $order_key );
		$cache_key = self::cache_key( 'key:' . $order_key );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$row   = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE order_key = %s LIMIT 1', $table, $order_key ),
			ARRAY_A
		);
		$row = $row ? $row : null;
		wp_cache_set( $cache_key, $row, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $row;
	}

	/**
	 * Busca um pedido pelo ID interno.
	 *
	 * @param int $id ID do pedido.
	 * @return array|null
	 */
	public static function get_by_id( $id ) {
		global $wpdb;

		$id        = absint( $id );
		$cache_key = self::cache_key( 'id:' . $id );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$row   = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $id ),
			ARRAY_A
		);

		$row = $row ? $row : null;
		wp_cache_set( $cache_key, $row, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $row;
	}

	/**
	 * Busca um pedido pelo ID do pagamento do Mercado Pago.
	 *
	 * @param string|int $payment_id ID do pagamento.
	 * @return array|null
	 */
	public static function get_by_payment( $payment_id ) {
		global $wpdb;
		$payment_id = (string) $payment_id;
		$cache_key  = self::cache_key( 'payment:' . $payment_id );
		$cached     = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$row   = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE mp_payment_id = %s LIMIT 1', $table, $payment_id ),
			ARRAY_A
		);
		$row = $row ? $row : null;
		wp_cache_set( $cache_key, $row, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $row;
	}

	/**
	 * Atualiza campos de um pedido.
	 *
	 * @param int   $id   ID do pedido.
	 * @param array $data Campos a atualizar.
	 * @return bool True when the update completed without a database error.
	 */
	public static function update_order( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes use the plugin's own custom table and immediately invalidate its cache.
		$updated = false !== $wpdb->update( self::table(), $data, array( 'id' => absint( $id ) ) );
		if ( $updated ) {
			self::invalidate_cache();
		}
		return $updated;
	}

	/**
	 * Registra uma solicitação de reembolso feita pelo titular do pedido.
	 * Não executa estorno automático no Mercado Pago: a decisão permanece com a loja.
	 *
	 * @param int    $order_id ID do pedido.
	 * @param int    $user_id  ID do cliente conectado.
	 * @param string $note     Motivo informado pelo cliente.
	 * @return bool|WP_Error
	 */
	public static function request_refund( $order_id, $user_id, $note = '' ) {
		$order = self::get_by_id( $order_id );
		if ( ! $order || (int) $order['user_id'] !== absint( $user_id ) ) {
			return new WP_Error( 'felipix_refund_not_allowed', 'Pedido não encontrado para esta conta.' );
		}
		if ( 'paid' !== $order['status'] ) {
			return new WP_Error( 'felipix_refund_unavailable', 'O reembolso pode ser solicitado somente para pedidos pagos.' );
		}

		return self::update_order(
			$order_id,
			array(
				'status'              => 'refund_requested',
				'refund_requested_at' => current_time( 'mysql' ),
				'refund_request_note' => sanitize_textarea_field( $note ),
			)
		);
	}

	/**
	 * Exclui permanentemente um pedido pelo ID.
	 *
	 * @param int $id ID do pedido.
	 * @return bool True quando o registro foi excluído.
	 */
	public static function delete_order( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes are performed on the plugin's own custom table and immediately invalidate its cache.
		$deleted = $wpdb->delete(
			self::table(),
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);

		$deleted = false !== $deleted && $deleted > 0;
		if ( $deleted ) {
			self::invalidate_cache();
		}
		return $deleted;
	}

	/**
	 * Lista os pedidos mais recentes.
	 *
	 * @param int $limit Quantidade.
	 * @return array
	 */
	public static function get_orders( $limit = 100 ) {
		global $wpdb;
		$limit     = max( 1, absint( $limit ) );
		$cache_key = self::cache_key( 'all:' . $limit );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ),
			ARRAY_A
		);
		$rows = $rows ? $rows : array();
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Retorna a quantidade de pedidos criados desde a última visita à tela Pedidos.
	 * A primeira execução cria uma linha de base para não notificar pedidos históricos.
	 *
	 * @return int
	 */
	public static function unread_orders_count() {
		$latest_orders = self::get_orders( 1 );
		$latest_id     = ! empty( $latest_orders[0]['id'] ) ? absint( $latest_orders[0]['id'] ) : 0;
		$seen_id       = get_option( 'felipix_orders_last_seen_id', false );

		if ( false === $seen_id ) {
			update_option( 'felipix_orders_last_seen_id', $latest_id, false );
			return 0;
		}

		$seen_id = absint( $seen_id );
		if ( ! $latest_id || $latest_id <= $seen_id ) {
			return 0;
		}

		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This notification count is ephemeral and must query current rows.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id > %d', $table, $seen_id ) );
	}

	/**
	 * Marca os pedidos existentes como visualizados ao abrir a tela Pedidos.
	 *
	 * @return void
	 */
	public static function mark_orders_seen() {
		$latest_orders = self::get_orders( 1 );
		$latest_id     = ! empty( $latest_orders[0]['id'] ) ? absint( $latest_orders[0]['id'] ) : 0;
		update_option( 'felipix_orders_last_seen_id', $latest_id, false );
	}

	/**
	 * Estatísticas gerais dos pedidos.
	 *
	 * @return array { total, paid, pending, revenue }
	 */
	public static function stats() {
		global $wpdb;
		$cache_key = self::cache_key( 'stats' );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
				COUNT(*) AS total,
				SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid,
				SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
				SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS revenue
			FROM %i",
				$table
			),
			ARRAY_A
		);

		$stats = array(
			'total'   => isset( $row['total'] ) ? (int) $row['total'] : 0,
			'paid'    => isset( $row['paid'] ) ? (int) $row['paid'] : 0,
			'pending' => isset( $row['pending'] ) ? (int) $row['pending'] : 0,
			'revenue' => isset( $row['revenue'] ) ? (float) $row['revenue'] : 0,
		);
		wp_cache_set( $cache_key, $stats, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $stats;
	}

	/**
	 * Lista os clientes agregados a partir dos pedidos (agrupados por e-mail).
	 *
	 * @param int $limit Quantidade.
	 * @return array
	 */
	public static function get_customers( $limit = 200 ) {
		global $wpdb;
		$limit     = max( 1, absint( $limit ) );
		$cache_key = self::cache_key( 'customers:' . $limit );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					payer_name,
					payer_email,
					payer_doc,
					COUNT(*) AS orders_count,
					SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS total_spent,
					MAX(created_at) AS last_order
				FROM %i
				WHERE payer_email <> ''
				GROUP BY payer_email
				ORDER BY total_spent DESC, last_order DESC
				LIMIT %d",
				$table,
				$limit
			),
			ARRAY_A
		);
		$rows = $rows ? $rows : array();
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Atualiza os dados de um cliente em todos os pedidos ligados ao e-mail atual.
	 *
	 * @param string $current_email E-mail atual do cliente.
	 * @param array  $data          Dados atualizados do cliente.
	 * @return bool True quando não houve erro no banco.
	 */
	public static function update_customer( $current_email, $data ) {
		global $wpdb;

		$table = self::table();
		$values = array(
			'payer_name'  => isset( $data['payer_name'] ) ? sanitize_text_field( $data['payer_name'] ) : '',
			'payer_email' => isset( $data['payer_email'] ) ? sanitize_email( $data['payer_email'] ) : '',
			'payer_doc'   => isset( $data['payer_doc'] ) ? sanitize_text_field( $data['payer_doc'] ) : '',
			'updated_at'  => current_time( 'mysql' ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Updates the plugin's own order table and immediately invalidate its cache.
		$updated = false !== $wpdb->update( $table, $values, array( 'payer_email' => sanitize_email( $current_email ) ) );
		if ( $updated ) {
			self::invalidate_cache();
		}
		return $updated;
	}

	/**
	 * Apaga todos os pedidos associados a um cliente.
	 *
	 * @param string $email E-mail do cliente.
	 * @return bool True quando não houve erro no banco.
	 */
	public static function delete_customer( $email ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deletes records from the plugin's own order table and immediately invalidate its cache.
		$deleted = false !== $wpdb->delete( self::table(), array( 'payer_email' => sanitize_email( $email ) ), array( '%s' ) );
		if ( $deleted ) {
			self::invalidate_cache();
		}
		return $deleted;
	}

	/**
	 * Lista os pedidos de um e-mail (Área do Cliente).
	 *
	 * @param string $email E-mail do cliente.
	 * @param int    $limit Quantidade.
	 * @return array
	 */
	public static function get_by_email( $email, $limit = 50 ) {
		global $wpdb;
		$email     = sanitize_email( $email );
		$limit     = max( 1, absint( $limit ) );
		$cache_key = self::cache_key( 'email:' . md5( $email ) . ':' . $limit );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE payer_email = %s ORDER BY id DESC LIMIT %d',
				$table,
				$email,
				$limit
			),
			ARRAY_A
		);
		$rows = $rows ? $rows : array();
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Lista pedidos associados com segurança a uma conta WordPress.
	 *
	 * @param int $user_id ID do usuário.
	 * @param int $limit   Quantidade máxima.
	 * @return array
	 */
	public static function get_by_user( $user_id, $limit = 50 ) {
		global $wpdb;

		$user_id   = absint( $user_id );
		$limit     = max( 1, absint( $limit ) );
		$cache_key = self::cache_key( 'user:' . $user_id . ':' . $limit );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads the plugin's own custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', $table, $user_id, $limit ),
			ARRAY_A
		);

		$rows = $rows ? $rows : array();
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Registra a rota de webhook do Mercado Pago.
	 *
	 * @return void
	 */
	public function register_webhook() {
		$route_args = array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_webhook' ),
			'permission_callback' => '__return_true',
		);
		register_rest_route( 'felipix/v1', '/webhook', $route_args );

		// Mantém notificações PIX já criadas em versões anteriores funcionando.
		$legacy_namespace = 'f' . 'pm/v1';
		register_rest_route( $legacy_namespace, '/webhook', $route_args );
	}

	/**
	 * URL pública do webhook.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'felipix/v1/webhook' );
	}

	/**
	 * Processa a notificação do Mercado Pago.
	 *
	 * @param WP_REST_Request $request Requisição.
	 * @return WP_REST_Response
	 */
	public function handle_webhook( $request ) {
		$params   = $request->get_params();
		$json     = $request->get_json_params();
		$body     = is_array( $json ) ? $json : $params;

		// O ID do pagamento chega em "data.id" (novo) ou via query (antigo).
		$payment_id = '';
		if ( isset( $body['data']['id'] ) ) {
			$payment_id = $body['data']['id'];
		} elseif ( isset( $params['data_id'] ) ) {
			$payment_id = $params['data_id'];
		} elseif ( isset( $params['id'] ) ) {
			$payment_id = $params['id'];
		}

		if ( '' === $payment_id ) {
			return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'sem_id' ), 200 );
		}

		$payment = FELIPIX_MercadoPago::get_payment( $payment_id );
		if ( is_wp_error( $payment ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => $payment->get_error_message() ), 200 );
		}

		$order = null;
		if ( ! empty( $payment['external_reference'] ) ) {
			$order = self::get_by_key( $payment['external_reference'] );
		}
		if ( ! $order ) {
			$order = self::get_by_payment( $payment_id );
		}
		if ( ! $order ) {
			return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'pedido_nao_encontrado' ), 200 );
		}

		$this->apply_payment( $order, $payment );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Aplica os dados do pagamento a um pedido.
	 *
	 * @param array $order   Pedido (linha do banco).
	 * @param array $payment Pagamento da API.
	 * @return void
	 */
	public function apply_payment( $order, $payment ) {
		$pix        = FELIPIX_MercadoPago::extract_pix_data( $payment );
		$local_stat = self::map_status( isset( $payment['status'] ) ? $payment['status'] : 'pending' );

		self::update_order(
			$order['id'],
			array(
				'status'         => $local_stat,
				'mp_payment_id'  => isset( $payment['id'] ) ? (string) $payment['id'] : $order['mp_payment_id'],
				'qr_code'        => $pix['qr_code'],
				'qr_code_base64' => $pix['qr_code_base64'],
				'ticket_url'     => $pix['ticket_url'],
			)
		);
	}

	/**
	 * AJAX: consulta o status atual de um pedido.
	 *
	 * @return void
	 */
	public function ajax_status() {
		check_ajax_referer( 'felipix_nonce', 'nonce' );

		$order_key = isset( $_POST['order_key'] ) ? sanitize_text_field( wp_unslash( $_POST['order_key'] ) ) : '';
		if ( '' === $order_key ) {
			wp_send_json_error( array( 'message' => 'Pedido inválido.' ) );
		}

		$order = self::get_by_key( $order_key );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Pedido não encontrado.' ) );
		}

		// Reconsulta a API apenas enquanto o pagamento está pendente.
		if ( 'pending' === $order['status'] && ! empty( $order['mp_payment_id'] ) ) {
			$payment = FELIPIX_MercadoPago::get_payment( $order['mp_payment_id'] );
			if ( ! is_wp_error( $payment ) ) {
				$this->apply_payment( $order, $payment );
				$order = self::get_by_key( $order_key );
			}
		}

		wp_send_json_success(
			array(
				'status'  => $order['status'],
				'label'   => $this->status_label( $order['status'] ),
				'paid'    => ( 'paid' === $order['status'] ),
			)
		);
	}

	/**
	 * Rótulo amigável de um status local.
	 *
	 * @param string $status Status local.
	 * @return string
	 */
	public function status_label( $status ) {
		$labels = self::status_labels();
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Processa a exclusão de um pedido enviada por uma tela administrativa.
	 *
	 * @return void
	 */
	public function handle_delete_order() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para excluir pedidos.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		check_admin_referer( 'felipix_delete_order' );
		$order_id = isset( $_POST['felipix_order_id'] ) ? absint( $_POST['felipix_order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( esc_html__( 'Pedido inválido.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=felipix-orders' );
		}

		$notice = self::delete_order( $order_id ) ? 'deleted' : 'error';
		wp_safe_redirect( add_query_arg( array( 'felipix_order_delete' => $notice, '_felipix_notice' => wp_create_nonce( 'felipix_order_delete_notice' ) ), $redirect ) );
		exit;
	}

	/**
	 * Exibe uma mensagem após a tentativa de exclusão de um pedido.
	 *
	 * @return void
	 */
	public function order_delete_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['felipix_order_delete'], $_GET['_felipix_notice'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_order_delete_notice' ) ) {
			return;
		}

		$result = sanitize_key( wp_unslash( $_GET['felipix_order_delete'] ) );
		if ( 'deleted' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>Pedido apagado permanentemente.</p></div>';
		} elseif ( 'error' === $result ) {
			echo '<div class="notice notice-error is-dismissible"><p>Não foi possível apagar o pedido. Ele pode já ter sido removido.</p></div>';
		}
	}

	/**
	 * Exibe mensagem após editar ou apagar um cliente.
	 *
	 * @return void
	 */
	public function customer_action_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['felipix_customer_action'], $_GET['_felipix_notice'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_customer_notice' ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_GET['felipix_customer_action'] ) );
		if ( 'updated' === $action ) {
			echo '<div class="notice notice-success is-dismissible"><p>Dados do cliente atualizados em seus pedidos.</p></div>';
		} elseif ( 'deleted' === $action ) {
			echo '<div class="notice notice-success is-dismissible"><p>Cliente e seus pedidos foram apagados permanentemente.</p></div>';
		} elseif ( 'error' === $action ) {
			echo '<div class="notice notice-error is-dismissible"><p>Não foi possível concluir a ação para o cliente.</p></div>';
		}
	}

	/**
	 * Processa a alteração manual de status de um pedido.
	 *
	 * @return void
	 */
	public function handle_update_order_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para atualizar pedidos.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		check_admin_referer( 'felipix_update_order_status' );
		$order_id = isset( $_POST['felipix_order_id'] ) ? absint( $_POST['felipix_order_id'] ) : 0;
		$status   = isset( $_POST['felipix_order_status'] ) ? sanitize_key( wp_unslash( $_POST['felipix_order_status'] ) ) : '';
		$labels   = self::status_labels();
		if ( ! $order_id || ! isset( $labels[ $status ] ) ) {
			wp_die( esc_html__( 'Pedido ou status inválido.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = admin_url( 'admin.php?page=felipix-orders' );
		}

		$order  = self::get_by_id( $order_id );
		$updated = false;
		if ( $order ) {
			$updated = self::update_order( $order_id, array( 'status' => $status ) );
		}

		wp_safe_redirect( add_query_arg( array( 'felipix_order_status' => $updated ? 'updated' : 'error', '_felipix_notice' => wp_create_nonce( 'felipix_order_status_notice' ) ), $redirect ) );
		exit;
	}

	/**
	 * Atualiza manualmente o acompanhamento da entrega de um pedido físico.
	 *
	 * @return void
	 */
	public function handle_update_fulfillment() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para atualizar entregas.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}
		check_admin_referer( 'felipix_update_fulfillment' );

		$order_id = isset( $_POST['felipix_order_id'] ) ? absint( $_POST['felipix_order_id'] ) : 0;
		$status   = isset( $_POST['felipix_fulfillment_status'] ) ? sanitize_key( wp_unslash( $_POST['felipix_fulfillment_status'] ) ) : '';
		$labels   = self::fulfillment_labels();
		if ( ! $order_id || ! isset( $labels[ $status ] ) ) {
			wp_die( esc_html__( 'Pedido ou status de entrega inválido.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$updated = self::update_order(
			$order_id,
			array(
				'fulfillment_status' => $status,
				'tracking_code'      => isset( $_POST['felipix_tracking_code'] ) ? sanitize_text_field( wp_unslash( $_POST['felipix_tracking_code'] ) ) : '',
				'tracking_location'  => isset( $_POST['felipix_tracking_location'] ) ? sanitize_text_field( wp_unslash( $_POST['felipix_tracking_location'] ) ) : '',
				'tracking_note'      => isset( $_POST['felipix_tracking_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['felipix_tracking_note'] ) ) : '',
			)
		);

		wp_safe_redirect( add_query_arg( array( 'felipix_fulfillment' => $updated ? 'updated' : 'error', '_felipix_notice' => wp_create_nonce( 'felipix_fulfillment_notice' ) ), admin_url( 'admin.php?page=felipix-orders' ) ) );
		exit;
	}

	/**
	 * Exibe o formulário de atualização do rastreio da entrega.
	 *
	 * @param array $order Dados do pedido.
	 * @return void
	 */
	public static function render_fulfillment_form( $order ) {
		$order_id = isset( $order['id'] ) ? absint( $order['id'] ) : 0;
		if ( ! $order_id || empty( $order['shipping_address'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = isset( $order['fulfillment_status'] ) ? $order['fulfillment_status'] : 'processing';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="min-width:190px;">
			<input type="hidden" name="action" value="felipix_update_fulfillment" />
			<input type="hidden" name="felipix_order_id" value="<?php echo esc_attr( (string) $order_id ); ?>" />
			<?php wp_nonce_field( 'felipix_update_fulfillment' ); ?>
			<select name="felipix_fulfillment_status" aria-label="Status da entrega">
				<?php foreach ( self::fulfillment_labels() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
			</select>
			<label style="display:block;margin-top:6px;font-weight:600;">Onde está o produto?</label>
			<input type="text" name="felipix_tracking_location" value="<?php echo esc_attr( isset( $order['tracking_location'] ) ? $order['tracking_location'] : '' ); ?>" placeholder="Ex.: Centro de distribuição de Rio Branco" style="width:100%;margin-top:4px;" />
			<input type="text" name="felipix_tracking_code" value="<?php echo esc_attr( isset( $order['tracking_code'] ) ? $order['tracking_code'] : '' ); ?>" placeholder="Código de rastreio" style="width:100%;margin-top:4px;" />
			<textarea name="felipix_tracking_note" rows="2" placeholder="Mensagem ou observação para o cliente" style="width:100%;margin-top:4px;"><?php echo esc_textarea( isset( $order['tracking_note'] ) ? $order['tracking_note'] : '' ); ?></textarea>
			<button type="submit" class="button" style="margin-top:4px;">Atualizar entrega</button>
		</form>
		<?php
	}

	/**
	 * Exibe uma mensagem após a atualização manual de status.
	 *
	 * @return void
	 */
	public function order_status_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['felipix_order_status'], $_GET['_felipix_notice'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_order_status_notice' ) ) {
			return;
		}

		$result = sanitize_key( wp_unslash( $_GET['felipix_order_status'] ) );
		if ( 'updated' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>Status do pedido atualizado. Pedidos marcados como pagos entram no faturamento do Painel.</p></div>';
		} elseif ( 'error' === $result ) {
			echo '<div class="notice notice-error is-dismissible"><p>Não foi possível atualizar o status do pedido.</p></div>';
		}
	}

	/**
	 * Exibe uma mensagem após atualizar o acompanhamento da entrega.
	 *
	 * @return void
	 */
	public function fulfillment_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['felipix_fulfillment'], $_GET['_felipix_notice'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_felipix_notice'] ) ), 'felipix_fulfillment_notice' ) ) {
			return;
		}

		$result = sanitize_key( wp_unslash( $_GET['felipix_fulfillment'] ) );
		if ( 'updated' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>Informações de entrega atualizadas.</p></div>';
		} elseif ( 'error' === $result ) {
			echo '<div class="notice notice-error is-dismissible"><p>Não foi possível atualizar as informações de entrega.</p></div>';
		}
	}

	/**
	 * Processa a edição de um cliente.
	 *
	 * @return void
	 */
	public function handle_update_customer() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para editar clientes.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		check_admin_referer( 'felipix_update_customer' );
		$current_email = isset( $_POST['felipix_current_email'] ) ? sanitize_email( wp_unslash( $_POST['felipix_current_email'] ) ) : '';
		$email         = isset( $_POST['felipix_customer_email'] ) ? sanitize_email( wp_unslash( $_POST['felipix_customer_email'] ) ) : '';
		if ( ! is_email( $current_email ) || ! is_email( $email ) ) {
			wp_die( esc_html__( 'Informe um e-mail válido.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$updated = self::update_customer(
			$current_email,
			array(
				'payer_name'  => isset( $_POST['felipix_customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['felipix_customer_name'] ) ) : '',
				'payer_email' => $email,
				'payer_doc'   => isset( $_POST['felipix_customer_doc'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['felipix_customer_doc'] ) ) ) : '',
			)
		);

		wp_safe_redirect( add_query_arg( array( 'felipix_customer_action' => $updated ? 'updated' : 'error', '_felipix_notice' => wp_create_nonce( 'felipix_customer_notice' ) ), admin_url( 'admin.php?page=felipix-customers' ) ) );
		exit;
	}

	/**
	 * Processa a exclusão de um cliente e de seus pedidos associados.
	 *
	 * @return void
	 */
	public function handle_delete_customer() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Você não tem permissão para apagar clientes.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		check_admin_referer( 'felipix_delete_customer' );
		$email = isset( $_POST['felipix_customer_email'] ) ? sanitize_email( wp_unslash( $_POST['felipix_customer_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_die( esc_html__( 'Cliente inválido.', 'felipenor-pix-checkout-for-mercado-pago' ) );
		}

		$deleted = self::delete_customer( $email );
		wp_safe_redirect( add_query_arg( array( 'felipix_customer_action' => $deleted ? 'deleted' : 'error', '_felipix_notice' => wp_create_nonce( 'felipix_customer_notice' ) ), admin_url( 'admin.php?page=felipix-customers' ) ) );
		exit;
	}

	/**
	 * Exibe o seletor de status para uso nas telas administrativas.
	 *
	 * @param array $order Dados do pedido.
	 * @return void
	 */
	public static function render_status_form( $order ) {
		$order_id = isset( $order['id'] ) ? absint( $order['id'] ) : 0;
		$status   = isset( $order['status'] ) ? sanitize_key( $order['status'] ) : 'pending';
		$labels   = self::status_labels();
		if ( ! $order_id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="felipix_update_order_status" />
			<input type="hidden" name="felipix_order_id" value="<?php echo esc_attr( (string) $order_id ); ?>" />
			<?php wp_nonce_field( 'felipix_update_order_status' ); ?>
			<select name="felipix_order_status" aria-label="Status do pedido">
				<?php foreach ( $labels as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button">Salvar</button>
		</form>
		<?php
	}

	/**
	 * Exibe o formulário de exclusão de um pedido para uso nas telas administrativas.
	 *
	 * @param int $order_id ID do pedido.
	 * @return void
	 */
	public static function render_delete_form( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
			<input type="hidden" name="action" value="felipix_delete_order" />
			<input type="hidden" name="felipix_order_id" value="<?php echo esc_attr( (string) $order_id ); ?>" />
			<?php wp_nonce_field( 'felipix_delete_order' ); ?>
			<button type="submit" class="button button-link-delete" onclick="return window.confirm('Tem certeza? Este pedido será apagado permanentemente.');">Apagar</button>
		</form>
		<?php
	}

	/**
	 * Renderiza os campos personalizados de um pedido (coluna da listagem).
	 *
	 * @param array $order Linha do pedido.
	 * @return string
	 */
	public function render_custom_fields( $order ) {
		$raw    = isset( $order['custom_fields'] ) ? (string) $order['custom_fields'] : '';
		$fields = $raw ? json_decode( $raw, true ) : array();
		if ( ! is_array( $fields ) || empty( $fields ) ) {
			return '<span style="color:#999">—</span>';
		}

		$out = array();
		foreach ( $fields as $field ) {
			$label = isset( $field['label'] ) ? $field['label'] : '';
			$value = isset( $field['value'] ) ? $field['value'] : '';
			if ( '' === $label ) {
				continue;
			}
			$out[] = '<strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value );
		}

		return $out ? implode( '<br />', $out ) : '<span style="color:#999">—</span>';
	}

	/**
	 * Renderiza o endereço de entrega de um pedido (coluna da listagem).
	 *
	 * @param array $order Linha do pedido.
	 * @return string
	 */
	public function render_shipping( $order ) {
		$addr = isset( $order['shipping_address'] ) ? $order['shipping_address'] : '';
		$num  = isset( $order['shipping_number'] ) ? $order['shipping_number'] : '';
		$city = isset( $order['shipping_city'] ) ? $order['shipping_city'] : '';
		$uf   = isset( $order['shipping_state'] ) ? $order['shipping_state'] : '';

		if ( ! $addr && ! $num && ! $city ) {
			return '<span style="color:#999">Digital</span>';
		}

		$lines   = array();
		$lines[] = trim( $addr . ( $num ? ', ' . $num : '' ) );
		if ( ! empty( $order['shipping_complement'] ) ) {
			$lines[] = $order['shipping_complement'];
		}
		if ( ! empty( $order['shipping_neighborhood'] ) ) {
			$lines[] = $order['shipping_neighborhood'];
		}
		$lines[] = trim( $city . ( $uf ? ' - ' . $uf : '' ) );
		if ( ! empty( $order['shipping_zip'] ) ) {
			$lines[] = 'CEP: ' . $order['shipping_zip'];
		}
		if ( ! empty( $order['shipping_phone'] ) ) {
			$lines[] = 'Tel: ' . $order['shipping_phone'];
		}

		return implode( '<br />', array_map( 'esc_html', $lines ) );
	}

	/**
	 * Registra o submenu "Pedidos".
	 *
	 * @return void
	 */
	public function register_menu() {
		$new_orders = self::unread_orders_count();
		$menu_title = 'Pedidos';
		if ( $new_orders > 0 ) {
			$menu_title .= sprintf( ' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span></span>', $new_orders );
		}
		add_submenu_page(
			'felipix-dashboard',
			'Pedidos',
			$menu_title,
			'manage_options',
			'felipix-orders',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Renderiza a página de pedidos.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::mark_orders_seen();
		$orders = self::get_orders( 200 );
		$labels = self::status_labels();
		?>
		<div class="wrap">
			<h1>Pedidos PIX</h1>
			<p>Webhook do Mercado Pago: <code><?php echo esc_html( self::webhook_url() ); ?></code></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th>Pedido</th>
						<th>Produto</th>
						<th>Cliente</th>
						<th>Endereço</th>
						<th>Campos</th>
						<th>Valor</th>
						<th>Status</th>
						<th>Entrega</th>
						<th>Pagamento MP</th>
						<th>Data</th>
						<th>Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $orders ) ) : ?>
						<tr><td colspan="11">Nenhum pedido ainda.</td></tr>
					<?php else : ?>
						<?php foreach ( $orders as $order ) : ?>
							<tr>
								<td><code><?php echo esc_html( $order['order_key'] ); ?></code></td>
								<td><?php echo esc_html( $order['description'] ); ?></td>
								<td>
									<?php echo esc_html( $order['payer_name'] ); ?><br />
									<small><?php echo esc_html( $order['payer_email'] ); ?></small>
								</td>
								<td><?php echo $this->render_shipping( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td><?php echo $this->render_custom_fields( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td>R$ <?php echo esc_html( number_format( (float) $order['amount'], 2, ',', '.' ) ); ?></td>
								<td><?php self::render_status_form( $order ); ?></td>
								<td><?php self::render_fulfillment_form( $order ); ?></td>
								<td><?php echo esc_html( $order['mp_payment_id'] ); ?></td>
								<td><?php echo esc_html( $order['created_at'] ); ?></td>
								<td><?php self::render_delete_form( (int) $order['id'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
