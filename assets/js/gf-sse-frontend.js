(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.gf-sse-edit-form').forEach(function (formEl) {
			initChainedSelects(formEl);
			initConditionalLogic(formEl);
		});
	});

	function initChainedSelects(formEl) {
		formEl.querySelectorAll('.gf-sse-chained').forEach(function (container) {
			var tree = safeJson(container.getAttribute('data-choices'), []);
			var initial = safeJson(container.getAttribute('data-initial'), {});
			var selects = Array.prototype.slice.call(container.querySelectorAll('.gf-sse-chained-select'));

			function populateLevel(levelIndex, items, preselectVal) {
				var sel = selects[levelIndex];
				if (!sel) return;
				var placeholder = sel.options[0] ? sel.options[0].textContent : '— Select —';
				sel.innerHTML = '';
				var opt0 = document.createElement('option');
				opt0.value = '';
				opt0.textContent = placeholder;
				sel.appendChild(opt0);

				(items || []).forEach(function (item) {
					var opt = document.createElement('option');
					opt.value = item.value !== undefined ? item.value : item.text;
					opt.textContent = decodeHtml(item.text || opt.value);
					sel._choiceMap = sel._choiceMap || {};
					sel._choiceMap[opt.value] = item.choices || [];
					sel.appendChild(opt);
				});

				if (preselectVal && hasOption(sel, preselectVal)) {
					sel.value = preselectVal;
				} else {
					sel.value = '';
				}

				if (levelIndex + 1 < selects.length) {
					var nextItems = sel.value && sel._choiceMap ? (sel._choiceMap[sel.value] || []) : [];
					var nextInputId = selects[levelIndex + 1].getAttribute('data-input-id');
					var nextPre = preselectVal ? (initial[nextInputId] || '') : '';
					populateLevel(levelIndex + 1, nextItems, nextPre);
				}
			}

			selects.forEach(function (sel, idx) {
				sel.addEventListener('change', function () {
					if (idx + 1 < selects.length) {
						var children = sel.value && sel._choiceMap ? (sel._choiceMap[sel.value] || []) : [];
						populateLevel(idx + 1, children, '');
					}
				});
			});

			if (selects.length) {
				var firstId = selects[0].getAttribute('data-input-id');
				populateLevel(0, tree, initial[firstId] || '');
			}
		});
	}

	function initConditionalLogic(formEl) {
		var fields = Array.prototype.slice.call(formEl.querySelectorAll('.gf-sse-field[data-cl]'));
		if (!fields.length) return;

		function getFieldValue(fieldId) {
			var el = formEl.querySelector('[name="gf_sse_fields[' + fieldId + ']"]');
			return el ? el.value : '';
		}

		function evaluate() {
			fields.forEach(function (fieldWrap) {
				var cl = safeJson(fieldWrap.getAttribute('data-cl'), null);
				if (!cl || !cl.rules || !cl.rules.length) return;
				if (cl.enabled === false) return;

				var results = cl.rules.map(function (rule) {
					var actual = decodeHtml(getFieldValue(rule.fieldId));
					var target = decodeHtml(rule.value || '');
					if (rule.operator === 'is') return actual === target;
					if (rule.operator === 'isnot') return actual !== target;
					if (rule.operator === 'contains') return actual.toLowerCase().indexOf(target.toLowerCase()) !== -1;
					return actual === target;
				});

				var matched = (cl.logicType === 'any') ? results.indexOf(true) !== -1 : results.indexOf(false) === -1;
				var hidden = (cl.actionType === 'hide') ? matched : !matched;

				fieldWrap.hidden = hidden;
				fieldWrap.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
					ctrl.disabled = hidden;
				});
			});
		}

		formEl.addEventListener('change', evaluate);
		evaluate();
	}

	function hasOption(sel, val) {
		for (var i = 0; i < sel.options.length; i++) {
			if (sel.options[i].value === val) return true;
		}
		return false;
	}

	function decodeHtml(str) {
		var txt = document.createElement('textarea');
		txt.innerHTML = String(str || '');
		return txt.value;
	}

	function safeJson(raw, fallback) {
		try { return raw ? JSON.parse(raw) : fallback; } catch (e) { return fallback; }
	}
})();
