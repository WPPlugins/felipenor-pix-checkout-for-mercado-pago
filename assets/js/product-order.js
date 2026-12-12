jQuery(function ($) {
	'use strict';
	var $table = $('#the-list');
	if (!$table.length || !window.FELIPIX_PRODUCT_ORDER) { return; }
	function save(items) { $.post(FELIPIX_PRODUCT_ORDER.ajaxUrl, { action: 'felipix_save_product_order', nonce: FELIPIX_PRODUCT_ORDER.nonce, items: items }); }
	$table.sortable({
		items: 'tr', axis: 'y', cursor: 'move', handle: '.felipix-product-drag',
		helper: function (e, row) { var $cells = row.children(); row.children().each(function (i) { $(this).width($cells.eq(i).width()); }); return row; },
		update: function () { var items = []; $table.children('tr').each(function (index) { var id = $(this).attr('id'); if (id && id.indexOf('post-') === 0) { var productId = id.replace('post-', ''); $(this).find('.felipix-product-position').val(index); items.push({ id: productId, position: index }); } }); save(items); }
	});
	$table.on('change', '.felipix-product-position', function () { var $input = $(this); save([{ id: $input.data('product-id'), position: $input.val() }]); });
});
