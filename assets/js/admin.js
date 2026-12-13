/**
 * Felipenor PIX Mercado Pago — scripts do admin (galeria de imagens do produto).
 */
jQuery( function ( $ ) {
	'use strict';

	var frame;
	var $list = $( '#fpay_gallery .fpay-gallery__list' );
	var $input = $( '#fpay_gallery_input' );

	if ( ! $list.length ) {
		return;
	}

	function sync() {
		var ids = $list.find( 'li' ).map( function () {
			return $( this ).data( 'id' );
		} ).get();
		$input.val( ids.join( ',' ) );
	}

	$( '#fpay_gallery_add' ).on( 'click', function ( event ) {
		event.preventDefault();

		if ( frame ) {
			frame.open();
			return;
		}

		frame = wp.media( {
			title: 'Selecionar imagens do produto',
			button: { text: 'Usar estas imagens' },
			library: { type: 'image' },
			multiple: true
		} );

		frame.on( 'select', function () {
			frame.state().get( 'selection' ).each( function ( attachment ) {
				var data = attachment.toJSON();
				if ( ! data.id ) {
					return;
				}
				if ( $list.find( 'li[data-id="' + data.id + '"]' ).length ) {
					return;
				}
				var url = ( data.sizes && data.sizes.thumbnail ) ? data.sizes.thumbnail.url : data.url;
				$list.append(
					'<li data-id="' + data.id + '"><img src="' + url + '" />' +
					'<button type="button" class="fpay-gallery__remove" aria-label="Remover">&times;</button></li>'
				);
			} );
			sync();
		} );

		frame.open();
	} );

	$list.on( 'click', '.fpay-gallery__remove', function ( event ) {
		event.preventDefault();
		$( this ).closest( 'li' ).remove();
		sync();
	} );
} );
