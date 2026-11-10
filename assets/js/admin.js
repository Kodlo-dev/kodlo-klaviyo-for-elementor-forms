(function ($) {
	'use strict';
	const t = (text) => wp.i18n.__(text, 'kodlo-klaviyo-for-elementor-forms');
	$(document).on('click', '#soekl-check-connection', function () {
		const button = $(this);
		const status = $('#soekl-connection-status');
		button.prop('disabled', true).addClass('loading').removeClass('success error').attr('aria-busy', 'true');
		status.text(t('Checking connection…'));
		$.post(kodloKlaviyoAdmin.url, {
			action: 'soekl_connection', nonce: kodloKlaviyoAdmin.nonce,
			key: $('#soekl_private_api_key').val() || '',
		}).done((response) => {
			button.addClass(response.success ? 'success' : 'error');
			status.text(response.data?.message || t('Could not check the connection.'));
		}).fail((xhr) => {
			button.addClass('error');
			status.text(xhr.responseJSON?.data?.message || t('Could not check the connection. Reload the settings page and try again.'));
		}).always(() => button.prop('disabled', false).removeClass('loading').removeAttr('aria-busy'));
	});
})(jQuery);
