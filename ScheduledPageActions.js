/**
 * Scheduled Page Actions
 * Copyright (c) 2022 Neue Rituale GbR, MIT License
 */
(function() {
	'use strict';

	/* ------------------------------ Confirm links ------------------------------ */

	function confirmLink(link, event) {
		const message = link.dataset.confirm;
		event.preventDefault();
		if(window.ProcessWire && typeof window.ProcessWire.confirm === 'function') {
			window.ProcessWire.confirm(message, function() { window.location.href = link.href; });
		} else if(window.confirm(message)) {
			window.location.href = link.href;
		}
	}

	/* ------------------------------ Page edit: table ------------------------------ */

	function toggleDelete(button) {
		const row = button.closest('tr');
		const input = row ? row.querySelector('.ScheduledPageActionsDelete') : null;
		if(!input) return;
		const marked = input.value !== '';
		input.value = marked ? '' : row.dataset.actionid;
		row.classList.toggle('is-marked-delete', !marked);
	}

	function removeNew(button) {
		const row = button.closest('tr');
		if(row) row.remove();
	}

	/* ------------------------------ Page edit: input row ------------------------------ */

	function getAddState(row) {
		const select = row.querySelector('select[name="ScheduledPageActions_new_name"]');
		const date = row.querySelector('input[name="ScheduledPageActions_new_date"]');
		return { select: select, date: date, valid: !!(select && select.value && date && date.value) };
	}

	function updateAddRow(row) {
		const state = getAddState(row);

		const button = row.querySelector('.ScheduledPageActionsAddButton');
		if(button) {
			button.disabled = !state.valid;
			button.classList.toggle('ui-state-disabled', !state.valid);
		}

	}

	function addToSchedule(button) {
		const row = button.closest('tr');
		const table = button.closest('table');
		const tab = button.closest('.ScheduledPageActionsTab');
		const template = tab ? tab.querySelector('template.ScheduledPageActionsNewRowTemplate') : null;
		const tbody = table ? table.querySelector('tbody') : null;
		if(!row || !template || !tbody) return;

		const state = getAddState(row);
		if(!state.valid) return;

		const option = state.select.options[state.select.selectedIndex];
		const newRow = template.content.firstElementChild.cloneNode(true);
		newRow.querySelector('[data-field="date"]').textContent = state.date.value.replace('T', ' ');
		newRow.querySelector('[data-field="name"]').textContent = option.textContent;
		newRow.querySelector('input[name="ScheduledPageActions_name[]"]').value = state.select.value;
		newRow.querySelector('input[name="ScheduledPageActions_date[]"]').value = state.date.value;
		newRow.dataset.date = state.date.value;

		// keep the order: open actions by date, executed actions at the end
		const next = Array.prototype.find.call(tbody.children, function(tr) {
			return tr.dataset.open !== '1' || (tr.dataset.date || '') > state.date.value;
		});
		tbody.insertBefore(newRow, next || null);

		// reset the input row
		state.select.value = '';
		state.date.value = '';
		updateAddRow(row);
	}

	/* ------------------------------ Page edit: help overlay ------------------------------ */

	function openHelp(button) {
		const dialog = button.parentElement ? button.parentElement.querySelector('dialog.ScheduledPageActionsDialog') : null;
		if(!dialog) return;
		if(typeof dialog.showModal === 'function') {
			dialog.showModal();
		} else {
			dialog.setAttribute('open', '');
		}
	}

	function closeHelp(el) {
		const dialog = el.closest('dialog');
		if(!dialog) return;
		if(typeof dialog.close === 'function') {
			dialog.close();
		} else {
			dialog.removeAttribute('open');
		}
	}

	function chooseFromHelp(item) {
		const row = item.closest('tr');
		const select = row ? row.querySelector('select[name="ScheduledPageActions_new_name"]') : null;
		if(select) {
			select.value = item.dataset.action;
			select.dispatchEvent(new Event('change', { bubbles: true }));
		}
		closeHelp(item);
		if(select) select.focus();
	}

	/* ------------------------------ Events ------------------------------ */

	document.addEventListener('click', function(event) {
		const target = event.target instanceof Element ? event.target : null;
		if(!target) return;

		// click on the backdrop of the help overlay
		if(target instanceof HTMLDialogElement && target.classList.contains('ScheduledPageActionsDialog')) {
			const rect = target.getBoundingClientRect();
			const inside = event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom;
			if(!inside) target.close();
			return;
		}

		const link = target.closest('a[data-confirm]');
		if(link && link.closest('.ScheduledPageActionsTable')) return confirmLink(link, event);

		const handlers = [
			['.ScheduledPageActionsDeleteToggle', toggleDelete],
			['.ScheduledPageActionsRemoveNew', removeNew],
			['.ScheduledPageActionsAddButton', addToSchedule],
			['.ScheduledPageActionsHelp', openHelp],
			['.ScheduledPageActionsDialogClose', closeHelp],
			['.ScheduledPageActionsHelpItem', chooseFromHelp],
		];

		for(const [selector, handler] of handlers) {
			const el = target.closest(selector);
			if(!el) continue;
			event.preventDefault();
			handler(el);
			return;
		}
	});

	const onInput = function(event) {
		const input = event.target;

		// Page edit: input row – enable the add button
		if(input instanceof Element && /^ScheduledPageActions_new_/.test(input.getAttribute('name') || '')) {
			const row = input.closest('tr');
			if(row) updateAddRow(row);
			return;
		}

		// Module config: show the details of the selected trigger
		if(!(input instanceof HTMLInputElement) || input.name !== 'trigger') return;
		document.querySelectorAll('.ScheduledPageActionsTriggerInfo').forEach(function(info) {
			info.hidden = info.dataset.trigger !== input.value;
		});
		document.querySelectorAll('.ScheduledPageActionsInterval').forEach(function(interval) {
			interval.hidden = input.value === 'external';
			// options that only exist for one trigger (e.g. "direct" for ProcessCronJobs)
			interval.querySelectorAll('option[data-trigger]').forEach(function(option) {
				option.disabled = option.dataset.trigger !== input.value;
				if(option.disabled && option.selected) option.closest('select').value = 'everyMinute';
			});
		});
	};

	document.addEventListener('change', onInput);
	document.addEventListener('input', onInput);
})();
