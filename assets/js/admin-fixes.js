/**
 * SearchLens search fixes: the dialog that adds, edits and removes a fix.
 */
(function () {
	'use strict';

	const i18n = window.vplensFixesI18n || {};
	const SEARCH_DELAY = 300;

	function init() {
		const dialog = document.getElementById('vplens-fix-dialog');

		if (!dialog || !window.wp || !window.wp.apiFetch) {
			return;
		}

		const form = dialog.querySelector('form');
		const title = dialog.querySelector('#vplens-fix-title');
		const termRow = dialog.querySelector('.vplens-fix-term-row');
		const termInput = dialog.querySelector('#vplens-fix-term');
		const findInput = dialog.querySelector('#vplens-fix-find');
		const targetList = dialog.querySelector('#vplens-fix-targets');
		const targetStatus = dialog.querySelector('#vplens-fix-targets-status');
		const replacement = dialog.querySelector('#vplens-fix-replacement');
		const searches = dialog.querySelector('#vplens-fix-searches');
		const searchList = dialog.querySelector('.vplens-fix-search-list');
		const error = dialog.querySelector('#vplens-fix-error');
		const saveButton = dialog.querySelector('button[value="save"]');
		const removeButton = dialog.querySelector('.vplens-fix-remove');
		const saveLabel = saveButton.textContent;

		let selected = null;
		let timer = null;
		let request = 0;

		function getMode() {
			return form.elements.vplens_fix_mode.value;
		}

		function setMode(mode) {
			form.elements.vplens_fix_mode.value = mode;
			dialog.querySelectorAll('[data-vplens-fix-panel]').forEach(function (panel) {
				panel.hidden = panel.getAttribute('data-vplens-fix-panel') !== mode;
			});
		}

		function showError(message) {
			error.textContent = message;
			error.hidden = !message;
		}

		function setBusy(isBusy) {
			saveButton.disabled = isBusy;
			removeButton.disabled = isBusy;
			saveButton.textContent = isBusy ? i18n.saving : saveLabel;
		}

		function isSelected(target) {
			return Boolean(selected) && selected.type === target.type && selected.target_id === target.target_id;
		}

		function renderTargets(targets) {
			const rows = targets.slice();

			// Keep the current choice visible while the owner looks for another.
			if (selected && !rows.some(isSelected)) {
				rows.unshift(selected);
			}

			targetList.textContent = '';
			rows.forEach(function (target) {
				const label = document.createElement('label');
				const radio = document.createElement('input');
				const name = document.createElement('span');
				const kind = document.createElement('span');

				radio.type = 'radio';
				radio.name = 'vplens_fix_target';
				radio.checked = isSelected(target);
				radio.addEventListener('change', function () {
					selected = target;
					showError('');
				});

				name.className = 'vplens-fix-target-name';
				name.textContent = target.label;
				kind.className = 'vplens-fix-kind';
				kind.textContent = target.kind;

				label.appendChild(radio);
				label.appendChild(name);
				label.appendChild(kind);
				targetList.appendChild(label);
			});

			targetStatus.textContent = targets.length ? '' : i18n.no_targets;
		}

		function renderSearches(terms) {
			searchList.textContent = '';
			terms.forEach(function (term) {
				const button = document.createElement('button');

				button.type = 'button';
				button.className = 'button button-small';
				button.textContent = term;
				button.addEventListener('click', function () {
					replacement.value = term;
					showError('');
				});
				searchList.appendChild(button);
			});
			searches.hidden = !terms.length;
		}

		function loadSuggestions(text, withSearches) {
			const current = ++request;

			if (!text) {
				renderTargets([]);
				return;
			}

			targetStatus.textContent = i18n.loading;
			window.wp.apiFetch({ path: window.wp.url.addQueryArgs('/vplens/v1/fixes/suggestions', { term: text }) })
				.then(function (data) {
					if (current !== request) {
						return;
					}

					renderTargets(data.targets);

					if (withSearches) {
						renderSearches(data.searches);
					}
				})
				.catch(function () {
					if (current === request) {
						targetStatus.textContent = i18n.error;
					}
				});
		}

		function loadLater(text, withSearches) {
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				loadSuggestions(text.trim(), withSearches);
			}, SEARCH_DELAY);
		}

		function open(button) {
			const term = button.getAttribute('data-term');
			const stored = button.getAttribute('data-fix');
			const fix = stored ? JSON.parse(stored) : null;
			const isSearch = Boolean(fix) && 'search' === fix.type;

			title.textContent = term ? i18n.title.replace('%s', function () {
				return term;
			}) : i18n.title_new;
			termRow.hidden = Boolean(term);
			termInput.value = term;
			findInput.value = '';
			replacement.value = isSearch ? fix.replacement : '';
			// A target that is gone has no label and cannot be chosen again.
			selected = fix && !isSearch && fix.label ? fix : null;
			removeButton.hidden = !fix;

			setMode(isSearch ? 'search' : 'target');
			showError('');
			setBusy(false);
			targetList.textContent = '';
			renderSearches([]);
			loadSuggestions(term, true);
			dialog.showModal();
			(term ? findInput : termInput).focus();
		}

		function send(options) {
			showError('');
			setBusy(true);

			// The page prints fixes in several tables, so reload it to update them all.
			window.wp.apiFetch(options)
				.then(function () {
					window.location.reload();
				})
				.catch(function (response) {
					setBusy(false);
					showError(response && response.code && 0 === response.code.indexOf('vplens_') ? response.message : i18n.error);
				});
		}

		document.addEventListener('click', function (event) {
			const button = event.target.closest('.vplens-open-fix');

			if (button) {
				open(button);
			}
		});

		form.addEventListener('change', function (event) {
			if ('vplens_fix_mode' === event.target.name) {
				setMode(getMode());
				showError('');
			}
		});

		termInput.addEventListener('input', function () {
			if (!findInput.value.trim()) {
				loadLater(termInput.value, true);
			}
		});

		findInput.addEventListener('input', function () {
			loadLater(findInput.value.trim() || termInput.value, false);
		});

		form.addEventListener('submit', function (event) {
			const data = { term: termInput.value.trim(), type: 'search', replacement: replacement.value.trim() };

			event.preventDefault();

			if ('target' === getMode()) {
				if (!selected) {
					showError(i18n.no_target);
					return;
				}

				data.type = selected.type;
				data.target_id = selected.target_id;
				data.replacement = '';
			}

			send({ path: '/vplens/v1/fixes', method: 'POST', data: data });
		});

		removeButton.addEventListener('click', function () {
			send({ path: '/vplens/v1/fixes', method: 'DELETE', data: { term: termInput.value } });
		});

		dialog.querySelector('.vplens-fix-cancel').addEventListener('click', function () {
			dialog.close();
		});

		dialog.addEventListener('close', function () {
			window.clearTimeout(timer);
			request++;
		});
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
		return;
	}

	init();
})();
