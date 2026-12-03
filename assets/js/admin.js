/* CustomGeoBlock admin helpers. No dependencies besides wp.i18n. */
(function () {
	'use strict';
	var __ = (window.wp && wp.i18n) ? wp.i18n.__ : function (s) { return s; };

	/* Two-step confirmation without blocking browser dialogs. */
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-cgb-confirm]');
		if (!btn) { return; }
		if (btn.getAttribute('data-cgb-armed') === '1') { return; }
		e.preventDefault();
		var label = btn.textContent;
		btn.setAttribute('data-cgb-armed', '1');
		btn.textContent = btn.getAttribute('data-cgb-confirm') + ' ' + __('Click again to confirm.', 'customgeoblock');
		btn.classList.add('cgb-armed');
		setTimeout(function () {
			btn.removeAttribute('data-cgb-armed');
			btn.textContent = label;
			btn.classList.remove('cgb-armed');
		}, 5000);
	});

	/* Searchable multi-selects: filter box + selected chips. */
	function enhanceMulti(sel) {
		var wrap = document.createElement('div');
		wrap.className = 'cgb-ms';
		var search = document.createElement('input');
		search.type = 'search';
		search.className = 'cgb-ms-search';
		search.placeholder = __('Type to filter…', 'customgeoblock');
		search.setAttribute('aria-label', __('Filter options', 'customgeoblock'));
		search.setAttribute('aria-controls', sel.id);
		var chips = document.createElement('div');
		chips.className = 'cgb-ms-chips';
		chips.setAttribute('aria-live', 'polite');
		sel.parentNode.insertBefore(wrap, sel);
		wrap.appendChild(search);
		wrap.appendChild(sel);
		wrap.appendChild(chips);
		function render() {
			chips.innerHTML = '';
			Array.prototype.forEach.call(sel.selectedOptions, function (o) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'cgb-chip';
				b.textContent = o.textContent + ' ×';
				b.setAttribute('aria-label', __('Remove', 'customgeoblock') + ' ' + o.textContent);
				b.addEventListener('click', function () { o.selected = false; render(); });
				chips.appendChild(b);
			});
		}
		search.addEventListener('input', function () {
			var q = search.value.toLowerCase();
			Array.prototype.forEach.call(sel.options, function (o) {
				o.hidden = q && o.textContent.toLowerCase().indexOf(q) === -1 && o.value.toLowerCase() !== q;
			});
		});
		sel.addEventListener('change', render);
		render();
	}
	Array.prototype.forEach.call(document.querySelectorAll('[data-cgb-multiselect]'), enhanceMulti);

	/* Select-all checkbox. */
	document.addEventListener('change', function (e) {
		if (!e.target.matches('[data-cgb-checkall]')) { return; }
		var table = e.target.closest('table');
		Array.prototype.forEach.call(table.querySelectorAll('tbody input[type=checkbox]'), function (c) { c.checked = e.target.checked; });
	});

	/* Up/down ordering of table rows (keyboard accessible). */
	document.addEventListener('click', function (e) {
		var b = e.target.closest('.cgb-move');
		if (!b) { return; }
		var row = b.closest('tr');
		var dir = parseInt(b.getAttribute('data-dir'), 10);
		var sib = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
		if (!sib) { return; }
		if (dir < 0) { row.parentNode.insertBefore(row, sib); } else { row.parentNode.insertBefore(sib, row); }
		b.focus();
	});

	/* Show/hide dependent fields. */
	function toggle(cb) {
		var target = document.querySelector(cb.getAttribute('data-cgb-toggle'));
		if (target) { target.hidden = !cb.checked; }
	}
	Array.prototype.forEach.call(document.querySelectorAll('[data-cgb-toggle]'), function (cb) {
		toggle(cb);
		cb.addEventListener('change', function () { toggle(cb); });
	});
}());
