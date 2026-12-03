/* CustomGeoBlock front-end: notice dismissal, accessible modal, countdown, selector. No dependencies. */
(function () {
	'use strict';
	function setCookie(name, days) {
		var exp = '';
		if (days > 0) {
			var d = new Date();
			d.setTime(d.getTime() + days * 864e5);
			exp = '; expires=' + d.toUTCString();
		}
		document.cookie = name + '=1' + exp + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}
	function focusables(el) {
		return Array.prototype.slice.call(el.querySelectorAll('a[href],button:not([disabled]),select,input,textarea,[tabindex]:not([tabindex="-1"])'));
	}
	function initNotice(el) {
		var modal = el.getAttribute('aria-modal') === 'true';
		var previous = document.activeElement;
		function close() {
			el.hidden = true;
			setCookie(el.getAttribute('data-cookie'), parseInt(el.getAttribute('data-days'), 10) || 0);
			document.removeEventListener('keydown', onKey, true);
			if (modal && previous && previous.focus) { previous.focus(); }
		}
		function onKey(e) {
			if (e.key === 'Escape' && el.querySelector('[data-cgb-dismiss]')) { e.preventDefault(); close(); return; }
			if (modal && e.key === 'Tab') {
				var f = focusables(el);
				if (!f.length) { return; }
				var first = f[0], last = f[f.length - 1];
				if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
				else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
			}
		}
		var btn = el.querySelector('[data-cgb-dismiss]');
		if (btn) { btn.addEventListener('click', close); }
		document.addEventListener('keydown', onKey, true);
		if (modal) {
			var f = focusables(el);
			if (f.length) { f[0].focus(); }
		}
	}
	function initCountdown(el) {
		var until = Date.parse(el.getAttribute('data-cgb-until'));
		if (isNaN(until)) { return; }
		var label = el.textContent.trim();
		function tick() {
			var s = Math.max(0, Math.floor((until - Date.now()) / 1000));
			var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
			function p(n) { return (n < 10 ? '0' : '') + n; }
			el.textContent = label + ' (' + (d ? d + 'd ' : '') + p(h) + ':' + p(m) + ':' + p(sec) + ')';
			if (s > 0) { setTimeout(tick, 1000); }
		}
		tick();
	}
	function initSelect(sel) {
		sel.addEventListener('change', function () {
			if (sel.value) { window.location.href = sel.value; }
		});
	}
	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-cgb-notice]'), initNotice);
		Array.prototype.forEach.call(document.querySelectorAll('[data-cgb-until]'), initCountdown);
		Array.prototype.forEach.call(document.querySelectorAll('select[data-cgb-select]'), initSelect);
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
