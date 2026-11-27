(function () {
	'use strict';

	if (typeof wpfhVatAdmin === 'undefined') {
		return;
	}

	var btn = document.getElementById('wpfh-vat-test-btn');
	var input = document.getElementById('wpfh-vat-test-input');
	var out = document.getElementById('wpfh-vat-test-result');

	if (!btn || !input || !out) {
		return;
	}

	btn.addEventListener('click', function () {
		var vat = (input.value || '').trim();
		if (!vat) {
			out.textContent = wpfhVatAdmin.i18n.empty;
			return;
		}

		btn.disabled = true;
		out.textContent = wpfhVatAdmin.i18n.checking;

		var body = new URLSearchParams();
		body.append('action', 'wpfh_vat_admin_test');
		body.append('nonce', wpfhVatAdmin.nonce);
		body.append('vat_number', vat);

		fetch(wpfhVatAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) {
				return r.json();
			})
			.then(function (resp) {
				btn.disabled = false;
				out.textContent = '';
				if (!resp || !resp.success || !resp.data) {
					out.textContent = (resp && resp.data && resp.data.message) ? resp.data.message : 'Validation failed.';
					return;
				}
				var d = resp.data;
				var pill = document.createElement('span');
				pill.className = 'wpfh-vat-pill ' + (d.valid ? 'is-valid' : 'is-invalid');
				pill.textContent = d.valid ? 'VALID (' + (d.source || 'vies').toUpperCase() + ')' : 'INVALID';
				out.appendChild(pill);

				var detail = document.createElement('span');
				detail.style.marginLeft = '8px';
				var parts = [];
				if (d.company) {
					parts.push(d.company);
				}
				if (d.message) {
					parts.push(d.message);
				}
				detail.textContent = parts.join(' — ');
				out.appendChild(detail);
			})
			.catch(function () {
				btn.disabled = false;
				out.textContent = 'Network error while querying EU VIES.';
			});
	});
})();
