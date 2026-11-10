(function (window, $) {
	'use strict';
	const common = window.kodloKlaviyoControls;
	function register() {
		const Base = elementor.modules.controls.BaseData;
		const Field = Base.extend({
			onReady() {
				this.soeklSettings = elementor.getPanelView()?.getCurrentPageView()?.model?.get('settings') || this.elementSettingsModel;
				const fields = this.soeklSettings?.get('form_fields');
				if (this.soeklFields) this.stopListening(this.soeklFields);
				this.soeklFields = fields;
				if (fields?.on) this.listenTo(fields, 'add remove reset change', this.soeklRefresh);
				const event = `change:${this.model.get('name')}`;
				this.stopListening(this.elementSettingsModel, event, this.soeklRefresh);
				this.listenTo(this.elementSettingsModel, event, this.soeklRefresh);
				this.soeklRefresh();
			},
			soeklRefresh() {
				const selected = this.getControlValue() || '';
				const fields = common.classicFields(this.soeklSettings);
				const role = this.model.get('soekl_role');
				const options = common.fieldOptions(fields, role, selected);
				setOptions(this.$('select[data-setting]'), options, selected);
				this.$('.kodlo-klaviyo-field-warning').remove();
				const required = Boolean(this.model.get('soekl_required')) || role === 'email' || role === 'consent';
				const warning = common.fieldWarning(fields, role, selected) || (required && !selected ? common.t('This field is required.') : '');
				markRequired(this, required, warning);
			},
		});
		const Required = Base.extend({
			onReady() {
				const event = `change:${this.model.get('name')}`;
				this.stopListening(this.elementSettingsModel, event, this.soeklValidate);
				this.listenTo(this.elementSettingsModel, event, this.soeklValidate);
				this.soeklValidate();
			},
			soeklValidate() {
				markRequired(this, true, String(this.getControlValue() ?? '').trim() ? '' : common.t('This field is required.'));
			},
		});
		const List = Base.extend({
			onReady() {
				this.soeklUnsubscribe?.();
				this.$('.soekl-list-tools').remove();
				const tools = $('<div>', { class: 'soekl-list-tools' }).css({ marginTop: '8px' });
				const refresh = $('<button>', { type: 'button', class: 'elementor-button', text: common.t('Refresh lists') });
				const more = $('<button>', { type: 'button', class: 'elementor-button', text: common.t('Load more') }).css({ marginInlineStart: '4px' });
				const status = $('<p>', { role: 'status', 'aria-live': 'polite' }).css({ marginTop: '6px' });
				tools.append(refresh, more, status).appendTo(this.$el);
				const store = common.listStore(common.documentId());
				refresh.on('click', () => store.load(true));
				more.on('click', () => store.load());
				this.soeklUnsubscribe = store.subscribe((state) => {
					const selected = this.getControlValue() || '';
					setOptions(this.$('select[data-setting]'), common.listOptions(state, selected), selected);
					refresh.prop('disabled', state.loading);
					more.prop('disabled', state.loading).toggle(Boolean(state.cursor));
					status.text(state.error || (state.loading ? common.t('Loading lists…') : (state.loaded && !state.lists.length ? common.t('No lists found.') : '')));
				});
				if (!store.get().loaded) store.load(true);
				Required.prototype.onReady.call(this);
			},
			soeklValidate: Required.prototype.soeklValidate,
			onBeforeDestroy() { this.soeklUnsubscribe?.(); },
		});
		elementor.addControlView('soekl_field', Field);
		elementor.addControlView('soekl_list', List);
		elementor.addControlView('soekl_required_select', Required);
		elementor.addControlView('soekl_required_text', Required);
	}
	function markRequired(view, required, warning) {
		const input = view.$('select[data-setting], input[data-setting]');
		const warningId = `kodlo-klaviyo-required-${view.cid}`;
		input.prop('required', required).attr('aria-required', required ? 'true' : null).attr('aria-invalid', warning ? 'true' : null);
		const descriptions = (input.attr('aria-describedby') || '').split(/\s+/).filter((id) => id && id !== warningId);
		if (warning) descriptions.push(warningId);
		input.attr('aria-describedby', descriptions.length ? descriptions.join(' ') : null);
		input.each((index, element) => element.setCustomValidity(warning));
		view.$('.kodlo-klaviyo-field-warning').remove();
		if (warning) $('<p>', { id: warningId, class: 'kodlo-klaviyo-field-warning', role: 'status', text: warning }).css({ marginTop: '8px' }).appendTo(view.$el);
	}
	function setOptions(select, options, selected) {
		select.empty();
		options.forEach((option) => $('<option>', { value: option.value, text: option.label }).appendTo(select));
		select.val(selected);
	}
	if (window.elementor?.modules?.controls?.BaseData) register();
	else $(window).one('elementor:init', register);
})(window, jQuery);
