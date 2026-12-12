<?php
/**
 * Dark Mode opt-in, with a separate administration screen.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FELIPIX_Dark_Mode {

	const PAGE = 'felipix-dark-mode';
	const OPTION = 'felipix_dark_mode_settings';

	/**
	 * Returns Dark Mode settings from their dedicated option.
	 *
	 * Keeping these values out of the general payment-settings form prevents a
	 * save in either screen from accidentally replacing the other screen's data.
	 * Old 1.15.25 values are read once as a compatibility fallback.
	 *
	 * @return array
	 */
	private function settings() {
		$defaults = array();
		foreach ( FELIPIX_Settings::defaults() as $key => $value ) {
			if ( 0 === strpos( $key, 'dark_mode_' ) ) {
				$defaults[ $key ] = $value;
			}
		}

		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			$legacy = FELIPIX_Settings::all();
			$saved  = array_intersect_key( $legacy, $defaults );
		}
		// Version 1.15.25 used 999 as the default although the form accepts
		// a maximum of 80. Correct the old value before rendering the form.
		if ( isset( $saved['dark_mode_radius'] ) && absint( $saved['dark_mode_radius'] ) > 80 ) {
			$saved['dark_mode_radius'] = 80;
			update_option( self::OPTION, $saved );
		}

		return wp_parse_args( $saved, $defaults );
	}

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 12 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_felipix_save_dark_mode', array( $this, 'save_settings' ) );
		add_action( 'admin_post_felipix_reset_dark_mode', array( $this, 'reset_settings' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	public function register_menu() {
		add_submenu_page( 'felipix-dashboard', 'Dark Mode', 'Dark Mode', 'manage_options', self::PAGE, array( $this, 'render_page' ) );
	}

	public function enqueue_admin_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE !== $page ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'felipix-dark-mode-admin', FELIPIX_URL . 'assets/css/dark-mode-admin.css', array(), FELIPIX_VERSION );
		wp_enqueue_script( 'felipix-dark-mode-admin', FELIPIX_URL . 'assets/js/dark-mode-admin.js', array( 'jquery' ), FELIPIX_VERSION, true );
	}

	public function enqueue_frontend_assets() {
		$settings = $this->settings();
		if ( empty( $settings['dark_mode_enabled'] ) || is_admin() ) {
			return;
		}
		wp_enqueue_style( 'felipix-dark-mode', FELIPIX_URL . 'assets/css/dark-mode.css', array(), FELIPIX_VERSION );
		wp_add_inline_style( 'felipix-dark-mode', $this->dynamic_css( $settings ) );
		wp_enqueue_script( 'felipix-dark-mode', FELIPIX_URL . 'assets/js/dark-mode.js', array(), FELIPIX_VERSION, false );
		wp_localize_script( 'felipix-dark-mode', 'FELIPIX_DARK_MODE', array(
			'defaultMode' => 'dark' === $settings['dark_mode_default'] ? 'dark' : 'light',
			'allowToggle' => ! empty( $settings['dark_mode_allow_toggle'] ),
			'persist'     => ! empty( $settings['dark_mode_persist'] ),
			'style'       => $settings['dark_mode_style'],
			'animate'     => ! empty( $settings['dark_mode_animation'] ),
			'transition'  => $settings['dark_mode_transition'],
			'speed'       => absint( $settings['dark_mode_speed'] ),
			'tooltip'     => ! empty( $settings['dark_mode_tooltip'] ),
			'darkText'    => $settings['dark_mode_tooltip_dark'],
			'lightText'   => $settings['dark_mode_tooltip_light'],
			'lightImage'  => $this->image_url( $settings['dark_mode_light_image'] ),
			'darkImage'   => $this->image_url( $settings['dark_mode_dark_image'] ),
		) );
	}

	private function image_url( $id ) {
		$id = absint( $id );
		return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
	}

	private function dynamic_css( $s ) {
		$side = 'left' === $s['dark_mode_side'] ? 'left' : 'right';
		$mobile_side = 'left' === $s['dark_mode_mobile_side'] ? 'left' : 'right';
		$desktop_bottom = ! empty( $s['dark_mode_above_cart'] ) ? 'calc(18px + 48px + ' . absint( $s['dark_mode_cart_gap'] ) . 'px)' : absint( $s['dark_mode_bottom'] ) . 'px';
		$mobile_bottom = ! empty( $s['dark_mode_above_cart'] ) ? 'calc(14px + 44px + ' . absint( $s['dark_mode_cart_gap'] ) . 'px)' : absint( $s['dark_mode_mobile_bottom'] ) . 'px';
		$radius = 'square' === $s['dark_mode_shape'] ? absint( $s['dark_mode_radius'] ) . 'px' : '999px';
		return sprintf(
			'.felipix-dark-mode-toggle{--fdm-width:%1$dpx;--fdm-height:%2$dpx;--fdm-icon:%3$dpx;--fdm-radius:%4$s;--fdm-padding:%5$dpx;--fdm-light-bg:%6$s;--fdm-dark-bg:%7$s;--fdm-light-icon:%8$s;--fdm-dark-icon:%9$s;--fdm-border:%10$s;--fdm-shadow:%11$s;--fdm-opacity:%12$.2f;--fdm-shadow-strength:%13$d;--fdm-speed:%14$dms;%15$s:%16$s;bottom:%17$s}@media(max-width:782px){.felipix-dark-mode-toggle{--fdm-width:%18$dpx;--fdm-height:%19$dpx;--fdm-icon:%20$dpx;%21$s:auto;%22$s:%23$dpx;bottom:%24$s}}',
			absint( $s['dark_mode_width'] ), absint( $s['dark_mode_height'] ), absint( $s['dark_mode_icon_size'] ), $radius, absint( $s['dark_mode_padding'] ), esc_attr( $s['dark_mode_light_bg'] ), esc_attr( $s['dark_mode_dark_bg'] ), esc_attr( $s['dark_mode_light_icon'] ), esc_attr( $s['dark_mode_dark_icon'] ), esc_attr( $s['dark_mode_border'] ), esc_attr( $s['dark_mode_shadow'] ), absint( $s['dark_mode_opacity'] ) / 100, absint( $s['dark_mode_shadow_strength'] ), absint( $s['dark_mode_speed'] ), $side, absint( $s['dark_mode_offset'] ) . 'px', $desktop_bottom, absint( $s['dark_mode_mobile_width'] ), absint( $s['dark_mode_mobile_height'] ), absint( $s['dark_mode_mobile_icon_size'] ), $side, $mobile_side, absint( $s['dark_mode_mobile_offset'] ), $mobile_bottom
		);
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Acesso não autorizado.', 'felipenor-pix-checkout-for-mercado-pago' ) ); }
		check_admin_referer( 'felipix_save_dark_mode' );
		$input = array();
		if ( isset( $_POST['felipix_dark_mode'] ) && is_array( $_POST['felipix_dark_mode'] ) ) {
			// The nonce above protects this form; every setting is normalized again
			// according to its expected type below.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately with map_deep().
			$input = map_deep( wp_unslash( $_POST['felipix_dark_mode'] ), 'sanitize_text_field' );
		}
		$settings = $this->settings();
		$settings['dark_mode_enabled'] = ! empty( $input['enabled'] ) ? 1 : 0;
		$settings['dark_mode_default'] = in_array( isset( $input['default'] ) ? $input['default'] : '', array( 'light', 'dark' ), true ) ? $input['default'] : 'light';
		$settings['dark_mode_allow_toggle'] = ! empty( $input['allow_toggle'] ) ? 1 : 0;
		$settings['dark_mode_persist'] = ! empty( $input['persist'] ) ? 1 : 0;
		$settings['dark_mode_above_cart'] = ! empty( $input['above_cart'] ) ? 1 : 0;
		foreach ( array( 'side', 'mobile_side' ) as $key ) { $settings[ 'dark_mode_' . $key ] = ( isset( $input[ $key ] ) && 'left' === $input[ $key ] ) ? 'left' : 'right'; }
		foreach ( array( 'shape' => array( 'circle', 'square' ), 'style' => array( 'sun-moon', 'moon', 'sun', 'toggle', 'modern', 'minimal', 'custom-image' ), 'transition' => array( 'smooth', 'rotate', 'pulse', 'none' ) ) as $key => $allowed ) { $value = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : ''; $settings[ 'dark_mode_' . $key ] = in_array( $value, $allowed, true ) ? $value : $allowed[0]; }
		foreach ( array( 'bottom' => array( 0, 500 ), 'offset' => array( 0, 160 ), 'cart_gap' => array( 0, 100 ), 'width' => array( 28, 180 ), 'height' => array( 28, 180 ), 'icon_size' => array( 12, 100 ), 'radius' => array( 0, 80 ), 'padding' => array( 0, 50 ), 'mobile_bottom' => array( 0, 500 ), 'mobile_offset' => array( 0, 160 ), 'mobile_width' => array( 28, 160 ), 'mobile_height' => array( 28, 160 ), 'mobile_icon_size' => array( 12, 80 ), 'opacity' => array( 10, 100 ), 'shadow_strength' => array( 0, 80 ), 'speed' => array( 0, 2000 ) ) as $key => $range ) { $value = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $settings[ 'dark_mode_' . $key ]; $settings[ 'dark_mode_' . $key ] = max( $range[0], min( $range[1], $value ) ); }
		foreach ( array( 'light_bg', 'dark_bg', 'light_icon', 'dark_icon', 'border', 'shadow' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked at the beginning of this handler.
			$color = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
			$settings[ 'dark_mode_' . $key ] = $color ? $color : FELIPIX_Settings::defaults()[ 'dark_mode_' . $key ];
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked at the beginning of this handler.
		$settings['dark_mode_light_image'] = isset( $input['light_image'] ) ? absint( $input['light_image'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked at the beginning of this handler.
		$settings['dark_mode_dark_image'] = isset( $input['dark_image'] ) ? absint( $input['dark_image'] ) : 0;
		$settings['dark_mode_animation'] = ! empty( $input['animation'] ) ? 1 : 0;
		$settings['dark_mode_tooltip'] = ! empty( $input['tooltip'] ) ? 1 : 0;
		$settings['dark_mode_tooltip_dark'] = isset( $input['tooltip_dark'] ) ? sanitize_text_field( $input['tooltip_dark'] ) : 'Ativar modo escuro';
		$settings['dark_mode_tooltip_light'] = isset( $input['tooltip_light'] ) ? sanitize_text_field( $input['tooltip_light'] ) : 'Ativar modo claro';
		update_option( self::OPTION, $settings );
		wp_safe_redirect( add_query_arg( array( 'felipix_dark_mode_saved' => '1', 'felipix_dark_mode_enabled' => $settings['dark_mode_enabled'] ? '1' : '0' ), admin_url( 'admin.php?page=' . self::PAGE ) ) ); exit;
	}

	public function reset_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Acesso não autorizado.', 'felipenor-pix-checkout-for-mercado-pago' ) ); }
		check_admin_referer( 'felipix_reset_dark_mode' );
		$settings = array();
		foreach ( FELIPIX_Settings::defaults() as $key => $value ) { if ( 0 === strpos( $key, 'dark_mode_' ) ) { $settings[ $key ] = $value; } }
		update_option( self::OPTION, $settings );
		wp_safe_redirect( add_query_arg( 'felipix_dark_mode_reset', '1', admin_url( 'admin.php?page=' . self::PAGE ) ) ); exit;
	}

	private function number( $s, $key, $label, $min, $max, $help = '' ) {
		printf( '<label class="felipix-dark-field"><span>%1$s</span><input type="number" min="%2$d" max="%3$d" name="felipix_dark_mode[%4$s]" value="%5$d" />%6$s</label>', esc_html( $label ), absint( $min ), absint( $max ), esc_attr( $key ), absint( $s[ 'dark_mode_' . $key ] ), $help ? '<small>' . esc_html( $help ) . '</small>' : '' );
	}

	private function color( $s, $key, $label ) {
		printf( '<label class="felipix-dark-field"><span>%1$s</span><input class="felipix-dark-color" type="color" name="felipix_dark_mode[%2$s]" value="%3$s" /></label>', esc_html( $label ), esc_attr( $key ), esc_attr( $s[ 'dark_mode_' . $key ] ) );
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s = $this->settings();
		?>
		<div class="wrap felipix-dark-admin"><h1>Dark Mode</h1><p class="description">Personalize o botão e o modo escuro da sua loja. Ele começa <strong>desativado</strong> e só aparece no site após a ativação manual.</p>
		<?php if ( isset( $_GET['felipix_dark_mode_saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Configurações do Dark Mode salvas. <?php echo ! empty( $_GET['felipix_dark_mode_enabled'] ) ? '<strong>O Dark Mode está ativado.</strong>' : 'O Dark Mode permanece desativado.'; ?></p></div><?php endif; ?>
		<?php if ( isset( $_GET['felipix_dark_mode_reset'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Configurações padrão restauradas. O Dark Mode permanece desativado.</p></div><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="felipix_save_dark_mode" /><?php wp_nonce_field( 'felipix_save_dark_mode' ); ?>
		<section class="felipix-dark-section"><h2>1. Ativação do Dark Mode</h2><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[enabled]" value="1" <?php checked( ! empty( $s['dark_mode_enabled'] ) ); ?> /><span>Ativar Dark Mode no site</span></label><p>Quando desativado, o plugin não adiciona botão, estilos ou scripts de Dark Mode ao site.</p></section>
		<section class="felipix-dark-section"><h2>2. Configurações gerais</h2><div class="felipix-dark-grid"><label class="felipix-dark-field"><span>Modo inicial</span><select name="felipix_dark_mode[default]"><option value="light" <?php selected( $s['dark_mode_default'], 'light' ); ?>>Claro</option><option value="dark" <?php selected( $s['dark_mode_default'], 'dark' ); ?>>Escuro</option></select></label><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[allow_toggle]" value="1" <?php checked( ! empty( $s['dark_mode_allow_toggle'] ) ); ?> /> Permitir que o visitante alterne</label><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[persist]" value="1" <?php checked( ! empty( $s['dark_mode_persist'] ) ); ?> /> Salvar preferência no navegador</label></div></section>
		<section class="felipix-dark-section"><h2>3. Posicionamento do botão</h2><div class="felipix-dark-grid"><label class="felipix-dark-field"><span>Lado (desktop)</span><select name="felipix_dark_mode[side]"><option value="right" <?php selected( $s['dark_mode_side'], 'right' ); ?>>Direito</option><option value="left" <?php selected( $s['dark_mode_side'], 'left' ); ?>>Esquerdo</option></select></label><?php $this->number( $s, 'bottom', 'Distância inferior manual (px)', 0, 500 ); $this->number( $s, 'offset', 'Distância da borda (px)', 0, 160 ); $this->number( $s, 'cart_gap', 'Espaço acima do carrinho (px)', 0, 100 ); ?></div><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[above_cart]" value="1" <?php checked( ! empty( $s['dark_mode_above_cart'] ) ); ?> /> Manter alinhado acima do botão flutuante do carrinho</label></section>
		<section class="felipix-dark-section"><h2>4. Tamanho e dimensões</h2><div class="felipix-dark-grid"><?php $this->number( $s, 'width', 'Largura (px)', 28, 180 ); $this->number( $s, 'height', 'Altura (px)', 28, 180 ); $this->number( $s, 'icon_size', 'Ícone (px)', 12, 100 ); $this->number( $s, 'radius', 'Arredondamento (px)', 0, 80 ); $this->number( $s, 'padding', 'Espaçamento interno (px)', 0, 50 ); ?></div></section>
		<section class="felipix-dark-section"><h2>5. Cores e aparência</h2><div class="felipix-dark-grid felipix-dark-grid--colors"><?php $this->color( $s, 'light_bg', 'Fundo no modo claro' ); $this->color( $s, 'dark_bg', 'Fundo no modo escuro' ); $this->color( $s, 'light_icon', 'Ícone no modo claro' ); $this->color( $s, 'dark_icon', 'Ícone no modo escuro' ); $this->color( $s, 'border', 'Borda' ); $this->color( $s, 'shadow', 'Sombra' ); ?><label class="felipix-dark-field"><span>Formato</span><select name="felipix_dark_mode[shape]"><option value="circle" <?php selected( $s['dark_mode_shape'], 'circle' ); ?>>Circular</option><option value="square" <?php selected( $s['dark_mode_shape'], 'square' ); ?>>Quadrado arredondado</option></select></label><?php $this->number( $s, 'opacity', 'Transparência (%)', 10, 100 ); $this->number( $s, 'shadow_strength', 'Intensidade da sombra', 0, 80 ); ?></div></section>
		<section class="felipix-dark-section"><h2>6. Estilos e imagens</h2><div class="felipix-dark-grid"><label class="felipix-dark-field"><span>Modelo visual</span><select name="felipix_dark_mode[style]" data-felipix-dark-style><option value="sun-moon" <?php selected( $s['dark_mode_style'], 'sun-moon' ); ?>>Lua e sol</option><option value="moon" <?php selected( $s['dark_mode_style'], 'moon' ); ?>>Lua crescente</option><option value="sun" <?php selected( $s['dark_mode_style'], 'sun' ); ?>>Sol minimalista</option><option value="toggle" <?php selected( $s['dark_mode_style'], 'toggle' ); ?>>Alternância visual</option><option value="modern" <?php selected( $s['dark_mode_style'], 'modern' ); ?>>Moderno animado</option><option value="minimal" <?php selected( $s['dark_mode_style'], 'minimal' ); ?>>Minimalista</option><option value="custom-image" <?php selected( $s['dark_mode_style'], 'custom-image' ); ?>>Imagem personalizada</option></select></label><div class="felipix-dark-media"><span>Imagem para modo claro</span><input type="hidden" name="felipix_dark_mode[light_image]" value="<?php echo esc_attr( $s['dark_mode_light_image'] ); ?>" data-felipix-dark-image-input="light" /><button type="button" class="button" data-felipix-dark-media="light">Selecionar imagem</button><span data-felipix-dark-image-name="light"><?php echo $s['dark_mode_light_image'] ? 'Imagem selecionada' : 'Nenhuma imagem'; ?></span></div><div class="felipix-dark-media"><span>Imagem para modo escuro</span><input type="hidden" name="felipix_dark_mode[dark_image]" value="<?php echo esc_attr( $s['dark_mode_dark_image'] ); ?>" data-felipix-dark-image-input="dark" /><button type="button" class="button" data-felipix-dark-media="dark">Selecionar imagem</button><span data-felipix-dark-image-name="dark"><?php echo $s['dark_mode_dark_image'] ? 'Imagem selecionada' : 'Nenhuma imagem'; ?></span></div></div></section>
		<section class="felipix-dark-section"><h2>7. Animações e efeitos</h2><div class="felipix-dark-grid"><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[animation]" value="1" <?php checked( ! empty( $s['dark_mode_animation'] ) ); ?> /> Ativar animações</label><label class="felipix-dark-field"><span>Efeito</span><select name="felipix_dark_mode[transition]"><option value="smooth" <?php selected( $s['dark_mode_transition'], 'smooth' ); ?>>Suave</option><option value="rotate" <?php selected( $s['dark_mode_transition'], 'rotate' ); ?>>Rotação</option><option value="pulse" <?php selected( $s['dark_mode_transition'], 'pulse' ); ?>>Pulso</option><option value="none" <?php selected( $s['dark_mode_transition'], 'none' ); ?>>Sem efeito</option></select></label><?php $this->number( $s, 'speed', 'Velocidade (ms)', 0, 2000 ); ?><label class="felipix-dark-switch"><input type="checkbox" name="felipix_dark_mode[tooltip]" value="1" <?php checked( ! empty( $s['dark_mode_tooltip'] ) ); ?> /> Exibir tooltip</label><label class="felipix-dark-field"><span>Texto para ativar escuro</span><input type="text" name="felipix_dark_mode[tooltip_dark]" value="<?php echo esc_attr( $s['dark_mode_tooltip_dark'] ); ?>" /></label><label class="felipix-dark-field"><span>Texto para ativar claro</span><input type="text" name="felipix_dark_mode[tooltip_light]" value="<?php echo esc_attr( $s['dark_mode_tooltip_light'] ); ?>" /></label></div></section>
		<section class="felipix-dark-section"><h2>8. Dispositivos móveis</h2><div class="felipix-dark-grid"><label class="felipix-dark-field"><span>Lado no celular</span><select name="felipix_dark_mode[mobile_side]"><option value="right" <?php selected( $s['dark_mode_mobile_side'], 'right' ); ?>>Direito</option><option value="left" <?php selected( $s['dark_mode_mobile_side'], 'left' ); ?>>Esquerdo</option></select></label><?php $this->number( $s, 'mobile_bottom', 'Distância inferior (px)', 0, 500 ); $this->number( $s, 'mobile_offset', 'Distância da borda (px)', 0, 160 ); $this->number( $s, 'mobile_width', 'Largura (px)', 28, 160 ); $this->number( $s, 'mobile_height', 'Altura (px)', 28, 160 ); $this->number( $s, 'mobile_icon_size', 'Ícone (px)', 12, 80 ); ?></div></section>
		<section class="felipix-dark-section"><h2>9. Pré-visualização</h2><p>A prévia reage às cores, tamanho, formato e estilo antes de salvar.</p><div class="felipix-dark-preview" data-felipix-dark-preview><div class="felipix-dark-preview__bar">Prévia do site <button type="button" class="button" data-felipix-preview-switch>Alternar prévia</button></div><div class="felipix-dark-preview__canvas"><div class="felipix-dark-preview__card"><strong>Loja Felipenor</strong><span>Botão flutuante</span></div><button type="button" class="felipix-dark-preview__button" aria-label="Prévia"><span>☾</span></button></div></div></section>
		<?php submit_button( 'Salvar configurações do Dark Mode' ); ?></form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="felipix-dark-reset"><input type="hidden" name="action" value="felipix_reset_dark_mode" /><?php wp_nonce_field( 'felipix_reset_dark_mode' ); ?><button class="button button-secondary" type="submit">Restaurar configurações padrão</button></form></div>
		<?php
	}
}
