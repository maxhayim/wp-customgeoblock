/*
 * CustomGeoBlock visual rule builder.
 * Plain DOM + wp.apiFetch (nonce handled by WordPress). No build step.
 * Keyboard: rule list items can be moved with the ▲/▼ buttons or Alt+ArrowUp/Down.
 */
(function () {
	'use strict';
	var D = window.CGB_DATA;
	var root = document.getElementById('cgb-rules-app');
	if (!D || !root || !window.wp || !wp.apiFetch) { return; }
	var __ = wp.i18n.__, sprintf = wp.i18n.sprintf;
	var api = function (path, opts) { return wp.apiFetch(Object.assign({ path: '/customgeoblock/v1' + path }, opts || {})); };

	var rules = (D.rules || []).slice();
	var editing = null;
	var filter = '';
	document.body.classList.add('cgb-has-app');
	Array.prototype.forEach.call(document.querySelectorAll('.cgb-nojs'), function (el) { el.hidden = true; });

	/* ---------- tiny DOM helper ---------- */
	function h(tag, attrs, children) {
		var el = document.createElement(tag);
		attrs = attrs || {};
		Object.keys(attrs).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined || v === false) { return; }
			if (k === 'text') { el.textContent = v; }
			else if (k.slice(0, 2) === 'on') { el.addEventListener(k.slice(2), v); }
			else if (k === 'value') { el.value = v; }
			else if (k === 'checked' || k === 'selected' || k === 'hidden' || k === 'disabled') { el[k] = !!v; }
			else { el.setAttribute(k, v === true ? '' : v); }
		});
		(children || []).forEach(function (c) {
			if (c === null || c === undefined || c === false) { return; }
			el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return el;
	}
	var uid = 0;
	function id(prefix) { uid += 1; return 'cgb-' + prefix + '-' + uid; }
	function select(opts, value, onchange, attrs) {
		var s = h('select', Object.assign({ onchange: function () { onchange(s.value); } }, attrs || {}));
		opts.forEach(function (o) {
			s.appendChild(h('option', { value: String(o[0]), selected: String(o[0]) === String(value), text: o[1] }));
		});
		return s;
	}
	function field(label, control, help) {
		var fid = control.id || id('f');
		control.id = fid;
		return h('label', { class: 'cgb-field', for: fid }, [h('span', { text: label }), control, help ? h('small', { class: 'description', text: help }) : null]);
	}
	function announce(msg) { live.textContent = ''; setTimeout(function () { live.textContent = msg; }, 30); }
	var live = h('div', { class: 'cgb-sr', 'aria-live': 'assertive' });
	document.body.appendChild(live);

	function sortRules() {
		rules.sort(function (a, b) { return (a.priority - b.priority) || 0; });
	}
	function actionLabel(t) { return D.actions[t] || t; }

	/* ---------- summaries ---------- */
	function condSummary(node) {
		if (!node || !node.items || !node.items.length) { return __('every visitor', 'customgeoblock'); }
		var joiner = node.match === 'any' ? ' ' + __('OR', 'customgeoblock') + ' ' : ' ' + __('AND', 'customgeoblock') + ' ';
		var parts = node.items.map(function (it) {
			if (it.type === 'group') { return '(' + condSummary(it) + ')'; }
			var def = D.conditions[it.field] || { label: it.field };
			var v = (it.value || []).join(', ');
			if (it.field === 'cookie' && it.options) { v = it.options.name + (it.options.value ? '=' + it.options.value : ''); }
			return (it.negate ? __('NOT', 'customgeoblock') + ' ' : '') + def.label + ' ' + it.operator.replace(/_/g, ' ') + (v ? ' ' + v : '');
		});
		return (node.negate ? __('NOT', 'customgeoblock') + ' ' : '') + parts.join(joiner);
	}
	function actionSummary(a) {
		switch (a.type) {
			case 'redirect': return actionLabel(a.type) + ' ' + a.status + ' → ' + (a.target === 'url' ? a.url : pageTitle(a.page_id));
			case 'page': return actionLabel(a.type) + ': ' + pageTitle(a.page_id);
			case 'block': return actionLabel(a.type) + ' (' + a.status + ')';
			case 'welcome': return actionLabel(a.type) + ' (' + a.mode + ', ' + a.frequency + ')';
			case 'maintenance': return actionLabel(a.type) + ' (503, Retry-After ' + a.retry_after + 's)';
			default: return actionLabel(a.type);
		}
	}
	function pageTitle(pid) {
		if (!pid) { return __('(none selected)', 'customgeoblock'); }
		var p = D.pages.filter(function (x) { return String(x[0]) === String(pid); })[0];
		return p ? p[1] + (p[2] !== 'publish' ? ' [' + p[2] + ']' : '') : '#' + pid;
	}

	/* ---------- list view ---------- */
	function renderList() {
		root.innerHTML = '';
		sortRules();
		var search = h('input', { type: 'search', placeholder: __('Search rules…', 'customgeoblock'), 'aria-label': __('Search rules', 'customgeoblock'), value: filter, oninput: function () { filter = search.value.toLowerCase(); renderItems(); } });
		var addSel = select([['', __('Add rule…', 'customgeoblock')]].concat(Object.keys(D.actions).map(function (k) { return [k, D.actions[k]]; })), '', function (v) { if (v) { openEditor(newRule(v)); } }, { 'aria-label': __('Add rule with action', 'customgeoblock') });
		root.appendChild(h('div', { class: 'cgb-toolbar' }, [addSel, search, h('a', { class: 'button', href: '#examples', text: __('Example library', 'customgeoblock') })]));
		var list = h('ol', { class: 'cgb-rules', 'aria-label': __('Rules in evaluation order', 'customgeoblock') });
		root.appendChild(list);
		function renderItems() {
			list.innerHTML = '';
			var shown = rules.filter(function (r) { return !filter || (r.name + ' ' + r.id + ' ' + r.action.type + ' ' + (r.tags || []).join(' ')).toLowerCase().indexOf(filter) !== -1; });
			if (!shown.length) { list.appendChild(h('li', { text: rules.length ? __('No rules match the search.', 'customgeoblock') : __('No rules yet. Add one above or start from the example library below.', 'customgeoblock') })); }
			shown.forEach(function (r) { list.appendChild(ruleItem(r)); });
		}
		renderItems();
	}

	function ruleItem(r) {
		var li = h('li', { class: 'cgb-rule' + (r.enabled ? '' : ' is-disabled'), draggable: 'true', 'data-id': r.id });
		var handle = h('button', { type: 'button', class: 'cgb-handle', 'aria-label': sprintf(__('Reorder %s (Alt+Arrow keys)', 'customgeoblock'), r.name), text: '⋮⋮' });
		handle.addEventListener('keydown', function (e) {
			if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(r.id, e.key === 'ArrowUp' ? -1 : 1); }
		});
		li.appendChild(handle);
		li.appendChild(h('div', {}, [
			h('button', { type: 'button', class: 'button-link', 'aria-label': __('Move up', 'customgeoblock'), text: '▲', onclick: function () { move(r.id, -1); } }),
			h('button', { type: 'button', class: 'button-link', 'aria-label': __('Move down', 'customgeoblock'), text: '▼', onclick: function () { move(r.id, 1); } }),
			h('small', { text: ' ' + r.priority })
		]));
		li.appendChild(h('div', {}, [
			h('strong', { text: r.name }), (r.tags || []).indexOf('example') !== -1 ? h('span', { class: 'cgb-badge cgb-badge--info', text: __('example', 'customgeoblock') }) : null,
			h('div', { class: 'cgb-summary', text: __('If', 'customgeoblock') + ' ' + condSummary(r.conditions) + ' → ' + actionSummary(r.action) })
		]));
		var toggle = h('button', { type: 'button', class: 'button', 'aria-pressed': r.enabled ? 'true' : 'false', text: r.enabled ? __('Enabled', 'customgeoblock') : __('Disabled', 'customgeoblock'), onclick: function () { setEnabled(r, !r.enabled); } });
		li.appendChild(h('div', { class: 'cgb-state' }, [toggle]));
		var del = h('button', { type: 'button', class: 'button-link button-link-delete', text: __('Delete', 'customgeoblock') });
		del.addEventListener('click', function () {
			if (del.getAttribute('data-armed')) { remove(r); return; }
			del.setAttribute('data-armed', '1'); del.textContent = __('Confirm delete', 'customgeoblock');
			setTimeout(function () { del.removeAttribute('data-armed'); del.textContent = __('Delete', 'customgeoblock'); }, 4000);
		});
		li.appendChild(h('div', { class: 'cgb-actions' }, [
			h('button', { type: 'button', class: 'button button-primary', text: __('Edit', 'customgeoblock'), onclick: function () { openEditor(JSON.parse(JSON.stringify(r))); } }),
			h('button', { type: 'button', class: 'button', text: __('Duplicate', 'customgeoblock'), onclick: function () { duplicate(r); } }),
			h('a', { class: 'button', href: D.simUrl + '&run=1', text: __('Simulate', 'customgeoblock') }),
			del
		]));
		li.addEventListener('dragstart', function (e) { li.classList.add('is-dragging'); e.dataTransfer.setData('text/plain', r.id); });
		li.addEventListener('dragend', function () { li.classList.remove('is-dragging'); });
		li.addEventListener('dragover', function (e) { e.preventDefault(); });
		li.addEventListener('drop', function (e) {
			e.preventDefault();
			var from = e.dataTransfer.getData('text/plain');
			if (from && from !== r.id) { reorderTo(from, r.id); }
		});
		return li;
	}

	function currentOrder() { sortRules(); return rules.map(function (r) { return r.id; }); }
	function saveOrder(ids, focusId) {
		api('/rules/reorder', { method: 'POST', data: { ids: ids } }).then(function (all) {
			rules = all; renderList(); announce(__('Order saved.', 'customgeoblock'));
			var el = root.querySelector('[data-id="' + focusId + '"] .cgb-handle'); if (el) { el.focus(); }
		}).catch(fail);
	}
	function move(rid, dir) {
		var ids = currentOrder(), i = ids.indexOf(rid), j = i + dir;
		if (j < 0 || j >= ids.length) { return; }
		ids.splice(i, 1); ids.splice(j, 0, rid);
		saveOrder(ids, rid);
	}
	function reorderTo(from, to) {
		var ids = currentOrder();
		ids.splice(ids.indexOf(from), 1);
		ids.splice(ids.indexOf(to), 0, from);
		saveOrder(ids, from);
	}
	function setEnabled(r, on) {
		api('/rules/' + encodeURIComponent(r.id) + '/' + (on ? 'enable' : 'disable'), { method: 'POST' }).then(function (res) {
			replaceRule(res.rule); renderList();
			announce(on ? __('Rule enabled.', 'customgeoblock') : __('Rule disabled.', 'customgeoblock'));
			showMessages([], res.warnings || []);
		}).catch(fail);
	}
	function duplicate(r) {
		api('/rules/' + encodeURIComponent(r.id) + '/duplicate', { method: 'POST' }).then(function (copy) { rules.push(copy); renderList(); announce(__('Rule duplicated (disabled).', 'customgeoblock')); }).catch(fail);
	}
	function remove(r) {
		api('/rules/' + encodeURIComponent(r.id), { method: 'DELETE' }).then(function () {
			rules = rules.filter(function (x) { return x.id !== r.id; }); renderList(); announce(__('Rule deleted.', 'customgeoblock'));
		}).catch(fail);
	}
	function replaceRule(rule) {
		var found = false;
		rules = rules.map(function (x) { if (x.id === rule.id) { found = true; return rule; } return x; });
		if (!found) { rules.push(rule); }
	}
	function fail(err) {
		showMessages([(err && err.message) || __('Request failed.', 'customgeoblock')], []);
	}
	var msgBox = h('div', { class: 'cgb-messages', role: 'status' });
	root.parentNode.insertBefore(msgBox, root);
	function showMessages(errors, warnings, ok) {
		msgBox.innerHTML = '';
		errors.forEach(function (m) { msgBox.appendChild(h('div', { class: 'notice notice-error inline' }, [h('p', { text: m })])); });
		warnings.forEach(function (m) { msgBox.appendChild(h('div', { class: 'notice notice-warning inline' }, [h('p', { text: m })])); });
		if (ok) { msgBox.appendChild(h('div', { class: 'notice notice-success inline' }, [h('p', { text: ok })])); }
	}

	/* ---------- editor ---------- */
	function emptyGroup(match) { return { type: 'group', match: match || 'all', negate: false, items: [] }; }
	function newRule(action) {
		var a = { type: action };
		var defaults = {
			redirect: { target: 'page', page_id: 0, url: '', status: 302, preserve_query: false, allow_non_get: false },
			block: { status: 403, page_id: 0, message: '', contact_url: '' },
			page: { page_id: 0 },
			welcome: { mode: 'interstitial', page_id: 0, frequency: 'session', days: 7, title: '', message: '', continue_label: '', show_selector: false },
			maintenance: { page_id: 0, title: '', message: '', retry_after: 3600, countdown: true, until: '' },
			notice: { style: 'banner', position: 'top', title: '', message: '', link_url: '', link_label: '', dismissible: true, dismiss_days: 30 }
		};
		Object.assign(a, defaults[action] || {});
		return { id: '', name: '', description: '', enabled: false, priority: 10, conditions: emptyGroup('all'), exceptions: emptyGroup('any'), scope: emptyGroup('all'), action: a, schedule: { start: '', end: '', timezone: '' }, unknown: 'no_match', respect_preferences: true, tags: [] };
	}

	function newCondition(fieldKey) {
		var def = D.conditions[fieldKey];
		var c = { type: 'condition', field: fieldKey, operator: def.operators[0], value: [], negate: false };
		if (def.value === 'classification') { c.value = ['detected']; }
		if (def.value === 'boolean') { c.value = [true]; }
		if (def.value === 'visitor_status') { c.value = ['first_time']; }
		if (def.value === 'languages' && fieldKey === 'language') { c.options = { scope: 'any', min_q: 0, mode: 'smart' }; }
		if (def.value === 'cookie') { c.options = { name: '', value: '' }; }
		if (def.value === 'time_range') { c.value = ['00:00', '23:59']; }
		if (def.value === 'date_range') { c.value = ['', '']; }
		return c;
	}

	var validateTimer = null;
	function scheduleValidate() {
		clearTimeout(validateTimer);
		validateTimer = setTimeout(function () {
			api('/rules/validate', { method: 'POST', data: editing }).then(function (res) { showMessages(res.errors, res.warnings); }).catch(function () {});
		}, 500);
	}
	function changed() { scheduleValidate(); }

	function openEditor(rule) {
		editing = rule;
		root.innerHTML = '';
		var isNew = !rule.id;
		var form = h('form', { class: 'cgb-editor', 'aria-label': __('Rule editor', 'customgeoblock'), onsubmit: function (e) { e.preventDefault(); save(); } });
		form.appendChild(h('h2', { text: isNew ? __('New rule', 'customgeoblock') : sprintf(__('Edit rule: %s', 'customgeoblock'), rule.name) }));

		var basics = h('fieldset', {}, [h('legend', { text: __('Rule', 'customgeoblock') })]);
		var name = h('input', { type: 'text', class: 'regular-text', value: rule.name, required: true, oninput: function () { rule.name = name.value; changed(); } });
		basics.appendChild(field(__('Name', 'customgeoblock'), name));
		var desc = h('textarea', { rows: 2, class: 'large-text', oninput: function () { rule.description = desc.value; } });
		desc.value = rule.description || '';
		basics.appendChild(field(__('Description', 'customgeoblock'), desc));
		var prio = h('input', { type: 'number', class: 'small-text', min: -1000, max: 1000, value: rule.priority, oninput: function () { rule.priority = parseInt(prio.value, 10) || 0; changed(); } });
		basics.appendChild(field(__('Priority', 'customgeoblock'), prio, __('Lower numbers run first.', 'customgeoblock')));
		var en = h('input', { type: 'checkbox', checked: rule.enabled, onchange: function () { rule.enabled = en.checked; changed(); } });
		basics.appendChild(h('label', { class: 'cgb-field' }, [en, ' ' + __('Enabled', 'customgeoblock')]));
		form.appendChild(basics);

		var cond = h('fieldset', {}, [h('legend', { text: __('When (conditions)', 'customgeoblock') })]);
		if (!D.hasGeo) { cond.appendChild(h('p', { class: 'cgb-warn', text: __('No geolocation source is configured: country, region, city and ASN are unknown for every visitor.', 'customgeoblock') })); }
		cond.appendChild(groupEditor(rule.conditions, 0, false));
		var unk = select([['no_match', __('Do not match (recommended)', 'customgeoblock')], ['match', __('Match', 'customgeoblock')]], rule.unknown, function (v) { rule.unknown = v; changed(); });
		cond.appendChild(field(__('When a value is unknown (e.g. no database, private IP)', 'customgeoblock'), unk));
		form.appendChild(cond);

		var exc = h('fieldset', {}, [h('legend', { text: __('Except when (exceptions)', 'customgeoblock') })]);
		exc.appendChild(h('p', { class: 'description', text: __('If the exceptions match, the rule does not apply.', 'customgeoblock') }));
		exc.appendChild(groupEditor(rule.exceptions, 0, false));
		form.appendChild(exc);

		var scope = h('fieldset', {}, [h('legend', { text: __('Where (pages and URLs)', 'customgeoblock') })]);
		scope.appendChild(h('p', { class: 'description', text: __('Empty = every front-end URL. Only request conditions are available here.', 'customgeoblock') }));
		scope.appendChild(groupEditor(rule.scope, 0, true));
		form.appendChild(scope);

		form.appendChild(actionEditor(rule));

		var sched = h('fieldset', {}, [h('legend', { text: __('Schedule (optional)', 'customgeoblock') })]);
		var s1 = h('input', { type: 'datetime-local', value: rule.schedule.start, onchange: function () { rule.schedule.start = s1.value; changed(); } });
		var s2 = h('input', { type: 'datetime-local', value: rule.schedule.end, onchange: function () { rule.schedule.end = s2.value; changed(); } });
		var tz = h('input', { type: 'text', class: 'regular-text', value: rule.schedule.timezone, placeholder: __('Site time zone', 'customgeoblock'), oninput: function () { rule.schedule.timezone = tz.value; changed(); } });
		sched.appendChild(field(__('Start', 'customgeoblock'), s1));
		sched.appendChild(field(__('End', 'customgeoblock'), s2));
		sched.appendChild(field(__('Time zone (e.g. Asia/Shanghai)', 'customgeoblock'), tz));
		form.appendChild(sched);

		var rp = h('input', { type: 'checkbox', checked: rule.respect_preferences, onchange: function () { rule.respect_preferences = rp.checked; } });
		form.appendChild(h('label', { class: 'cgb-field' }, [rp, ' ' + __('Respect the visitor’s language / region choice (content rules only)', 'customgeoblock')]));

		form.appendChild(h('p', {}, [
			h('button', { type: 'submit', class: 'button button-primary', text: __('Save rule', 'customgeoblock') }), ' ',
			h('button', { type: 'button', class: 'button', text: __('Back to list', 'customgeoblock'), onclick: function () { editing = null; showMessages([], []); renderList(); } })
		]));
		root.appendChild(form);
		name.focus();
		changed();
	}

	function save() {
		var isNew = !editing.id;
		var req = isNew ? api('/rules', { method: 'POST', data: editing }) : api('/rules/' + encodeURIComponent(editing.id), { method: 'PUT', data: editing });
		req.then(function (res) {
			replaceRule(res.rule);
			editing = null;
			renderList();
			var ok = res.errors && res.errors.length ? __('Saved, but the rule was left disabled because of the errors above.', 'customgeoblock') : __('Rule saved.', 'customgeoblock');
			showMessages(res.errors || [], res.warnings || [], ok);
			announce(ok);
		}).catch(fail);
	}

	/* ---------- condition groups ---------- */
	function groupEditor(group, depth, requestOnly) {
		var box = h('div', { class: 'cgb-group' + (group.negate ? ' is-not' : ''), role: 'group' });
		function rerender() { var n = groupEditor(group, depth, requestOnly); box.parentNode.replaceChild(n, box); changed(); }
		var head = h('div', { class: 'cgb-group-head' }, [
			select([['all', __('ALL of these (AND)', 'customgeoblock')], ['any', __('ANY of these (OR)', 'customgeoblock')]], group.match, function (v) { group.match = v; changed(); }, { 'aria-label': __('Group logic', 'customgeoblock') }),
			h('label', {}, [h('input', { type: 'checkbox', checked: group.negate, onchange: function (e) { group.negate = e.target.checked; box.classList.toggle('is-not', group.negate); changed(); } }), ' ' + __('NOT (invert group)', 'customgeoblock')])
		]);
		box.appendChild(head);
		group.items.forEach(function (item, i) {
			var removeBtn = h('button', { type: 'button', class: 'button-link button-link-delete', text: __('Remove', 'customgeoblock'), onclick: function () { group.items.splice(i, 1); rerender(); } });
			if (item.type === 'group') {
				var wrap = h('div', {}, [groupEditor(item, depth + 1, requestOnly), removeBtn]);
				box.appendChild(wrap);
			} else {
				box.appendChild(conditionEditor(item, removeBtn, requestOnly, rerender));
			}
		});
		var fields = Object.keys(D.conditions).filter(function (k) { return !requestOnly || D.conditions[k].group === 'request'; });
		var groups = {};
		fields.forEach(function (k) { var g = D.conditions[k].group; (groups[g] = groups[g] || []).push(k); });
		var add = h('select', { 'aria-label': __('Add condition', 'customgeoblock'), onchange: function () { if (add.value) { group.items.push(newCondition(add.value)); rerender(); } } });
		add.appendChild(h('option', { value: '', text: __('+ Add condition…', 'customgeoblock') }));
		var groupNames = { visitor: __('Visitor', 'customgeoblock'), network: __('Network', 'customgeoblock'), request: __('Request', 'customgeoblock'), user: __('User', 'customgeoblock'), time: __('Time', 'customgeoblock'), custom: __('Custom', 'customgeoblock') };
		Object.keys(groups).forEach(function (g) {
			var og = h('optgroup', { label: groupNames[g] || g });
			groups[g].forEach(function (k) { og.appendChild(h('option', { value: k, text: D.conditions[k].label })); });
			add.appendChild(og);
		});
		var foot = h('div', { class: 'cgb-group-head' }, [add]);
		if (depth < 3) {
			foot.appendChild(h('button', { type: 'button', class: 'button', text: __('+ Add nested group', 'customgeoblock'), onclick: function () { group.items.push(emptyGroup(group.match === 'all' ? 'any' : 'all')); rerender(); } }));
		}
		box.appendChild(foot);
		return box;
	}

	function conditionEditor(c, removeBtn, requestOnly, rerender) {
		var def = D.conditions[c.field] || { label: c.field, operators: [c.operator], value: 'tags' };
		var row = h('div', { class: 'cgb-cond' });
		var opLabels = { in: __('is one of', 'customgeoblock'), not_in: __('is not one of', 'customgeoblock'), matches: __('matches', 'customgeoblock'), not_matches: __('does not match', 'customgeoblock'), is: __('is', 'customgeoblock'), contains: __('contains', 'customgeoblock'), not_contains: __('does not contain', 'customgeoblock'), equals: __('equals', 'customgeoblock'), starts_with: __('starts with', 'customgeoblock'), wildcard: __('matches wildcard', 'customgeoblock'), regex: __('matches regex', 'customgeoblock'), exists: __('exists', 'customgeoblock'), not_exists: __('does not exist', 'customgeoblock'), between: __('is between', 'customgeoblock') };
		row.appendChild(h('label', {}, [h('input', { type: 'checkbox', checked: c.negate, 'aria-label': __('NOT', 'customgeoblock'), onchange: function (e) { c.negate = e.target.checked; changed(); } }), ' ' + __('NOT', 'customgeoblock')]));
		row.appendChild(h('strong', { text: def.label }));
		row.appendChild(select(def.operators.map(function (o) { return [o, opLabels[o] || o]; }), c.operator, function (v) { c.operator = v; changed(); }, { 'aria-label': __('Operator', 'customgeoblock') }));
		row.appendChild(valueEditor(c, def));
		if (def.value === 'languages' && c.field === 'language') {
			c.options = c.options || { scope: 'any', min_q: 0, mode: 'smart' };
			row.appendChild(select([['any', __('any preferred language', 'customgeoblock')], ['primary', __('primary language only', 'customgeoblock')]], c.options.scope, function (v) { c.options.scope = v; changed(); }, { 'aria-label': __('Language scope', 'customgeoblock') }));
			row.appendChild(select([['smart', __('smart match (zh-CN = zh-Hans)', 'customgeoblock')], ['exact', __('exact tag', 'customgeoblock')]], c.options.mode, function (v) { c.options.mode = v; changed(); }, { 'aria-label': __('Matching mode', 'customgeoblock') }));
			var q = h('input', { type: 'number', min: 0, max: 1, step: '0.1', class: 'small-text', value: c.options.min_q || 0, 'aria-label': __('Minimum quality (q)', 'customgeoblock'), oninput: function () { c.options.min_q = parseFloat(q.value) || 0; changed(); } });
			row.appendChild(h('label', {}, ['q ≥ ', q]));
		}
		if (def.needs === 'geo' && !D.hasGeo) { row.appendChild(h('small', { class: 'cgb-warn', text: __('needs a geolocation source', 'customgeoblock') })); }
		if (def.needs === 'network' && !D.hasNetwork) { row.appendChild(h('small', { class: 'cgb-warn', text: __('needs a VPN / proxy / Tor data source', 'customgeoblock') })); }
		row.appendChild(removeBtn);
		return row;
	}

	function multi(options, values, onchange, label) {
		var wrap = h('div', { class: 'cgb-ms' });
		var search = h('input', { type: 'search', class: 'cgb-ms-search', placeholder: __('Type to filter…', 'customgeoblock'), 'aria-label': label + ': ' + __('filter', 'customgeoblock') });
		var sel = h('select', { multiple: true, size: 6, 'aria-label': label });
		options.forEach(function (o) { sel.appendChild(h('option', { value: String(o[0]), selected: values.map(String).indexOf(String(o[0])) !== -1, text: o[1] })); });
		var chips = h('div', { class: 'cgb-ms-chips', 'aria-live': 'polite' });
		function sync() {
			chips.innerHTML = '';
			var vals = Array.prototype.map.call(sel.selectedOptions, function (o) {
				chips.appendChild(h('button', { type: 'button', class: 'cgb-chip', text: o.textContent + ' ×', 'aria-label': __('Remove', 'customgeoblock') + ' ' + o.textContent, onclick: function () { o.selected = false; sync(); } }));
				return o.value;
			});
			onchange(vals);
		}
		search.addEventListener('input', function () {
			var q = search.value.toLowerCase();
			Array.prototype.forEach.call(sel.options, function (o) { o.hidden = q && o.textContent.toLowerCase().indexOf(q) === -1 && o.value.toLowerCase() !== q; });
		});
		search.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				var first = Array.prototype.filter.call(sel.options, function (o) { return !o.hidden; })[0];
				if (first) { first.selected = true; search.value = ''; search.dispatchEvent(new Event('input')); sync(); }
			}
		});
		sel.addEventListener('change', sync);
		wrap.appendChild(search); wrap.appendChild(sel); wrap.appendChild(chips);
		chips.innerHTML = '';
		Array.prototype.forEach.call(sel.selectedOptions, function (o) {
			chips.appendChild(h('button', { type: 'button', class: 'cgb-chip', text: o.textContent + ' ×', onclick: function () { o.selected = false; sync(); } }));
		});
		return wrap;
	}
	function textList(values, onchange, placeholder, label) {
		var t = h('textarea', { rows: 2, class: 'cgb-values-text', placeholder: placeholder || __('One per line or comma-separated', 'customgeoblock'), 'aria-label': label });
		t.value = (values || []).join('\n');
		t.addEventListener('input', function () { onchange(t.value.split(/[\n,]+/).map(function (s) { return s.trim(); }).filter(Boolean)); });
		return t;
	}
	function objToOpts(o) { return Object.keys(o).map(function (k) { return [k, o[k]]; }); }

	function valueEditor(c, def) {
		var set = function (v) { c.value = v; changed(); };
		var label = def.label;
		switch (def.value) {
			case 'countries': return multi(objToOpts(D.countries), c.value, set, label);
			case 'continents': return multi(objToOpts(D.continents), c.value, set, label);
			case 'languages':
				var langOpts = D.languages.map(function (l) { return [l[0], l[1] + ' (' + l[0] + ')']; });
				return multi(langOpts, c.value, set, label);
			case 'roles': return multi(objToOpts(D.roles), c.value, set, label);
			case 'post_types': return multi(objToOpts(D.postTypes), c.value, set, label);
			case 'categories': return multi(objToOpts(D.categories), c.value, set, label);
			case 'pages': return multi(D.pages.map(function (p) { return [p[0], p[1] + (p[2] !== 'publish' ? ' [' + p[2] + ']' : '')]; }), c.value, set, label);
			case 'weekdays':
				var days = [[1, __('Monday', 'customgeoblock')], [2, __('Tuesday', 'customgeoblock')], [3, __('Wednesday', 'customgeoblock')], [4, __('Thursday', 'customgeoblock')], [5, __('Friday', 'customgeoblock')], [6, __('Saturday', 'customgeoblock')], [7, __('Sunday', 'customgeoblock')]];
				return multi(days, c.value, set, label);
			case 'classification':
				return select([['detected', __('detected', 'customgeoblock')], ['suspected', __('suspected', 'customgeoblock')], ['detected_or_suspected', __('detected or suspected', 'customgeoblock')], ['not_detected', __('not detected', 'customgeoblock')]], c.value[0], function (v) { set([v]); }, { 'aria-label': label });
			case 'boolean':
				return select([['true', __('yes', 'customgeoblock')], ['false', __('no', 'customgeoblock')]], String(c.value[0] !== false), function (v) { set([v === 'true']); }, { 'aria-label': label });
			case 'visitor_status':
				return select([['first_time', __('first-time visitor', 'customgeoblock')], ['returning', __('returning visitor', 'customgeoblock')]], c.value[0], function (v) { set([v]); }, { 'aria-label': label });
			case 'date_range':
			case 'time_range':
				var type = def.value === 'date_range' ? 'date' : 'time';
				var a = h('input', { type: type, value: c.value[0] || '', 'aria-label': label + ' ' + __('from', 'customgeoblock') });
				var b = h('input', { type: type, value: c.value[1] || '', 'aria-label': label + ' ' + __('to', 'customgeoblock') });
				var upd = function () { set([a.value, b.value]); };
				a.addEventListener('change', upd); b.addEventListener('change', upd);
				return h('span', {}, [a, ' – ', b]);
			case 'cookie':
				c.options = c.options || { name: '', value: '' };
				var n = h('input', { type: 'text', placeholder: __('cookie name', 'customgeoblock'), value: c.options.name, 'aria-label': __('Cookie name', 'customgeoblock'), oninput: function () { c.options.name = n.value; changed(); } });
				var v = h('input', { type: 'text', placeholder: __('value (optional)', 'customgeoblock'), value: c.options.value, 'aria-label': __('Cookie value', 'customgeoblock'), oninput: function () { c.options.value = v.value; changed(); } });
				return h('span', {}, [n, ' ', v]);
			case 'ips': return textList(c.value, set, '203.0.113.0/24\n2001:db8::/32', label);
			case 'numbers': return textList(c.value, set, 'AS4134, AS4837', label);
			case 'posts': return textList(c.value, set, __('Post IDs', 'customgeoblock'), label);
			default: return textList(c.value, set, def.placeholder, label);
		}
	}

	/* ---------- action ---------- */
	function pageSelect(a, label) {
		var opts = [[0, __('— Select a page —', 'customgeoblock')]].concat(D.pages.map(function (p) { return [p[0], p[1] + (p[2] !== 'publish' ? ' [' + p[2] + ']' : '')]; }));
		return field(label || __('Page', 'customgeoblock'), select(opts, a.page_id || 0, function (v) { a.page_id = parseInt(v, 10) || 0; changed(); }));
	}
	function textInput(a, key, label, type, help) {
		var i = h('input', { type: type || 'text', class: type === 'number' ? 'small-text' : 'regular-text', value: a[key] === undefined ? '' : a[key], oninput: function () { a[key] = type === 'number' ? (parseInt(i.value, 10) || 0) : i.value; changed(); } });
		return field(label, i, help);
	}
	function checkbox(a, key, label) {
		var i = h('input', { type: 'checkbox', checked: !!a[key], onchange: function () { a[key] = i.checked; changed(); } });
		return h('label', { class: 'cgb-field' }, [i, ' ' + label]);
	}
	function textarea(a, key, label) {
		var t = h('textarea', { rows: 3, class: 'large-text', oninput: function () { a[key] = t.value; changed(); } });
		t.value = a[key] || '';
		return field(label, t);
	}

	function actionEditor(rule) {
		var fs = h('fieldset', {}, [h('legend', { text: __('Then (action)', 'customgeoblock') })]);
		var body = h('div');
		var typeSel = select(objToOpts(D.actions), rule.action.type, function (v) {
			var keep = rule.action.page_id;
			rule.action = newRule(v).action;
			if (keep) { rule.action.page_id = keep; }
			renderBody(); changed();
		});
		fs.appendChild(field(__('Action', 'customgeoblock'), typeSel));
		fs.appendChild(body);
		function renderBody() {
			body.innerHTML = '';
			var a = rule.action;
			switch (a.type) {
				case 'allow':
					body.appendChild(h('p', { class: 'description', text: __('Stops evaluation: later rules do not apply to matching visitors. Global blocklists and restrictions still run first; use the IP allowlist to bypass those.', 'customgeoblock') }));
					break;
				case 'block':
					body.appendChild(field(__('HTTP status', 'customgeoblock'), select([[403, '403 Forbidden'], [451, '451 Unavailable For Legal Reasons']], a.status, function (v) { a.status = parseInt(v, 10); changed(); })));
					body.appendChild(pageSelect(a, __('Page to show (optional; built-in page otherwise)', 'customgeoblock')));
					body.appendChild(textarea(a, 'message', __('Message (built-in page)', 'customgeoblock')));
					body.appendChild(textInput(a, 'contact_url', __('Contact link', 'customgeoblock'), 'url'));
					break;
				case 'page':
					body.appendChild(h('p', { class: 'description', text: __('The visitor stays on the requested URL; the chosen page’s content is shown instead. Search engines keep indexing the original URL normally.', 'customgeoblock') }));
					body.appendChild(pageSelect(a));
					break;
				case 'redirect':
					body.appendChild(field(__('Destination', 'customgeoblock'), select([['page', __('A page on this site', 'customgeoblock')], ['url', __('A URL or path', 'customgeoblock')]], a.target, function (v) { a.target = v; renderBody(); changed(); })));
					if (a.target === 'page') { body.appendChild(pageSelect(a)); } else { body.appendChild(textInput(a, 'url', __('URL or path', 'customgeoblock'), 'text', __('e.g. /zh-cn/. External hosts must be allowed in Settings.', 'customgeoblock'))); }
					body.appendChild(field(__('Redirect type', 'customgeoblock'), select([[302, __('302 Found (temporary, recommended)', 'customgeoblock')], [307, __('307 Temporary', 'customgeoblock')], [301, __('301 Moved Permanently', 'customgeoblock')], [308, __('308 Permanent', 'customgeoblock')]], a.status, function (v) { a.status = parseInt(v, 10); changed(); }), __('Permanent redirects tell search engines to replace the original URL and are cached by browsers. Use them only if the original URL should disappear for everyone.', 'customgeoblock')));
					body.appendChild(checkbox(a, 'preserve_query', __('Keep the query string', 'customgeoblock')));
					body.appendChild(checkbox(a, 'allow_non_get', __('Also redirect POST and other non-GET requests (not recommended)', 'customgeoblock')));
					break;
				case 'welcome':
					body.appendChild(field(__('Display', 'customgeoblock'), select([['interstitial', __('Interstitial (built-in, with Continue button)', 'customgeoblock')], ['redirect', __('Redirect to welcome page, then return', 'customgeoblock')], ['replace', __('Show welcome page at the same URL', 'customgeoblock')]], a.mode, function (v) { a.mode = v; renderBody(); changed(); })));
					if (a.mode !== 'interstitial') { body.appendChild(pageSelect(a, __('Welcome page', 'customgeoblock'))); }
					else { body.appendChild(textInput(a, 'title', __('Title', 'customgeoblock'))); body.appendChild(textarea(a, 'message', __('Message', 'customgeoblock'))); body.appendChild(checkbox(a, 'show_selector', __('Show the language / region selector', 'customgeoblock'))); }
					body.appendChild(textInput(a, 'continue_label', __('Continue button label', 'customgeoblock')));
					body.appendChild(field(__('Show', 'customgeoblock'), select([['session', __('Once per browser session', 'customgeoblock')], ['once', __('Only once', 'customgeoblock')], ['days', __('Once every N days', 'customgeoblock')], ['every_visit', __('On every visit', 'customgeoblock')]], a.frequency, function (v) { a.frequency = v; renderBody(); changed(); })));
					if (a.frequency === 'days') { body.appendChild(textInput(a, 'days', __('Days', 'customgeoblock'), 'number')); }
					break;
				case 'maintenance':
					body.appendChild(h('p', { class: 'description', text: __('Responds with HTTP 503 and Retry-After. noindex is never added.', 'customgeoblock') }));
					body.appendChild(pageSelect(a, __('Maintenance page (optional; built-in page otherwise)', 'customgeoblock')));
					body.appendChild(textInput(a, 'title', __('Title', 'customgeoblock')));
					body.appendChild(textarea(a, 'message', __('Message', 'customgeoblock')));
					body.appendChild(textInput(a, 'retry_after', __('Retry-After (seconds)', 'customgeoblock'), 'number'));
					body.appendChild(textInput(a, 'until', __('Expected end (optional, sets Retry-After automatically)', 'customgeoblock'), 'datetime-local'));
					body.appendChild(checkbox(a, 'countdown', __('Show a countdown', 'customgeoblock')));
					break;
				case 'notice':
					body.appendChild(h('p', { class: 'description', text: __('Notices do not stop evaluation: a later rule can still redirect or show a page.', 'customgeoblock') }));
					body.appendChild(field(__('Style', 'customgeoblock'), select([['banner', __('Banner', 'customgeoblock')], ['modal', __('Popup (modal dialog)', 'customgeoblock')]], a.style, function (v) { a.style = v; changed(); })));
					body.appendChild(field(__('Position', 'customgeoblock'), select([['top', __('Top', 'customgeoblock')], ['bottom', __('Bottom', 'customgeoblock')]], a.position, function (v) { a.position = v; changed(); })));
					body.appendChild(textInput(a, 'title', __('Title', 'customgeoblock')));
					body.appendChild(textarea(a, 'message', __('Message', 'customgeoblock')));
					body.appendChild(textInput(a, 'link_url', __('Link URL', 'customgeoblock')));
					body.appendChild(textInput(a, 'link_label', __('Link text', 'customgeoblock')));
					body.appendChild(checkbox(a, 'dismissible', __('Visitors can dismiss it', 'customgeoblock')));
					body.appendChild(textInput(a, 'dismiss_days', __('Remember dismissal (days, 0 = session)', 'customgeoblock'), 'number'));
					break;
			}
		}
		renderBody();
		return fs;
	}

	/* ---------- start ---------- */
	renderList();
	if (D.editId) {
		var r = rules.filter(function (x) { return x.id === D.editId; })[0];
		if (r) { openEditor(JSON.parse(JSON.stringify(r))); }
	} else if (D.newAction && D.actions[D.newAction]) {
		openEditor(newRule(D.newAction));
	}
}());
