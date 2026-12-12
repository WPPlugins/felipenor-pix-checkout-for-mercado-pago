<?php
/**
 * Tipo de conteúdo "Produto PIX" — alternativa leve a produtos de e-commerce.
 *
 * @package Felipenor_Pix_MercadoPago
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra o CPT de produtos e seu campo de preço.
 */
class FELIPIX_Product {

	/**
	 * Slug do custom post type.
	 *
	 * @var string
	 */
	const CPT = 'felipix_product';

	/**
	 * Chave do meta de preço.
	 *
	 * @var string
	 */
	const PRICE_META = '_felipix_price';

	/**
	 * Chave do preço anterior opcional, usado para promoções.
	 *
	 * @var string
	 */
	const OLD_PRICE_META = '_felipix_old_price';

	/**
	 * Chave do número máximo de parcelas preparado para cartão futuro.
	 *
	 * @var string
	 */
	const INSTALLMENTS_META = '_felipix_installments';

	/**
	 * Chave do modo de exibição das parcelas.
	 *
	 * @var string
	 */
	const INSTALLMENTS_MODE_META = '_felipix_installments_mode';

	/**
	 * Chave do meta da galeria (lista de IDs de anexos).
	 *
	 * @var string
	 */
	const GALLERY_META = '_felipix_gallery';

	/**
	 * Chave do meta do resumo curto exibido na loja.
	 *
	 * @var string
	 */
	const DESC_META = '_felipix_short_desc';

	/**
	 * Chave do meta de quantidade em estoque.
	 *
	 * @var string
	 */
	const STOCK_META = '_felipix_stock';

	/**
	 * Chave do meta do tipo do produto (physical ou digital).
	 *
	 * @var string
	 */
	const TYPE_META = '_felipix_type';

	/**
	 * Construtor: registra hooks.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_cpt' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::CPT, array( $this, 'save_meta' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'add_price_column' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'render_price_column' ), 10, 2 );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'add_position_column' ), 20 );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'render_position_column' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'apply_product_order' ) );
		add_action( 'wp_ajax_felipix_save_product_order', array( $this, 'save_product_order' ) );
	}

	/**
	 * Registra o custom post type.
	 *
	 * @return void
	 */
	public function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'labels'       => array(
					'name'          => 'Produtos PIX',
					'singular_name' => 'Produto PIX',
					'add_new'       => 'Adicionar novo',
					'add_new_item'  => 'Adicionar produto',
					'edit_item'     => 'Editar produto',
					'menu_name'     => 'Produtos PIX',
				),
				'public'       => true,
				'show_in_menu' => 'felipix-dashboard',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
				'menu_icon'    => 'dashicons-cart',
				'has_archive'  => false,
				'rewrite'      => array( 'slug' => 'produto' ),
				'show_in_rest' => true,
			)
		);
	}

	/**
	 * Adiciona o metabox de preço.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		add_meta_box(
			'felipix_product_price',
			'Preço (R$)',
			array( $this, 'render_meta_box' ),
			self::CPT,
			'side',
			'high'
		);

		add_meta_box(
			'felipix_product_stock',
			'Quantidade em estoque',
			array( $this, 'render_stock_box' ),
			self::CPT,
			'side',
			'default'
		);

		add_meta_box(
			'felipix_product_gallery',
			'Galeria de imagens (slides)',
			array( $this, 'render_gallery_box' ),
			self::CPT,
			'normal',
			'high'
		);

		add_meta_box(
			'felipix_product_desc',
			'Resumo do produto (aparece na loja)',
			array( $this, 'render_desc_box' ),
			self::CPT,
			'normal',
			'default'
		);

		add_meta_box(
			'felipix_product_type',
			'Tipo do produto',
			array( $this, 'render_type_box' ),
			self::CPT,
			'side',
			'high'
		);
	}

	/**
	 * Renderiza o metabox de preço.
	 *
	 * @param WP_Post $post Post atual.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'felipix_save_price', 'felipix_price_nonce' );
		$price             = get_post_meta( $post->ID, self::PRICE_META, true );
		$old_price         = get_post_meta( $post->ID, self::OLD_PRICE_META, true );
		$installments      = self::get_installments( $post->ID );
		$installments_mode = self::get_installments_mode( $post->ID );
		?>
		<p>
			<label for="felipix_price"><strong>Valor atual do produto</strong></label><br />
			<input type="text" inputmode="decimal" id="felipix_price" name="felipix_price"
				value="<?php echo esc_attr( self::format_price_input( $price ) ); ?>" class="widefat" placeholder="Ex.: 99,90 ou 1.299,90" />
		</p>
		<p>
			<label for="felipix_old_price"><strong>Valor antigo (opcional)</strong></label><br />
			<input type="text" inputmode="decimal" id="felipix_old_price" name="felipix_old_price"
				value="<?php echo esc_attr( self::format_price_input( $old_price ) ); ?>" class="widefat" placeholder="Ex.: 99,90 ou 1.299,90" />
		</p>
		<p class="description">Aceita vírgula ou ponto decimal e separador de milhar: <code>99,90</code>, <code>99.90</code>, <code>1.299,90</code> ou <code>1,299.90</code>. O valor antigo só aparece como promoção se for maior que o atual.</p>
		<hr />
		<p>
			<label>
				<input type="checkbox" name="felipix_enable_installments" value="1" <?php checked( $installments > 1 ); ?> />
				<strong>Exibir parcelas para cartão futuro</strong>
			</label>
		</p>
		<p>
			<label for="felipix_installments"><strong>Máximo de parcelas</strong></label><br />
			<input type="number" step="1" min="2" max="12" id="felipix_installments" name="felipix_installments"
				value="<?php echo esc_attr( $installments > 1 ? $installments : 2 ); ?>" class="small-text" />
		</p>
		<p>
			<label style="display:block;margin-bottom:5px;"><input type="radio" name="felipix_installments_mode" value="fixed" <?php checked( $installments_mode, 'fixed' ); ?> /> Mostrar até o máximo definido</label>
			<label style="display:block;"><input type="radio" name="felipix_installments_mode" value="choice" <?php checked( $installments_mode, 'choice' ); ?> /> Deixar o comprador escolher a quantidade</label>
		</p>
		<p class="description">Preparação visual para a futura integração de cartão. Nesta versão, o checkout aceita somente PIX à vista.</p>
		<?php
	}

	/**
	 * Renderiza o metabox de estoque.
	 *
	 * @param WP_Post $post Post atual.
	 * @return void
	 */
	public function render_stock_box( $post ) {
		$stock = get_post_meta( $post->ID, self::STOCK_META, true );
		?>
		<p>
			<label for="felipix_stock"><strong>Quantidade disponível</strong></label><br />
			<input type="number" step="1" min="0" id="felipix_stock" name="felipix_stock"
				value="<?php echo esc_attr( $stock ); ?>" class="widefat" placeholder="" />
		</p>
		<p class="description">Deixe em branco para <strong>estoque ilimitado</strong>. Com um número, o cliente só consegue comprar até essa quantidade.</p>
		<?php
	}

	/**
	 * Renderiza o metabox da galeria de imagens.
	 *
	 * @param WP_Post $post Post atual.
	 * @return void
	 */
	public function render_gallery_box( $post ) {
		$ids = self::get_gallery_ids( $post->ID );
		?>
		<div id="felipix_gallery" class="felipix-gallery">
			<ul class="felipix-gallery__list">
				<?php foreach ( $ids as $id ) : ?>
					<?php $thumb = wp_get_attachment_image( $id, 'thumbnail' ); ?>
					<?php if ( $thumb ) : ?>
						<li data-id="<?php echo esc_attr( $id ); ?>">
							<?php echo $thumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<button type="button" class="felipix-gallery__remove" aria-label="Remover">&times;</button>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
			<input type="hidden" name="felipix_gallery" id="felipix_gallery_input" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>" />
			<p>
				<button type="button" class="button button-secondary" id="felipix_gallery_add">Adicionar imagens</button>
				<span class="description">Essas imagens aparecem no slide do produto na loja.</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Renderiza o metabox do resumo do produto.
	 *
	 * @param WP_Post $post Post atual.
	 * @return void
	 */
	public function render_desc_box( $post ) {
		$desc = get_post_meta( $post->ID, self::DESC_META, true );
		?>
		<p>
			<textarea name="felipix_short_desc" id="felipix_short_desc" rows="4" class="large-text"
				placeholder="Breve descrição que aparece no card do produto antes do checkout."><?php echo esc_textarea( $desc ); ?></textarea>
		</p>
		<p class="description">Se deixar em branco, usamos o trecho do conteúdo do produto.</p>
		<?php
	}

	/**
	 * Renderiza o metabox de tipo do produto (físico ou digital).
	 *
	 * @param WP_Post $post Post atual.
	 * @return void
	 */
	public function render_type_box( $post ) {
		$type = get_post_meta( $post->ID, self::TYPE_META, true );
		if ( ! $type ) {
			$type = 'physical';
		}
		?>
		<p>
			<label style="display:block;margin-bottom:6px;">
				<input type="radio" name="felipix_type" value="physical" <?php checked( $type, 'physical' ); ?> />
				<strong>Produto físico</strong> (pede endereço de entrega no checkout)
			</label>
			<label style="display:block;">
				<input type="radio" name="felipix_type" value="digital" <?php checked( $type, 'digital' ); ?> />
				<strong>Produto digital</strong> (não pede endereço; entrega pelo site)
			</label>
		</p>
		<?php
	}

	/**
	 * Salva os dados do produto ao salvar o post.
	 *
	 * @param int $post_id ID do post.
	 * @return void
	 */
	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['felipix_price_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['felipix_price_nonce'] ) ), 'felipix_save_price' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Preço.
		$price = isset( $_POST['felipix_price'] ) ? self::parse_price( sanitize_text_field( wp_unslash( $_POST['felipix_price'] ) ) ) : 0;
		update_post_meta( $post_id, self::PRICE_META, number_format( $price, 2, '.', '' ) );

		// Preço anterior: só é salvo para promoções reais (maior que o preço atual).
		$old_price = isset( $_POST['felipix_old_price'] ) ? self::parse_price( sanitize_text_field( wp_unslash( $_POST['felipix_old_price'] ) ) ) : 0;
		if ( $old_price > $price ) {
			update_post_meta( $post_id, self::OLD_PRICE_META, number_format( $old_price, 2, '.', '' ) );
		} else {
			delete_post_meta( $post_id, self::OLD_PRICE_META );
		}

		// Configuração preparada para parcelamento por cartão em versão futura.
		if ( isset( $_POST['felipix_enable_installments'] ) ) {
			$installments = isset( $_POST['felipix_installments'] ) ? absint( wp_unslash( $_POST['felipix_installments'] ) ) : 2;
			$installments = min( 12, max( 2, $installments ) );
			$mode         = isset( $_POST['felipix_installments_mode'] ) ? sanitize_key( wp_unslash( $_POST['felipix_installments_mode'] ) ) : 'fixed';
			if ( ! in_array( $mode, array( 'fixed', 'choice' ), true ) ) {
				$mode = 'fixed';
			}
			update_post_meta( $post_id, self::INSTALLMENTS_META, $installments );
			update_post_meta( $post_id, self::INSTALLMENTS_MODE_META, $mode );
		} else {
			delete_post_meta( $post_id, self::INSTALLMENTS_META );
			delete_post_meta( $post_id, self::INSTALLMENTS_MODE_META );
		}

		// Estoque (vazio = ilimitado).
		if ( isset( $_POST['felipix_stock'] ) && '' !== $_POST['felipix_stock'] ) {
			update_post_meta( $post_id, self::STOCK_META, max( 0, absint( wp_unslash( $_POST['felipix_stock'] ) ) ) );
		} else {
			delete_post_meta( $post_id, self::STOCK_META );
		}

		// Resumo curto.
		$desc = isset( $_POST['felipix_short_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['felipix_short_desc'] ) ) : '';
		if ( '' !== $desc ) {
			update_post_meta( $post_id, self::DESC_META, $desc );
		} else {
			delete_post_meta( $post_id, self::DESC_META );
		}

		// Galeria de imagens.
		$gallery_raw = isset( $_POST['felipix_gallery'] ) ? sanitize_text_field( wp_unslash( $_POST['felipix_gallery'] ) ) : '';
		$gallery_ids = array_filter( array_map( 'absint', explode( ',', $gallery_raw ) ) );
		update_post_meta( $post_id, self::GALLERY_META, implode( ',', $gallery_ids ) );

		// Tipo do produto (físico ou digital).
		$type = isset( $_POST['felipix_type'] ) ? sanitize_key( wp_unslash( $_POST['felipix_type'] ) ) : 'physical';
		if ( ! in_array( $type, array( 'physical', 'digital' ), true ) ) {
			$type = 'physical';
		}
		update_post_meta( $post_id, self::TYPE_META, $type );
	}

	/** Converts Brazilian or international currency notation to a safe float. */
	private static function parse_price( $value ) {
		$value = preg_replace( '/[^0-9,.]/', '', (string) $value );
		if ( '' === $value ) { return 0.0; }
		$comma = strrpos( $value, ',' );
		$dot   = strrpos( $value, '.' );
		if ( false !== $comma && false !== $dot ) {
			if ( $comma > $dot ) { $value = str_replace( '.', '', $value ); $value = str_replace( ',', '.', $value ); } else { $value = str_replace( ',', '', $value ); }
		} elseif ( false !== $comma ) {
			$value = str_replace( '.', '', $value );
			$value = str_replace( ',', '.', $value );
		} elseif ( substr_count( $value, '.' ) > 1 ) {
			$parts = explode( '.', $value ); $decimal = array_pop( $parts ); $value = implode( '', $parts ) . '.' . $decimal;
		}
		return max( 0, (float) $value );
	}

	/** Formats a stored price for the Brazilian editing interface. */
	private static function format_price_input( $value ) {
		return '' === (string) $value ? '' : number_format( (float) $value, 2, ',', '.' );
	}

	/**
	 * Retorna os IDs das imagens da galeria.
	 *
	 * @param int $product_id ID do produto.
	 * @return int[]
	 */
	public static function get_gallery_ids( $product_id ) {
		$raw = (string) get_post_meta( $product_id, self::GALLERY_META, true );
		if ( '' === $raw ) {
			return array();
		}
		return array_values( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) );
	}

	/**
	 * Retorna as URLs das imagens da galeria (com fallback para a imagem destacada).
	 *
	 * @param int    $product_id ID do produto.
	 * @param string $size       Tamanho da imagem.
	 * @return string[]
	 */
	public static function get_gallery_urls( $product_id, $size = 'medium' ) {
		$urls = array();
		foreach ( self::get_gallery_ids( $product_id ) as $id ) {
			$url = wp_get_attachment_image_url( $id, $size );
			if ( $url ) {
				$urls[] = $url;
			}
		}
		if ( empty( $urls ) ) {
			$thumb = get_the_post_thumbnail_url( $product_id, $size );
			if ( $thumb ) {
				$urls[] = $thumb;
			}
		}
		return $urls;
	}

	/**
	 * Retorna o resumo curto do produto.
	 *
	 * @param int $product_id ID do produto.
	 * @return string
	 */
	public static function get_short_desc( $product_id ) {
		$desc = (string) get_post_meta( $product_id, self::DESC_META, true );
		if ( '' !== $desc ) {
		return wp_trim_words( $desc, 28, '…' );
		}
		return wp_trim_words( get_the_excerpt( $product_id ), 20 );
	}

	/**
	 * Retorna o estoque disponível (null = ilimitado).
	 *
	 * @param int $product_id ID do produto.
	 * @return int|null
	 */
	public static function get_stock( $product_id ) {
		$stock = get_post_meta( $product_id, self::STOCK_META, true );
		if ( '' === $stock || null === $stock ) {
			return null;
		}
		return (int) $stock;
	}

	/**
	 * Retorna o tipo do produto (physical ou digital).
	 *
	 * @param int $product_id ID do produto.
	 * @return string
	 */
	public static function get_type( $product_id ) {
		$type = (string) get_post_meta( $product_id, self::TYPE_META, true );
		if ( '' === $type ) {
			return 'physical';
		}
		return in_array( $type, array( 'physical', 'digital' ), true ) ? $type : 'physical';
	}

	/**
	 * Indica se o produto é físico.
	 *
	 * @param int $product_id ID do produto.
	 * @return bool
	 */
	public static function is_physical( $product_id ) {
		return 'physical' === self::get_type( $product_id );
	}

	/**
	 * Carrega o seletor de mídia e o script da galeria na edição do produto.
	 *
	 * @param string $hook Hook da tela atual.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::CPT !== $screen->post_type ) {
			return;
		}

		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_style( 'felipix-admin', FELIPIX_URL . 'assets/css/admin.css', array(), FELIPIX_VERSION );
			wp_enqueue_script( 'felipix-admin', FELIPIX_URL . 'assets/js/admin.js', array( 'jquery' ), FELIPIX_VERSION, true );
		}
		if ( 'edit.php' === $hook ) {
			wp_enqueue_style( 'felipix-product-order', FELIPIX_URL . 'assets/css/product-order.css', array(), FELIPIX_VERSION );
			wp_enqueue_script( 'felipix-product-order', FELIPIX_URL . 'assets/js/product-order.js', array( 'jquery', 'jquery-ui-sortable' ), FELIPIX_VERSION, true );
			wp_localize_script( 'felipix-product-order', 'FELIPIX_PRODUCT_ORDER', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'felipix_save_product_order' ) ) );
		}
	}

	/**
	 * Retorna o preço de um produto.
	 *
	 * @param int $product_id ID do produto.
	 * @return float
	 */
	public static function get_price( $product_id ) {
		return (float) get_post_meta( $product_id, self::PRICE_META, true );
	}

	/**
	 * Retorna o preço anterior somente quando houver uma promoção válida.
	 *
	 * @param int $product_id ID do produto.
	 * @return float
	 */
	public static function get_old_price( $product_id ) {
		$old_price = (float) get_post_meta( $product_id, self::OLD_PRICE_META, true );
		return $old_price > self::get_price( $product_id ) ? $old_price : 0.0;
	}

	/**
	 * Retorna o máximo de parcelas configurado para cartão futuro.
	 *
	 * @param int $product_id ID do produto.
	 * @return int
	 */
	public static function get_installments( $product_id ) {
		$installments = absint( get_post_meta( $product_id, self::INSTALLMENTS_META, true ) );
		return ( $installments >= 2 && $installments <= 12 ) ? $installments : 0;
	}

	/**
	 * Retorna o modo da prévia de parcelas.
	 *
	 * @param int $product_id ID do produto.
	 * @return string
	 */
	public static function get_installments_mode( $product_id ) {
		$mode = (string) get_post_meta( $product_id, self::INSTALLMENTS_MODE_META, true );
		return in_array( $mode, array( 'fixed', 'choice' ), true ) ? $mode : 'fixed';
	}

	/**
	 * Adiciona a coluna de preço na listagem.
	 *
	 * @param array $columns Colunas atuais.
	 * @return array
	 */
	public function add_price_column( $columns ) {
		$columns['felipix_price'] = 'Preço';
		return $columns;
	}

	/** Adds a direct position control to the Products PIX listing. */
	public function add_position_column( $columns ) {
		return array_slice( $columns, 0, 2, true ) + array( 'felipix_position' => 'Posição' ) + array_slice( $columns, 2, null, true );
	}

	/** Renders the drag handle and numeric position field. */
	public function render_position_column( $column, $post_id ) {
		if ( 'felipix_position' !== $column ) { return; }
		printf( '<span class="felipix-product-drag" aria-hidden="true">↕</span><label class="screen-reader-text" for="felipix-position-%1$d">Posição</label><input id="felipix-position-%1$d" class="small-text felipix-product-position" type="number" min="0" step="1" value="%2$d" data-product-id="%1$d" />', (int) $post_id, (int) get_post_field( 'menu_order', $post_id ) );
	}

	/** Applies manual positions in the store and in the default product list. */
	public function apply_product_order( $query ) {
		if ( ! $query instanceof WP_Query || self::CPT !== $query->get( 'post_type' ) || $query->get( 'orderby' ) ) { return; }
		$query->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
		$query->set( 'order', 'ASC' );
	}

	/** Saves positions submitted by drag-and-drop or the numeric field. */
	public function save_product_order() {
		if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => 'Sem permissão.' ), 403 ); }
		check_ajax_referer( 'felipix_save_product_order', 'nonce' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each pair is normalized with absint before use.
		$items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();
		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? absint( $item['id'] ) : 0; $position = isset( $item['position'] ) ? absint( $item['position'] ) : 0;
			if ( $id && self::CPT === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) { wp_update_post( array( 'ID' => $id, 'menu_order' => $position ) ); }
		}
		wp_send_json_success();
	}

	/**
	 * Renderiza o valor na coluna de preço.
	 *
	 * @param string $column  Nome da coluna.
	 * @param int    $post_id ID do post.
	 * @return void
	 */
	public function render_price_column( $column, $post_id ) {
		if ( 'felipix_price' !== $column ) {
			return;
		}
		$price = self::get_price( $post_id );
		echo 'R$ ' . esc_html( number_format( $price, 2, ',', '.' ) );
	}
}
