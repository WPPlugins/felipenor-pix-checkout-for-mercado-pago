(function () {
	'use strict';
	var cfg = window.FELIPIX_DARK_MODE;
	if (!cfg) { return; }
	var key = 'felipix_dark_mode_preference';
	function preference() {
		if (cfg.persist) { try { var saved = localStorage.getItem(key); if (saved === 'dark' || saved === 'light') { return saved; } } catch (e) {} }
		return cfg.defaultMode === 'dark' ? 'dark' : 'light';
	}
	function apply(mode) {
		var dark = mode === 'dark';
		document.documentElement.classList.toggle('felipix-dark-mode-active', dark);
		document.documentElement.setAttribute('data-felipix-color-mode', dark ? 'dark' : 'light');
		if (cfg.persist) { try { localStorage.setItem(key, dark ? 'dark' : 'light'); } catch (e) {} }
		var button = document.querySelector('.felipix-dark-mode-toggle');
		if (button) { decorate(button, dark); }
	}
	function icon(dark) {
		if (cfg.style === 'sun') { return '☀'; }
		if (cfg.style === 'moon' || cfg.style === 'minimal') { return '☾'; }
		return dark ? '☀' : '☾';
	}
	function decorate(button, dark) {
		var next = dark ? 'light' : 'dark';
		button.setAttribute('aria-pressed', dark ? 'true' : 'false');
		button.setAttribute('aria-label', dark ? cfg.lightText : cfg.darkText);
		button.title = cfg.tooltip ? (dark ? cfg.lightText : cfg.darkText) : '';
		button.classList.toggle('is-dark', dark);
		button.classList.toggle('is-light', !dark);
		button.classList.toggle('is-animate', !!cfg.animate);
		button.classList.remove('felipix-dark-effect-smooth', 'felipix-dark-effect-rotate', 'felipix-dark-effect-pulse', 'felipix-dark-effect-none');
		button.classList.add('felipix-dark-effect-' + (cfg.transition || 'smooth'));
		var image = dark ? cfg.darkImage : cfg.lightImage;
		if (cfg.style === 'custom-image' && image) { button.innerHTML = '<img alt="" src="' + image.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '">'; } else { button.textContent = icon(dark); }
		button.setAttribute('data-next-mode', next);
	}
	apply(preference());
	document.addEventListener('DOMContentLoaded', function () {
		var button = document.createElement('button');
		button.type = 'button'; button.className = 'felipix-dark-mode-toggle';
		button.setAttribute('aria-live', 'polite');
		decorate(button, document.documentElement.classList.contains('felipix-dark-mode-active'));
		if (cfg.allowToggle) { button.addEventListener('click', function () { apply(document.documentElement.classList.contains('felipix-dark-mode-active') ? 'light' : 'dark'); }); }
		else { button.setAttribute('disabled', 'disabled'); }
		document.body.appendChild(button);
	});
}());
