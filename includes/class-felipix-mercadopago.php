<?php
/**
 * Cliente HTTP para a API v1 do Mercado Pago (foco em PIX).
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encapsula as chamadas à API do Mercado Pago.
 */
class FELIPIX_MercadoPago {

	/**
	 * URL base da API.
	 *
	 * @var string
	 */
	const API_BASE = 'https://api.mercadopago.com';

	/**
	 * Retorna o Access Token ativo (teste ou produção).
	 *
	 * @return string
	 */
	public static function access_token() {
		if ( self::is_test_mode() ) {
			return trim( (string) FELIPIX_Settings::get( 'test_access_token' ) );
		}
		return trim( (string) FELIPIX_Settings::get( 'access_token' ) );
	}

	/**
	 * Define se o modo de teste está ativo.
	 *
	 * @return bool
	 */
	public static function is_test_mode() {
		return (bool) FELIPIX_Settings::get( 'test_mode' );
	}

	/**
	 * Retorna os meios habilitados pelo administrador.
	 *
	 * @return array
	 */
	public static function enabled_payment_methods() {
		$allowed = array( 'pix', 'credit_card', 'boleto' );
		$methods = FELIPIX_Settings::get( 'payment_methods', array( 'pix' ) );
		$methods = is_array( $methods ) ? array_map( 'sanitize_key', $methods ) : array( 'pix' );
		return array_values( array_intersect( $allowed, $methods ) );
	}

	/**
	 * Cria uma preferência do Checkout Pro para cartão ou boleto. O Mercado Pago
	 * aplica as parcelas, juros e meios realmente disponíveis para a conta.
	 *
	 * @param array $args Dados do pedido local.
	 * @return array|WP_Error
	 */
	public static function create_checkout_preference( $args ) {
		$method = isset( $args['payment_method'] ) ? sanitize_key( $args['payment_method'] ) : '';
		if ( ! in_array( $method, array( 'credit_card', 'boleto' ), true ) || ! in_array( $method, self::enabled_payment_methods(), true ) ) {
			return new WP_Error( 'felipix_payment_method_disabled', 'Esta forma de pagamento não está habilitada pela loja.' );
		}

		$items = array();
		foreach ( isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array() as $item ) {
			$items[] = array(
				'id'          => isset( $item['id'] ) ? (string) $item['id'] : '',
				'title'       => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : 'Produto',
				'quantity'    => max( 1, absint( isset( $item['qty'] ) ? $item['qty'] : 1 ) ),
				'unit_price'  => (float) ( isset( $item['price'] ) ? $item['price'] : 0 ),
				'currency_id' => 'BRL',
			);
		}
		if ( empty( $items ) ) {
			return new WP_Error( 'felipix_empty_items', 'Não foi possível criar o pagamento sem produtos.' );
		}

		$excluded_types = array();
		$excluded_methods = array( array( 'id' => 'pix' ) );
		if ( 'credit_card' === $method ) {
			$excluded_types[] = array( 'id' => 'ticket' );
		} else {
			$excluded_types[] = array( 'id' => 'credit_card' );
			$excluded_types[] = array( 'id' => 'debit_card' );
		}
		$body = array(
			'items'              => $items,
			'external_reference' => sanitize_text_field( $args['external_ref'] ),
			'statement_descriptor' => sanitize_text_field( substr( (string) FELIPIX_Settings::get( 'store_name' ), 0, 22 ) ),
			'payment_methods'    => array(
				'installments'           => max( 1, min( 24, absint( FELIPIX_Settings::get( 'max_installments', 12 ) ) ) ),
				'excluded_payment_types' => $excluded_types,
				'excluded_payment_methods' => $excluded_methods,
			),
			'payer'              => array( 'email' => sanitize_email( $args['payer']['email'] ) ),
		);
		if ( ! empty( $args['notification_url'] ) ) {
			$body['notification_url'] = esc_url_raw( $args['notification_url'] );
		}
		if ( ! empty( $args['back_urls'] ) && is_array( $args['back_urls'] ) ) {
			$body['back_urls'] = $args['back_urls'];
		}
		return self::request( 'POST', '/checkout/preferences', $body, array( 'X-Idempotency-Key' => sanitize_text_field( $args['external_ref'] ) . '-' . $method ) );
	}

	/**
	 * Executa uma requisição à API.
	 *
	 * @param string     $method  Método HTTP.
	 * @param string     $path    Caminho (ex.: /v1/payments).
	 * @param array|null $body    Corpo da requisição (será convertido para JSON).
	 * @param array      $headers Cabeçalhos extras.
	 * @return array|WP_Error Resposta decodificada ou erro.
	 */
	public static function request( $method, $path, $body = null, $headers = array() ) {
		$token = self::access_token();
		if ( '' === $token ) {
			return new WP_Error( 'felipix_no_token', 'Access Token do Mercado Pago não configurado.' );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array_merge(
				array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				$headers
			),
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::API_BASE . $path, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = 'Erro do Mercado Pago.';
			if ( isset( $data['message'] ) ) {
				$message = $data['message'];
			} elseif ( isset( $data['cause'][0]['description'] ) ) {
				$message = $data['cause'][0]['description'];
			}
			return new WP_Error( 'felipix_api_error', $message, array( 'status' => $code, 'body' => $data ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Cria um pagamento PIX.
	 *
	 * @param array $args {
	 *     @type float  $amount           Valor.
	 *     @type string $description      Descrição.
	 *     @type string $external_ref     Referência externa (order_key).
	 *     @type string $notification_url URL de webhook.
	 *     @type array  $payer            Dados do pagador (email, first_name, last_name, identification).
	 * }
	 * @return array|WP_Error
	 */
	public static function create_pix( $args ) {
		$amount = number_format( (float) $args['amount'], 2, '.', '' );

		$payer = array(
			'email' => $args['payer']['email'],
		);
		if ( ! empty( $args['payer']['first_name'] ) ) {
			$payer['first_name'] = $args['payer']['first_name'];
		}
		if ( ! empty( $args['payer']['last_name'] ) ) {
			$payer['last_name'] = $args['payer']['last_name'];
		}
		if ( ! empty( $args['payer']['doc'] ) ) {
			$payer['identification'] = array(
				'type'   => 'CPF',
				'number' => $args['payer']['doc'],
			);
		}

		$body = array(
			'transaction_amount' => (float) $amount,
			'description'        => $args['description'],
			'payment_method_id'  => 'pix',
			'payer'              => $payer,
			'external_reference' => $args['external_ref'],
		);

		if ( ! empty( $args['notification_url'] ) ) {
			$body['notification_url'] = $args['notification_url'];
		}

		// Idempotência evita pagamentos duplicados em caso de reenvio.
		$headers = array(
			'X-Idempotency-Key' => $args['external_ref'],
		);

		return self::request( 'POST', '/v1/payments', $body, $headers );
	}

	/**
	 * Consulta um pagamento pelo ID.
	 *
	 * @param string|int $payment_id ID do pagamento.
	 * @return array|WP_Error
	 */
	public static function get_payment( $payment_id ) {
		return self::request( 'GET', '/v1/payments/' . rawurlencode( (string) $payment_id ) );
	}

	/**
	 * Extrai o QR Code (imagem base64 e código copia-e-cola) de uma resposta de PIX.
	 *
	 * @param array $payment Resposta da API.
	 * @return array {
	 *     @type string $qr_code        Código copia-e-cola.
	 *     @type string $qr_code_base64 Imagem base64.
	 *     @type string $ticket_url     URL do comprovante.
	 * }
	 */
	public static function extract_pix_data( $payment ) {
		$data = isset( $payment['point_of_interaction']['transaction_data'] )
			? $payment['point_of_interaction']['transaction_data']
			: array();

		return array(
			'qr_code'        => isset( $data['qr_code'] ) ? (string) $data['qr_code'] : '',
			'qr_code_base64' => isset( $data['qr_code_base64'] ) ? (string) $data['qr_code_base64'] : '',
			'ticket_url'     => isset( $data['ticket_url'] ) ? (string) $data['ticket_url'] : '',
		);
	}
}
