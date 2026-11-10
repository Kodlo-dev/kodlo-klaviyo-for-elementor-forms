(function (window, $) {
	'use strict';
	const t = (text) => wp.i18n.__(text, 'kodlo-klaviyo-for-elementor-forms');
	const allowed = new Set(['text', 'textarea', 'email', 'tel', 'url', 'number', 'date', 'time', 'hidden', 'select', 'radio', 'checkbox', 'acceptance']);
	const stores = new Map();
	const unwrap = (value) => {
		if (!value || typeof value !== 'object') return value;
		if (Object.hasOwn(value, '$$type')) return value.disabled ? null : unwrap(value.value);
		if (Array.isArray(value)) return value.map(unwrap);
		return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, unwrap(item)]));
	};
	const documentId = () => Number(window.elementor?.documents?.getCurrent()?.id || window.elementor?.config?.document?.id || window.elementor?.config?.post_id || 0);
	function classicFields(settings) {
		const rows = settings?.get ? settings.get('form_fields') : settings?.form_fields;
		const fields = rows?.toJSON ? rows.toJSON() : (Array.isArray(rows) ? rows : []);
		return fields.map((field, index) => ({
			value: field.custom_id || '', type: field.field_type,
			label: (field.field_label || `${t('Field')} ${index + 1}`) + ` [${field.custom_id || '?'}]`,
			consent: field.field_type === 'acceptance' || (field.field_type === 'checkbox' && String(field.field_options || '').trim().split(/\r\n|\r|\n/).filter(Boolean).length === 1),
		}));
	}
	function atomicFields(nodes) {
		const types = { 'e-form-input': 'text', 'e-form-textarea': 'textarea', 'e-form-checkbox': 'checkbox', 'e-form-radio-button': 'radio', 'e-form-select': 'select', 'e-form-date-picker': 'date', 'e-form-time-picker': 'time' };
		const fields = [];
		const groups = new Map();
		function collect(children) {
			for (const node of children || []) {
				if (node.elType === 'e-form') continue;
				if (types[node.widgetType]) {
					const settings = unwrap(node.settings || {});
					const type = node.widgetType === 'e-form-input' ? (settings.type || 'text') : types[node.widgetType];
					const cssid = typeof settings._cssid === 'string' ? settings._cssid : '';
					const name = typeof settings.name === 'string' ? settings.name : '';
					const field = { value: cssid ? `css:${cssid}` : `element:${node.id}`, type,
						label: `${cssid || name || settings.placeholder || type} [${node.id}]`, consent: type === 'checkbox' };
					fields.push(field);
					if (name && ['checkbox', 'radio'].includes(type)) {
						const key = `group:${type}:${name}`;
						if (!groups.has(key)) groups.set(key, []);
						groups.get(key).push(field);
					}
				}
				collect(node.elements);
			}
		}
		collect(nodes);
		for (const [key, group] of groups) {
			if (group.length < 2 && group[0].type !== 'radio') continue;
			group.forEach((field) => { field.consent = false; });
			fields.push({ value: key, type: group[0].type, label: `${t('Group')}: ${key.split(':').slice(2).join(':')}`, consent: false });
		}
		return fields;
	}
	function fieldOptions(fields, role, selected) {
		const options = [{ value: '', label: t('— Select a field —') }];
		const counts = new Map();
		fields.forEach((field) => counts.set(field.value, (counts.get(field.value) || 0) + 1));
		fields.filter((field) => field.value && counts.get(field.value) === 1 && allowed.has(field.type)
			&& (role !== 'email' || field.type === 'email') && (role !== 'consent' || field.consent))
			.forEach(({ value, label }) => options.push({ value, label }));
		if (selected && !options.some((option) => option.value === selected)) {
			options.push({ value: selected, label: `${t('Unavailable field — reselect')}: ${selected}` });
		}
		return options;
	}
	function fieldWarning(fields, role, selected) {
		if (!selected && role === 'consent') return t('Select a consent checkbox, or set Email consent source to Newsletter form submission. An empty selection prevents delivery.');
		if (!selected && role === 'email') return t('Select the email field. An empty selection prevents delivery.');
		if (selected && !fieldOptions(fields, role, '').some((option) => option.value === selected)) return t('This field is unavailable or incompatible. Select another field before publishing.');
		return '';
	}
	function listOptions(state, selected) {
		const options = [{ value: '', label: t('— Select a list —') }, ...state.lists.map((list) => ({ value: `${list.id}|${state.connection}`, label: list.name }))];
		if (selected && !options.some((option) => option.value === selected)) {
			const [id, connection] = selected.split('|');
			options.push({ value: selected, label: `${state.connection && connection !== state.connection ? t('Connection changed — reselect') : t('Saved list')}: ${id}` });
		}
		return options;
	}
	function selectedProfileFields(settings, options) {
		const saved = unwrap(settings.soekl_profile_fields);
		const selected = Array.isArray(saved) ? saved : [];
		// Existing forms keep their flat mappings; opening the panel never rewrites them.
		return options.filter(({ value }) => selected.includes(value) || Boolean(unwrap(settings[`soekl_${value}`]))).map(({ value }) => value);
	}
	function listStore(postId) {
		if (stores.has(postId)) return stores.get(postId);
		let state = { lists: [], cursor: '', connection: '', loading: false, loaded: false, error: '' };
		const listeners = new Set();
		const emit = (changes) => { state = { ...state, ...changes }; listeners.forEach((listener) => listener(state)); };
		const store = {
			get: () => state,
			subscribe(listener) { listeners.add(listener); listener(state); return () => listeners.delete(listener); },
			load(reset = false) {
				if (state.loading) return;
				if (!postId) { emit({ error: t('Save this Elementor document before loading lists.') }); return; }
				const cursor = reset ? '' : state.cursor;
				emit({ loading: true, error: '' });
				$.post(kodloKlaviyoEditor.url, { action: 'soekl_lists', nonce: kodloKlaviyoEditor.nonce, post_id: postId, cursor })
					.done((response) => {
						if (!response.success || !Array.isArray(response.data?.lists)) { emit({ error: response.data?.message || t('Could not load lists.') }); return; }
						const data = response.data;
						if (cursor && data.connection !== state.connection) { emit({ error: t('Connection changed. Refresh the lists.') }); return; }
						const lists = new Map((reset ? [] : state.lists).map((list) => [list.id, list]));
						data.lists.forEach((list) => lists.set(list.id, list));
						emit({ lists: Array.from(lists.values()), cursor: data.cursor, connection: data.connection, loaded: true });
					}).fail((xhr) => emit({ error: xhr.responseJSON?.data?.message || t('Could not load lists. Reload the editor and try again.') }))
					.always(() => emit({ loading: false }));
			},
		};
		stores.set(postId, store);
		return store;
	}
	window.kodloKlaviyoControls = { t, unwrap, documentId, classicFields, atomicFields, fieldOptions, fieldWarning, listOptions, listStore, selectedProfileFields };
})(window, jQuery);
