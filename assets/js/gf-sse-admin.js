(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var copyBtn = e.target.closest('.gf-sse-copy-btn');
		if (copyBtn) {
			var text = copyBtn.getAttribute('data-copy') || '';
			if (navigator.clipboard && text) {
				navigator.clipboard.writeText(text).then(function () {
					var prev = copyBtn.textContent;
					copyBtn.textContent = 'Copied!';
					setTimeout(function () { copyBtn.textContent = prev; }, 1500);
				});
			}
			return;
		}

		if (e.target && e.target.id === 'gf-sse-select-all-match') {
			document.querySelectorAll('#gf-sse-match-fields input[type="checkbox"]').forEach(function (cb) { cb.checked = true; });
		}
		if (e.target && e.target.id === 'gf-sse-clear-all-match') {
			document.querySelectorAll('#gf-sse-match-fields input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
		}
		if (e.target && e.target.id === 'gf-sse-select-all-editable') {
			document.querySelectorAll('#gf-sse-editable-fields input[type="checkbox"]').forEach(function (cb) { cb.checked = true; });
		}
		if (e.target && e.target.id === 'gf-sse-clear-all-editable') {
			document.querySelectorAll('#gf-sse-editable-fields input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
		}
	});

	var formSelect = document.getElementById('gf_sse_form_id');
	if (!formSelect) return;

	formSelect.addEventListener('change', function () {
		var formId = formSelect.value;
		var matchBox = document.getElementById('gf-sse-match-fields');
		var editBox = document.getElementById('gf-sse-editable-fields');
		var notifBox = document.getElementById('gf-sse-notifications');
		var pdfSelect = document.getElementById('gf_sse_pdf_id');

		if (!formId) {
			matchBox.innerHTML = '<em>Select a Gravity Form above to load fields.</em>';
			editBox.innerHTML = '<em>Select a Gravity Form above to load fields.</em>';
			notifBox.innerHTML = '<em>Select a Gravity Form above.</em>';
			pdfSelect.innerHTML = '<option value="">— None —</option>';
			return;
		}

		matchBox.innerHTML = '<em>Loading form fields...</em>';
		editBox.innerHTML = '<em>Loading form fields...</em>';
		notifBox.innerHTML = '<em>Loading notifications...</em>';

		var body = new URLSearchParams();
		body.append('action', 'gf_sse_get_form_meta');
		body.append('nonce', gfSseAdmin.nonce);
		body.append('form_id', formId);

		fetch(gfSseAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (!res || !res.success) return;
				var data = res.data;

				renderCheckboxes(matchBox, data.fields, 'match_field_ids[]', []);
				renderCheckboxes(editBox, data.fields, 'editable_field_ids[]', []);
				renderNotifications(notifBox, data.notifications);

				pdfSelect.innerHTML = '<option value="">— None —</option>';
				(data.pdfs || []).forEach(function (p) {
					var opt = document.createElement('option');
					opt.value = p.id;
					opt.textContent = p.name + (p.active ? '' : ' (Inactive)');
					pdfSelect.appendChild(opt);
				});
			});
	});

	function renderCheckboxes(container, fields, name, selected) {
		container.innerHTML = '';
		if (!fields || !fields.length) {
			container.innerHTML = '<em>No fields found.</em>';
			return;
		}
		fields.forEach(function (f) {
			var label = document.createElement('label');
			label.className = 'gf-sse-check-item';
			var cb = document.createElement('input');
			cb.type = 'checkbox';
			cb.name = name;
			cb.value = f.id;
			cb.checked = selected.indexOf(String(f.id)) !== -1;
			var span = document.createElement('span');
			span.innerHTML = '<strong>#' + escapeHtml(f.id) + '</strong> ' + escapeHtml(f.label) + ' <small>(' + escapeHtml(f.type) + ')</small>';
			label.appendChild(cb);
			label.appendChild(span);
			container.appendChild(label);
		});
	}

	function renderNotifications(container, notifications) {
		container.innerHTML = '';
		if (!notifications || !notifications.length) {
			container.innerHTML = '<em>No notifications found for this form.</em>';
			return;
		}
		notifications.forEach(function (n) {
			var label = document.createElement('label');
			label.className = 'gf-sse-check-item';
			var cb = document.createElement('input');
			cb.type = 'checkbox';
			cb.name = 'notification_ids[]';
			cb.value = n.id;
			var status = n.is_active ? '' : ' [Inactive — will still trigger when selected here]';
			var span = document.createElement('span');
			span.innerHTML = escapeHtml(n.name) + ' <small>(' + escapeHtml(n.event + status) + ')</small>';
			label.appendChild(cb);
			label.appendChild(span);
			container.appendChild(label);
		});
	}

	function escapeHtml(str) {
		return String(str).replace(/[&<>"']/g, function (m) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
		});
	}
})();
