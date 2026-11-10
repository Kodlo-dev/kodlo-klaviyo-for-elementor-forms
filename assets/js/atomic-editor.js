(function (window) {
	'use strict';
	const common = window.kodloKlaviyoControls;
	const { editorControls: controls, editorEditingPanel: panel, editorProps: props, editorElements: elements, ui } = window.elementorV2;
	const { createElement: el, useState, useEffect, useRef, useId } = window.React;
	const stringUtil = props.stringPropTypeUtil;
	const stackStyle = { display: 'flex', flexDirection: 'column', gap: '12px', width: '100%', minWidth: 0 };
	const rowUtil = props.createPropUtils('soekl-property', window.elementorV2.schema.z.object({
		property: stringUtil.schema.nullable().optional(),
		field: stringUtil.schema.nullable().optional(),
		kind: stringUtil.schema.nullable().optional(),
	}));
	const Select = controls.createControl(({ options, ariaLabel, required = false, invalid = false, describedBy }) => {
		const { value, setValue, disabled } = controls.useBoundProp(stringUtil);
		const error = !disabled && (invalid || (required && !value));
		return el(controls.ControlActions, null, el(ui.Select, {
			value: value ?? '', onChange: (event) => setValue(event.target.value || null),
			disabled, displayEmpty: true, fullWidth: true, size: 'tiny',
			required, error,
			inputProps: { 'aria-label': ariaLabel, 'aria-required': required || undefined, 'aria-invalid': error || undefined, 'aria-describedby': describedBy },
			SelectDisplayProps: { 'aria-required': required || undefined, 'aria-invalid': error || undefined, 'aria-describedby': describedBy },
		}, ...options.map(({ value, label }) => el(ui.MenuItem, { key: value, value, disabled: required && value === '' }, label))));
	});
	function useFields() {
		const selected = elements.useSelectedElement();
		const id = selected?.element?.id;
		const [fields, setFields] = useState([]);
		useEffect(() => {
			const model = id ? window.elementor?.getContainer(id)?.model : null;
			let subscriptions = [];
			let timer;
			const clear = () => { subscriptions.forEach((target) => target.off('change add remove reset', schedule)); subscriptions = []; };
			const watch = (node) => {
				for (const target of [node, node.get('settings'), node.get('elements')]) {
					if (target?.on) { target.on('change add remove reset', schedule); subscriptions.push(target); }
				}
				node.get('elements')?.each(watch);
			};
			const refresh = () => {
				clear();
				setFields(common.atomicFields(model?.toJSON()?.elements || []));
				if (model) watch(model);
			};
			function schedule() { clearTimeout(timer); timer = setTimeout(refresh, 0); }
			refresh();
			return () => { clearTimeout(timer); clear(); };
		}, [id]);
		return fields;
	}
	const Field = controls.createControl(({ role = 'profile', ariaLabel, required = false }) => {
		const { value } = controls.useBoundProp(stringUtil);
		const fields = useFields();
		const warningId = useId();
		required = required || role === 'email' || role === 'consent';
		const warning = common.fieldWarning(fields, role, value) || (required && !value ? common.t('This field is required.') : '');
		return el('div', { style: { width: '100%' } },
			el(Select, { options: common.fieldOptions(fields, role, value), required, invalid: Boolean(warning), describedBy: warning ? warningId : undefined, ariaLabel: ariaLabel || (role === 'consent' ? common.t('Email consent checkbox') : common.t('Form field')) }),
			warning ? el('p', { id: warningId, role: 'status', style: { marginTop: '8px' } }, warning) : null);
	});
	const ProfileFields = controls.createControl(({ options = [] }) => {
		const { disabled } = controls.useBoundProp(props.stringArrayPropTypeUtil);
		const { settings = {}, element, elementType } = panel.useElement();
		const pickerRef = useRef(null);
		const selected = common.selectedProfileFields(settings, options);
		const available = options.filter(({ value }) => !selected.includes(value));
		const updateSettings = (changes) => elements.updateElementSettings({ id: element.id, props: changes, withHistory: true });
		const saveSelection = (names, changes = {}) => updateSettings({
			soekl_profile_fields: props.stringArrayPropTypeUtil.create(names.map((name) => stringUtil.create(name))),
			...changes,
		});
		const remove = (name) => {
			saveSelection(selected.filter((value) => value !== name), { [`soekl_${name}`]: stringUtil.create('') });
			pickerRef.current?.focus();
		};
		const updateField = (values, options, meta) => saveSelection(selected, { [meta.bind]: values[meta.bind] });
		return el('div', { className: 'kodlo-klaviyo-profile-fields', style: stackStyle },
			el(ui.Select, {
				value: '', displayEmpty: true, fullWidth: true, size: 'tiny', inputRef: pickerRef,
				inputProps: { 'aria-label': common.t('Add profile field') }, disabled: disabled || !available.length,
				onChange: (event) => { if (available.some(({ value }) => value === event.target.value)) saveSelection([...selected, event.target.value]); },
			}, el(ui.MenuItem, { value: '', disabled: true }, available.length ? common.t('Add profile field…') : common.t('All profile fields added')),
				...available.map(({ value, label }) => el(ui.MenuItem, { key: value, value }, label))),
			el(controls.PropProvider, { propType: { kind: 'object', shape: elementType.propsSchema }, value: settings, setValue: updateField, isDisabled: () => disabled },
				...selected.map((name) => {
					const label = options.find(({ value }) => value === name).label;
					return el('div', { key: name, style: { ...stackStyle, gap: '6px' } },
						el('div', { style: { display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '8px' } },
							el('span', null, label),
							el(ui.Button, { size: 'small', disabled, onClick: () => remove(name), 'aria-label': `${common.t('Remove profile field')}: ${label}` }, common.t('Remove'))),
						el(controls.PropKeyProvider, { bind: `soekl_${name}` }, el(Field, { ariaLabel: label })));
				})));
	});
	const buttonStyle = { font: 'inherit', color: 'inherit', background: 'transparent', border: '1px solid #777', borderRadius: '3px', padding: '5px 8px', cursor: 'pointer' };
	const List = controls.createControl(() => {
		const { value } = controls.useBoundProp(stringUtil);
		const statusId = useId();
		const postId = common.documentId();
		const store = common.listStore(postId);
		const [state, setState] = useState(store.get());
		useEffect(() => {
			const unsubscribe = store.subscribe(setState);
			if (!store.get().loaded) store.load(true);
			return unsubscribe;
		}, [store]);
		return el('div', { style: { width: '100%' } },
			el(Select, { options: common.listOptions(state, value), required: true, describedBy: statusId, ariaLabel: common.t('Klaviyo list') }),
			el('div', { style: { display: 'flex', gap: '6px', marginTop: '8px', flexWrap: 'wrap' } },
				el('button', { type: 'button', disabled: state.loading, onClick: () => store.load(true), style: buttonStyle }, common.t('Refresh lists')),
				state.cursor ? el('button', { type: 'button', disabled: state.loading, onClick: () => store.load(), style: buttonStyle }, common.t('Load more')) : null),
			el('p', { id: statusId, role: 'status', 'aria-live': 'polite', style: { marginTop: '10px' } }, state.error || (state.loading ? common.t('Loading lists…') : (state.loaded && !state.lists.length ? common.t('No lists found.') : (!value ? common.t('Select a list. An empty selection prevents delivery.') : '')))));
	});
	const PropertyName = controls.createControl(({ ariaLabel }) => {
		const { value, setValue, disabled } = controls.useBoundProp(stringUtil);
		const id = useId();
		const empty = !String(value ?? '').trim();
		return el(controls.ControlActions, null, el(ui.TextField, {
			id, value: value ?? '', onChange: (event) => setValue(event.target.value), disabled,
			size: 'tiny', fullWidth: true, required: true, error: !disabled && empty,
			helperText: empty ? common.t('This field is required.') : undefined,
			inputProps: { 'aria-label': ariaLabel, 'aria-required': true },
		}));
	});
	const Property = controls.createControl(() => {
		const bound = controls.useBoundProp(rowUtil);
		const types = [ ['text', 'Text'], ['number', 'Number'], ['boolean', 'Boolean'], ['list', 'List of values'], ['date', 'Date (YYYY-MM-DD)'] ].map(([value, label]) => ({ value, label: common.t(label) }));
		const item = (key, label, Component, componentProps = {}) => el('div', { key, style: { width: '100%', minWidth: 0 } },
			el('div', { style: { marginBottom: '4px' } }, label + ' *'),
			el(controls.PropKeyProvider, { bind: key }, el(Component, { ...componentProps, required: true, ariaLabel: label })));
		return el(controls.PropProvider, { ...bound, value: bound.value || {} },
			el('div', { className: 'kodlo-klaviyo-property', style: stackStyle },
				item('property', common.t('Klaviyo property'), PropertyName),
				item('field', common.t('Form field'), Field),
				item('kind', common.t('Value type'), Select, { options: types })));
	});
	panel.controlsRegistry.register('soekl-field', Field, 'full', stringUtil);
	panel.controlsRegistry.register('soekl-required-select', Select, 'full', stringUtil);
	panel.controlsRegistry.register('soekl-list', List, 'full', stringUtil);
	panel.controlsRegistry.register('soekl-profile-fields', ProfileFields, 'full', props.stringArrayPropTypeUtil);
	panel.controlsRegistry.register('soekl-property', Property, 'full', rowUtil);
})(window);
