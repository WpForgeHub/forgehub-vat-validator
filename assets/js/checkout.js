(function ($) {
	'use strict';

	if (typeof wpfhVatPro === 'undefined') {
		return;
	}

	var timer = null;
	var lastChecked = '';

	function getStatusEl($field) {
		var $row = $field.closest('.form-row');
		var $el = $row.find('.wpfh-vat-status');
		if (!$el.length) {
			$el = $('<div class="wpfh-vat-status" aria-live="polite"></div>');
			$row.append($el);
		}
		return $el;
	}

	function validateVat() {
		var $field = $('#billing_wpfh_vat_number');
		if (!$field.length) {
			return;
		}
		var vat = ($field.val() || '').trim();
		var country = ($('#billing_country').val() || '').trim();
		var $status = getStatusEl($field);

		if (!vat) {
			$status.removeClass('is-visible is-loading is-valid is-invalid').text('');
			if (lastChecked !== '') {
				lastChecked = '';
				$(document.body).trigger('update_checkout');
			}
			return;
		}

		var key = country + ':' + vat;
		if (key === lastChecked) {
			return;
		}
		lastChecked = key;

		$status
			.removeClass('is-valid is-invalid')
			.addClass('is-visible is-loading')
			.text(wpfhVatPro.i18n.checking);

		$.post(wpfhVatPro.ajaxUrl, {
			action: 'wpfh_vat_validate',
			nonce: wpfhVatPro.nonce,
			vat_number: vat,
			billing_country: country
		})
			.done(function (resp) {
				if (!resp || !resp.success || !resp.data || !resp.data.result) {
					$status.removeClass('is-loading is-valid').addClass('is-visible is-invalid').text(wpfhVatPro.i18n.error);
					return;
				}
				var res = resp.data.result;
				var exempt = !!resp.data.exempt;

				if (res.unavailable) {
					$status.removeClass('is-loading is-valid').addClass('is-visible is-invalid').text(wpfhVatPro.i18n.error);
				} else if (res.valid) {
					var text = wpfhVatPro.i18n.valid;
					if (res.company) {
						text += ' (' + res.company + ')';
					}
					if (exempt) {
						text += ' — ' + wpfhVatPro.i18n.exempt;
					}
					$status.removeClass('is-loading is-invalid').addClass('is-visible is-valid').text(text);
				} else {
					$status.removeClass('is-loading is-valid').addClass('is-visible is-invalid').text(res.message || wpfhVatPro.i18n.invalid);
				}

				$(document.body).trigger('update_checkout');
			})
			.fail(function () {
				$status.removeClass('is-loading is-valid').addClass('is-visible is-invalid').text(wpfhVatPro.i18n.error);
			});
	}

	$(document.body).on('blur change', '#billing_wpfh_vat_number', function () {
		clearTimeout(timer);
		timer = setTimeout(validateVat, 200);
	});

	$(document.body).on('change', '#billing_country', function () {
		lastChecked = '';
		if ($('#billing_wpfh_vat_number').val()) {
			validateVat();
		}
	});
})(jQuery);
