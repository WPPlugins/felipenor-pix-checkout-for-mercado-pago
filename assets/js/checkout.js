/**
 * Felipenor PIX Mercado Pago — loja, carrinho e checkout no front-end.
 * Vanilla JS (sem dependências) para manter o site leve.
 */
(function () {
	'use strict';

	var cfg = window.FELIPIX_CFG;
	if (!cfg) {
		return;
	}
	var i18n = cfg.i18n || {};
	var timers = {};
	var CART_KEY = 'felipix_cart';
	var CART_COOKIE = 'felipix_cart_backup';
	var cartMemory = [];

	function t(key, fallback) {
		return i18n[key] || fallback;
	}

	function create(tag, className, html) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (typeof html === 'string') {
			node.innerHTML = html;
		}
		return node;
	}

	function post(action, data) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (key) {
			body.append(key, data[key]);
		});

		return fetch(cfg.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (response) {
			return response.json();
		});
	}

	function setStatus(node, message, modifier) {
		if (!node) {
			return;
		}
		node.className = 'felipix-status' + (modifier ? ' felipix-status--' + modifier : '');
		node.textContent = message;
	}

	/* ------------------------------------------------------------------ *
	 * Carrinho (localStorage)
	 * ------------------------------------------------------------------ */

	function getCart() {
		try {
			var raw = window.localStorage.getItem(CART_KEY);
			if (!raw) {
				var match = document.cookie.match(new RegExp('(?:^|; )' + CART_COOKIE + '=([^;]*)'));
				raw = match ? decodeURIComponent(match[1]) : '';
			}
			var data = raw ? JSON.parse(raw) : cartMemory;
			if (!Array.isArray(data)) {
				return [];
			}
			return data.filter(function (item) {
				return item && item.id && (parseInt(item.qty, 10) || 0) > 0;
			}).map(function (item) {
				return {
					id: String(item.id),
					qty: parseInt(item.qty, 10) || 1,
					title: typeof item.title === 'string' ? item.title : '',
					price: item.price || '',
					image: typeof item.image === 'string' ? item.image : ''
				};
			});
		} catch (e) {
			return cartMemory;
		}
	}

	function setCart(items) {
		var serialized = JSON.stringify(items || []);
		cartMemory = items || [];
		try {
			window.localStorage.setItem(CART_KEY, serialized);
		} catch (e) {
			// Alguns navegadores ou modos de privacidade bloqueiam localStorage.
			// O cookie próprio mantém o carrinho entre as páginas nesse caso.
		}
		try {
			document.cookie = CART_COOKIE + '=' + encodeURIComponent(serialized) + '; path=/; max-age=2592000; SameSite=Lax';
		} catch (e) {
			// O carrinho continua disponível nesta página por meio de cartMemory.
		}
		updateCartButton();
	}

	function addToCart(id, qty, details) {
		id = String(id);
		qty = parseInt(qty, 10) || 1;
		var cart = getCart();
		var found = false;

		cart.forEach(function (item) {
			if (String(item.id) === id) {
				item.qty += qty;
				if (details) {
					item.title = details.title || item.title || '';
					item.price = details.price || item.price || '';
					item.image = details.image || item.image || '';
				}
				found = true;
			}
		});
		if (!found) {
			cart.push({
				id: id,
				qty: qty,
				title: details && details.title ? details.title : '',
				price: details && details.price ? details.price : '',
				image: details && details.image ? details.image : ''
			});
		}
		setCart(cart);
		toast(t('added', 'Adicionado ao carrinho!'));
		openCartDrawer();
	}

	function cartCount() {
		return getCart().reduce(function (sum, item) {
			return sum + (parseInt(item.qty, 10) || 0);
		}, 0);
	}

	/* ------------------------------------------------------------------ *
	 * Aviso (toast) e botão do carrinho
	 * ------------------------------------------------------------------ */

	function toast(message) {
		var node = create('div', 'felipix-toast', message + ' <a href="#">' + t('view_cart', 'Ver carrinho') + '</a>');
		node.querySelector('a').addEventListener('click', function (event) {
			event.preventDefault();
			openCartDrawer();
		});
		document.body.appendChild(node);
		setTimeout(function () {
			node.classList.add('is-hide');
			setTimeout(function () {
				if (node.parentNode) {
					node.parentNode.removeChild(node);
				}
			}, 300);
		}, 3500);
	}

	function goToCart() {
		if (cfg.cart_url) {
			window.location.href = cfg.cart_url;
		} else {
			toast('Configure a “Página do carrinho” nas configurações do plugin.');
		}
	}

	function goToCheckout() {
		if (cfg.checkout_url) {
			window.location.href = cfg.checkout_url;
		} else {
			toast('Configure a “Página do checkout” nas configurações do plugin.');
		}
	}

	function closeCartDrawer() {
		var drawer = document.querySelector('[data-felipix-cart-drawer]');
		if (!drawer) {
			return;
		}
		drawer.classList.remove('is-open');
		document.body.classList.remove('felipix-cart-open');
	}

	function ensureCartDrawer() {
		var drawer = document.querySelector('[data-felipix-cart-drawer]');
		if (drawer) {
			return drawer;
		}

		drawer = create('div', 'felipix-cart-drawer');
		drawer.setAttribute('data-felipix-cart-drawer', '');
		drawer.innerHTML = '' +
			'<button type="button" class="felipix-cart-drawer__backdrop" aria-label="Fechar carrinho"></button>' +
			'<aside class="felipix-cart-drawer__panel" role="dialog" aria-modal="true" aria-label="Seu carrinho">' +
				'<header class="felipix-cart-drawer__head"><div><span>Seu pedido</span><h3>Meu carrinho</h3></div><button type="button" class="felipix-cart-drawer__close" aria-label="Fechar carrinho">&times;</button></header>' +
				'<div class="felipix-cart-drawer__items" data-felipix-drawer-items></div>' +
				'<p class="felipix-cart-drawer__empty" data-felipix-drawer-empty hidden>Seu carrinho está vazio.</p>' +
				'<footer class="felipix-cart-drawer__footer" data-felipix-drawer-footer hidden><div class="felipix-cart-drawer__total"><span>Total</span><strong data-felipix-drawer-total></strong></div><button type="button" class="felipix-btn" data-felipix-drawer-checkout>Finalizar compra</button><a class="felipix-cart-drawer__link" href="#" data-felipix-drawer-page>Ver carrinho completo</a></footer>' +
			'</aside>';
		drawer.querySelector('.felipix-cart-drawer__backdrop').addEventListener('click', closeCartDrawer);
		drawer.querySelector('.felipix-cart-drawer__close').addEventListener('click', closeCartDrawer);
		drawer.querySelector('[data-felipix-drawer-checkout]').addEventListener('click', goToCheckout);
		drawer.querySelector('[data-felipix-drawer-page]').addEventListener('click', function (event) {
			event.preventDefault();
			goToCart();
		});
		document.body.appendChild(drawer);
		return drawer;
	}

	function renderSavedCartItems(itemsBox, emptyBox, footer, totalBox, cart) {
		var total = 0;
		emptyBox.hidden = true;
		footer.hidden = false;
		itemsBox.innerHTML = '';
		cart.forEach(function (item) {
			var qty = parseInt(item.qty, 10) || 1;
			var price = parseFloat(item.price || 0) || 0;
			total += price * qty;
			var row = create('article', 'felipix-cart-drawer__row');
			if (item.image) {
				var image = create('img', 'felipix-cart-drawer__image');
				image.src = item.image;
				image.alt = item.title || 'Produto';
				row.appendChild(image);
			}
			var info = create('div', 'felipix-cart-drawer__info');
			info.appendChild(create('strong', '', item.title || 'Produto selecionado'));
			info.appendChild(create('span', '', qty + ' x R$ ' + price.toFixed(2).replace('.', ',')));
			row.appendChild(info);
			itemsBox.appendChild(row);
		});
		if (totalBox) {
			totalBox.textContent = 'R$ ' + total.toFixed(2).replace('.', ',');
		}
	}

	function renderCartDrawer() {
		var drawer = ensureCartDrawer();
		var itemsBox = drawer.querySelector('[data-felipix-drawer-items]');
		var emptyBox = drawer.querySelector('[data-felipix-drawer-empty]');
		var footer = drawer.querySelector('[data-felipix-drawer-footer]');
		var totalBox = drawer.querySelector('[data-felipix-drawer-total]');
		var cart = getCart();

		if (!cart.length) {
			itemsBox.innerHTML = '';
			emptyBox.hidden = false;
			footer.hidden = true;
			return;
		}

		post('felipix_cart_info', { items: JSON.stringify(cart) }).then(function (response) {
			var data = response && response.success ? response.data : null;
			if (!data || data.empty || !data.items.length) {
				// Não descarte um carrinho válido apenas porque a resposta AJAX foi
				// temporariamente vazia. Isso evita que cache ou hospedagem apaguem
				// produtos que o cliente acabou de selecionar.
				renderSavedCartItems(itemsBox, emptyBox, footer, totalBox, cart);
				return;
			}

			emptyBox.hidden = true;
			footer.hidden = false;
			totalBox.textContent = 'R$ ' + data.total;
			itemsBox.innerHTML = '';
			data.items.forEach(function (item) {
				var row = create('article', 'felipix-cart-drawer__row');
				if (item.image) {
					var image = create('img', 'felipix-cart-drawer__image');
					image.src = item.image;
					image.alt = item.title;
					row.appendChild(image);
				}
				var info = create('div', 'felipix-cart-drawer__info');
				info.appendChild(create('strong', '', item.title));
				info.appendChild(create('span', '', item.qty + ' x R$ ' + item.price));
				var controls = create('div', 'felipix-cart-drawer__controls');
				var remove = create('button', '', 'Remover');
				remove.type = 'button';
				remove.addEventListener('click', function () {
					setCart(getCart().filter(function (entry) { return String(entry.id) !== String(item.id); }));
					renderCartDrawer();
				});
				controls.appendChild(remove);
				controls.appendChild(create('strong', '', 'R$ ' + item.subtotal));
				info.appendChild(controls);
				row.appendChild(info);
				itemsBox.appendChild(row);
			});
		}).catch(function () {
			renderSavedCartItems(itemsBox, emptyBox, footer, totalBox, cart);
		});
	}

	function openCartDrawer() {
		var drawer = ensureCartDrawer();
		renderCartDrawer();
		drawer.classList.add('is-open');
		document.body.classList.add('felipix-cart-open');
	}

	function updateCartButton() {
		var button = document.querySelector('[data-felipix-cart-button]');
		if (!button) {
			return;
		}
		var count = cartCount();
		button.querySelector('[data-felipix-cart-count]').textContent = count;
		button.hidden = count <= 0;
	}

	function ensureCartButton() {
		if (document.querySelector('[data-felipix-cart-button]')) {
			return;
		}
		var button = create('button', 'felipix-cart-button', '<span class="felipix-cart-button__icon">🛒</span> <span data-felipix-cart-count>0</span>');
		button.type = 'button';
		button.setAttribute('data-felipix-cart-button', '');
		button.addEventListener('click', openCartDrawer);
		document.body.appendChild(button);
		updateCartButton();
	}

	/* ------------------------------------------------------------------ *
	 * Slider de imagens
	 * ------------------------------------------------------------------ */

	function initSliders(root) {
		(root || document).querySelectorAll('[data-felipix-slider]').forEach(function (slider) {
			if (slider.dataset.felipixReady) {
				return;
			}
			slider.dataset.felipixReady = '1';

			var images = slider.querySelectorAll('.felipix-slider__img');
			var dots = slider.querySelectorAll('.felipix-slider__dot');
			if (images.length < 2) {
				return;
			}

			var index = 0;
			var timer = null;

			function show(next) {
				index = (next + images.length) % images.length;
				images.forEach(function (img, i) {
					img.classList.toggle('is-active', i === index);
				});
				dots.forEach(function (dot, i) {
					dot.classList.toggle('is-active', i === index);
				});
			}

			function start() {
				stop();
				timer = setInterval(function () {
					show(index + 1);
				}, 4500);
			}

			function stop() {
				if (timer) {
					clearInterval(timer);
					timer = null;
				}
			}

			slider.querySelectorAll('[data-felipix-slide]').forEach(function (button) {
				button.addEventListener('click', function (event) {
					event.preventDefault();
					show(index + (button.getAttribute('data-felipix-slide') === 'next' ? 1 : -1));
					start();
				});
			});

			dots.forEach(function (dot) {
				dot.addEventListener('click', function (event) {
					event.preventDefault();
					show(parseInt(dot.getAttribute('data-felipix-dot'), 10));
					start();
				});
			});

			slider.addEventListener('mouseenter', stop);
			slider.addEventListener('mouseleave', start);

			start();
		});
	}

	function initProductSearch() {
		var input = document.querySelector('[data-felipix-product-search]');
		if (!input) {
			return;
		}
		var count = document.querySelector('[data-felipix-product-count]');
		var cards = Array.prototype.slice.call(document.querySelectorAll('[data-felipix-product-search-text]'));
		function filter() {
			var term = (input.value || '').toLowerCase().trim();
			var visible = 0;
			cards.forEach(function (card) {
				var match = !term || (card.getAttribute('data-felipix-product-search-text') || '').indexOf(term) !== -1;
				card.hidden = !match;
				if (match) {
					visible++;
				}
			});
			if (count) {
				count.textContent = term ? visible + (visible === 1 ? ' produto encontrado' : ' produtos encontrados') : '';
			}
		}
		input.addEventListener('input', filter);
	}

	/* ------------------------------------------------------------------ *
	 * Quantidade e "Adicionar ao carrinho"
	 * ------------------------------------------------------------------ */

	function clampQty(input, delta) {
		var min = parseInt(input.getAttribute('min'), 10) || 1;
		var max = parseInt(input.getAttribute('max'), 10) || 0;
		var value = (parseInt(input.value, 10) || min) + delta;
		if (value < min) {
			value = min;
		}
		if (max > 0 && value > max) {
			value = max;
		}
		input.value = value;
	}

	document.addEventListener('click', function (event) {
		var target = event.target;

		if (target.closest && target.closest('[data-felipix-plus], [data-felipix-minus]')) {
			event.preventDefault();
			var button = target.closest('[data-felipix-plus], [data-felipix-minus]');
			var input = button.parentNode.querySelector('[data-felipix-qty-input]');
			if (input) {
				clampQty(input, button.hasAttribute('data-felipix-plus') ? 1 : -1);
			}
			return;
		}

		var add = target.closest ? target.closest('[data-felipix-add]') : null;
		if (add) {
			event.preventDefault();
			var card = add.closest('[data-felipix-product]');
			var qtyInput = card ? card.querySelector('[data-felipix-qty-input]') : null;
			addToCart(add.getAttribute('data-id'), qtyInput ? qtyInput.value : 1, {
				title: add.getAttribute('data-title') || '',
				price: add.getAttribute('data-price') || '',
				image: card && card.querySelector('img') ? card.querySelector('img').src : ''
			});
			return;
		}

		var goCheckout = target.closest ? target.closest('[data-felipix-go-checkout]') : null;
		if (goCheckout) {
			event.preventDefault();
			goToCheckout();
		}
	});

	/* ------------------------------------------------------------------ *
	 * Página do carrinho
	 * ------------------------------------------------------------------ */

	function renderCartPage() {
		var root = document.querySelector('[data-felipix-cart]');
		if (!root) {
			return;
		}

		var itemsBox = root.querySelector('[data-felipix-cart-items]');
		var emptyBox = root.querySelector('[data-felipix-cart-empty]');
		var footer = root.querySelector('[data-felipix-cart-footer]');
		var totalBox = root.querySelector('[data-felipix-cart-total]');
		var cart = getCart();

		if (!cart.length) {
			itemsBox.innerHTML = '';
			emptyBox.hidden = false;
			footer.hidden = true;
			return;
		}

		post('felipix_cart_info', { items: JSON.stringify(cart) }).then(function (response) {
			var data = response && response.success ? response.data : null;
			if (!data || data.empty || !data.items.length) {
				itemsBox.innerHTML = '';
				emptyBox.hidden = false;
				footer.hidden = true;
				setCart([]);
				return;
			}

			emptyBox.hidden = true;
			footer.hidden = false;
			totalBox.textContent = 'R$ ' + data.total;
			itemsBox.innerHTML = '';

			var shippingBox = root.querySelector('[data-felipix-shipping]');
			if (shippingBox) {
				shippingBox.hidden = !data.requires_address;
			}

			data.items.forEach(function (item) {
				var row = create('div', 'felipix-cart__row');

				var thumb = create('div', 'felipix-cart__thumb');
				if (item.image) {
					var img = create('img');
					img.src = item.image;
					img.alt = item.title;
					thumb.appendChild(img);
				}

				var info = create('div', 'felipix-cart__info');
				info.appendChild(create('div', 'felipix-cart__name', item.title));
				info.appendChild(create('div', 'felipix-cart__price', 'R$ ' + item.price + ' un.'));

				var qty = create('div', 'felipix-qty');
				var minus = create('button', '', '&minus;');
				minus.type = 'button';
				var input = create('input');
				input.type = 'number';
				input.min = '1';
				input.value = item.qty;
				var plus = create('button', '', '&plus;');
				plus.type = 'button';

				function commit(newQty) {
					var next = getCart();
					next.forEach(function (entry) {
						if (String(entry.id) === String(item.id)) {
							entry.qty = newQty;
						}
					});
					setCart(next);
					renderCartPage();
				}

				minus.addEventListener('click', function () {
					commit(Math.max(1, item.qty - 1));
				});
				plus.addEventListener('click', function () {
					commit(item.qty + 1);
				});
				input.addEventListener('change', function () {
					commit(Math.max(1, parseInt(input.value, 10) || 1));
				});

				qty.appendChild(minus);
				qty.appendChild(input);
				qty.appendChild(plus);

				var sub = create('div', 'felipix-cart__sub', 'R$ ' + item.subtotal);

				var remove = create('button', 'felipix-cart__remove', '&times;');
				remove.type = 'button';
				remove.setAttribute('aria-label', t('remove', 'Remover'));
				remove.addEventListener('click', function () {
					setCart(getCart().filter(function (entry) {
						return String(entry.id) !== String(item.id);
					}));
					renderCartPage();
				});

				row.appendChild(thumb);
				row.appendChild(info);
				row.appendChild(qty);
				row.appendChild(sub);
				row.appendChild(remove);
				itemsBox.appendChild(row);
			});
		}).catch(function () {
			itemsBox.innerHTML = '';
			emptyBox.hidden = false;
			emptyBox.textContent = 'Não foi possível carregar os itens agora. Atualize a página e tente novamente.';
			footer.hidden = true;
		});
	}

	function collectCustomFields(form) {
		var fields = [];
		var missing = '';

		form.querySelectorAll('[data-felipix-cf]').forEach(function (input) {
			var label = input.getAttribute('data-label') || '';
			if (!label) {
				return;
			}
			var value = input.type === 'checkbox'
				? (input.checked ? input.value : '')
				: (input.value ? input.value.trim() : '');

			if (input.hasAttribute('data-required') && !value) {
				missing = label;
			}
			fields.push({ label: label, value: value });
		});

		return { fields: fields, missing: missing };
	}

	function initCartForm() {
		var root = document.querySelector('[data-felipix-cart]');
		if (!root) {
			return;
		}
		var form = root.querySelector('[data-felipix-cart-form]');
		var status = root.querySelector('[data-felipix-cart-status]');
		var result = root.querySelector('[data-felipix-cart-result]');
		var footer = root.querySelector('[data-felipix-cart-footer]');
		var itemsBox = root.querySelector('[data-felipix-cart-items]');
		if (!form) {
			return;
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();

			if (!getCart().length) {
				setStatus(status, t('empty', 'Seu carrinho está vazio.'), 'error');
				return;
			}

			var custom = collectCustomFields(form);
			if (custom.missing) {
				setStatus(status, 'Preencha o campo "' + custom.missing + '".', 'error');
				return;
			}

			var shippingBox = form.querySelector('[data-felipix-shipping]');
			var needsShipping = shippingBox && !shippingBox.hidden;
			var shipping = {};
			if (needsShipping) {
				var required = ['shipping_name', 'shipping_address', 'shipping_number', 'shipping_neighborhood', 'shipping_city', 'shipping_state', 'shipping_zip', 'shipping_phone'];
				for (var i = 0; i < required.length; i++) {
					var input = form.elements.namedItem(required[i]);
					var val = input ? (input.value || '').trim() : '';
					if (!val) {
						setStatus(status, 'Preencha todos os campos do endereço de entrega.', 'error');
						return;
					}
					shipping[required[i]] = val;
				}
				var comp = form.elements.namedItem('shipping_complement');
				shipping['shipping_complement'] = comp ? comp.value.trim() : '';
			}

			setStatus(status, t('loading', 'Gerando pagamento...'));

			var payload = {
				items: JSON.stringify(getCart()),
				name: form.elements.namedItem('name').value,
				email: form.elements.namedItem('email').value,
				doc: form.elements.namedItem('doc').value.replace(/\D/g, ''),
				fields: JSON.stringify(custom.fields),
				account_password: form.elements.namedItem('account_password') ? form.elements.namedItem('account_password').value : ''
			};
			var selectedMethod = form.querySelector('input[name="payment_method"]:checked');
			payload.payment_method = selectedMethod ? selectedMethod.value : 'pix';

			if (needsShipping) {
				Object.keys(shipping).forEach(function (key) {
					payload[key] = shipping[key];
				});
			}

			post('felipix_create', payload).then(function (response) {
				if (!response || !response.success) {
					var message = response && response.data && response.data.message
						? response.data.message
						: t('error', 'Erro ao gerar o PIX.');
					setStatus(status, message, 'error');
					return;
				}
				if (response.data && response.data.checkout_url) {
					setStatus(status, 'Redirecionando para o pagamento seguro do Mercado Pago...', 'paid');
					window.location.assign(response.data.checkout_url);
					return;
				}
				itemsBox.innerHTML = '';
				footer.hidden = true;
				result.innerHTML = '<div class="felipix-status felipix-status--paid">' + t('expected', 'Valor a pagar') + ': R$ ' + response.data.amount + '</div>';
				setCart([]);
				renderQr(result, response.data);
			}).catch(function () {
				setStatus(status, t('error', 'Erro ao gerar o PIX.'), 'error');
			});
		});
	}

	/* ------------------------------------------------------------------ *
	 * QR Code e acompanhamento do pagamento
	 * ------------------------------------------------------------------ */

	function renderQr(container, data) {
		if (data.qr_code_base64) {
			var qr = create('div', 'felipix-qr');
			qr.appendChild(create('p', '', t('scan', 'Escaneie o QR Code:')));
			var img = create('img');
			img.alt = 'QR Code PIX';
			img.src = data.qr_code_base64.indexOf('data:') === 0
				? data.qr_code_base64
				: 'data:image/png;base64,' + data.qr_code_base64;
			qr.appendChild(img);
			container.appendChild(qr);
		}

		if (data.qr_code) {
			var copyRow = create('div', 'felipix-copy');
			var codeInput = create('input');
			codeInput.type = 'text';
			codeInput.readOnly = true;
			codeInput.value = data.qr_code;
			var copyBtn = create('button');
			copyBtn.type = 'button';
			copyBtn.textContent = t('copy', 'Copiar código PIX');
			copyBtn.addEventListener('click', function () {
				codeInput.select();
				if (navigator.clipboard) {
					navigator.clipboard.writeText(data.qr_code);
				} else {
					document.execCommand('copy');
				}
				copyBtn.textContent = t('copied', 'Código copiado!');
			});
			copyRow.appendChild(codeInput);
			copyRow.appendChild(copyBtn);
			container.appendChild(copyRow);
		}

		if (data.ticket_url) {
			var ticket = create('p');
			ticket.innerHTML = '<a href="' + data.ticket_url + '" target="_blank" rel="noopener">' + t('ticket', 'Abrir comprovante') + '</a>';
			container.appendChild(ticket);
		}

		var status = create('div', 'felipix-status');
		setStatus(status, t('pending', 'Aguardando confirmação do pagamento...'));
		container.appendChild(status);

		startPolling(data.order_key, status);
	}

	function startPolling(orderKey, status) {
		if (!orderKey) {
			return;
		}
		if (timers[orderKey]) {
			clearInterval(timers[orderKey]);
		}

		var attempts = 0;
		timers[orderKey] = setInterval(function () {
			attempts++;
			if (attempts > 120) {
				clearInterval(timers[orderKey]);
				return;
			}
			post('felipix_status', { order_key: orderKey }).then(function (response) {
				if (!response || !response.success) {
					return;
				}
				if (response.data.paid) {
					clearInterval(timers[orderKey]);
					setStatus(status, t('paid', 'Pagamento confirmado! Obrigado.'), 'paid');
				} else {
					setStatus(status, t('pending', 'Aguardando confirmação do pagamento...'));
				}
			});
		}, 5000);
	}

	/* ------------------------------------------------------------------ *
	 * Inicialização
	 * ------------------------------------------------------------------ */

	document.addEventListener('DOMContentLoaded', function () {
		initSliders(document);
		initProductSearch();
		ensureCartButton();
		renderCartPage();
		initCartForm();
	});
})();
