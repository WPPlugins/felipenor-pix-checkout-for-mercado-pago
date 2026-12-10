<?php
/**
 * Campos personalizados do checkout.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Armazena e normaliza os campos extras exibidos no formulário de checkout.
 */
class FELIPIX_Fields {

	/**
	 * Nome da opção que guarda os campos.
	 *
	 * @var string
	 */
	const OPTION = 'felipix_checkout_fields';

	/**
	 * Tipos de campo disponíveis.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'text'     => 'Texto (uma linha)',
			'textarea' => 'Texto (várias linhas)',
			'select'   => 'Lista de opções',
			'checkbox' => 'Caixa de seleção',
		);
	}

	/**
	 * Retorna os campos configurados.
	 *
	 * @return array
	 */
	public static function get_fields() {
		$fields = get_option( self::OPTION, array() );
		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Salva os campos configurados.
	 *
	 * @param array $fields Campos já sanitizados.
	 * @return void
	 */
	public static function save_fields( $fields ) {
		update_option( self::OPTION, array_values( $fields ) );
	}

	/**
	 * Retorna as opções de um campo do tipo "select" (separadas por vírgula/linha).
	 *
	 * @param array $field Configuração do campo.
	 * @return string[]
	 */
	public static function get_options( $field ) {
		$raw = isset( $field['options'] ) ? (string) $field['options'] : '';
		if ( '' === $raw ) {
			return array();
		}
		$parts = preg_split( '/[\r\n,]+/', $raw );
		return array_values( array_filter( array_map( 'trim', (array) $parts ), 'strlen' ) );
	}
}
