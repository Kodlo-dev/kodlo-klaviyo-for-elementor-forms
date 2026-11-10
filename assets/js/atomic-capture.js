(function () {
	'use strict';
	// Capture at the document level so dynamically rendered forms and popups are included.
	document.addEventListener('submit', function (event) {
		const form = event.target;
		if (!(form instanceof HTMLFormElement) || !form.matches('[data-element_type="e-form"]')) return;
		const values = Object.create(null);
		for (const field of form.querySelectorAll('input[data-interaction-id], textarea[data-interaction-id], select[data-interaction-id]')) {
			const id = field.dataset.interactionId;
			if (id === 'soekl_values' || field.disabled || ['file', 'password', 'submit', 'button'].includes(field.type)) continue;
			if (field.type === 'checkbox' || field.type === 'radio') values[id] = field.checked ? field.value : '';
			else if (field.tagName === 'SELECT' && field.multiple) values[id] = Array.from(field.selectedOptions, (option) => option.value);
			else values[id] = field.value;
		}
		let snapshot = form.querySelector('input[data-interaction-id="soekl_values"]');
		if (!snapshot) {
			snapshot = document.createElement('input');
			snapshot.type = 'hidden';
			snapshot.name = 'soekl_values';
			snapshot.dataset.interactionId = 'soekl_values';
			form.appendChild(snapshot);
		}
		snapshot.value = JSON.stringify(values);
	}, true);
})();
