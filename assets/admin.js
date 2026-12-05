/* KO Divi Revisions Limiter: Preview and confirmation controls. */
(function () {
	'use strict';
	const form = document.getElementById('ko-revision-limit-settings-form');
	const preview = document.getElementById('ko-revisions-preview');
	const panel = document.getElementById('ko-revisions-cleanup-preview');
	const status = document.getElementById('ko-revisions-cleanup-status');
	const summary = document.getElementById('ko-revisions-cleanup-summary');
	const zero = document.getElementById('ko-revisions-cleanup-zero');
	const confirm = document.getElementById('ko-revisions-confirm');
	const cancel = document.getElementById('ko-revisions-cancel');
	if (!form || !preview) return;
	const savedValues = JSON.stringify(Array.from(new FormData(form).entries()));
	let busy = false;
	let plan = null;
	const number = value => Number(value).toLocaleString();
	const quantity = (value, noun) => number(value) + ' ' + noun + (Number(value) === 1 ? '' : 's');
	const dirty = () => savedValues !== JSON.stringify(Array.from(new FormData(form).entries()));

	function controls(locked) {
		busy = locked;
		preview.disabled = locked || dirty();
		confirm.disabled = locked;
		cancel.disabled = locked;
		status.setAttribute('aria-busy', locked ? 'true' : 'false');
	}

	async function request(operation, confirmed) {
		const body = new URLSearchParams({
			action: 'ko_revision_limit_cleanup', nonce: koRevisionCleanup.nonce,
			operation: operation, token: plan ? plan.token : '', confirmed: confirmed ? 'yes' : 'no'
		});
		const response = await fetch(koRevisionCleanup.url, {method: 'POST', credentials: 'same-origin', body: body});
		const result = await response.json();
		if (!response.ok || !result.success) {
			throw new Error(result.data && result.data.message ? result.data.message : 'The cleanup request failed. Reload this screen and try a new preview.');
		}
		return result.data;
	}

	function stopped(error) {
		panel.hidden = true;
		plan = null;
		status.textContent = error.message + ' If cleanup had started, some revisions may already have been deleted. Create a new preview to check what remains.';
		controls(false);
	}

	preview.addEventListener('click', async function () {
		if (busy || dirty()) return;
		controls(true);
		panel.hidden = true;
		status.textContent = 'Scanning existing revisions. Nothing is being deleted.';
		try {
			if (plan) {
				try { await request('cancel', false); } catch (error) { /* An expired preview can be replaced safely. */ }
				plan = null;
			}
			plan = await request('start', false);
			while (plan.phase === 'scanning') {
				plan = await request('scan', false);
				status.textContent = 'Scanned ' + quantity(plan.scanned, 'item') + '; found ' + quantity(plan.total, 'revision') + ' above the saved limits. Nothing has been deleted.';
			}
			if (plan.phase === 'empty') {
				status.textContent = 'No revisions need to be deleted using your saved limits. Autosaves are preserved.';
			} else {
				summary.textContent = quantity(plan.total, 'revision') + ' will be permanently deleted from ' + quantity(plan.items, 'item') + '.';
				confirm.textContent = 'Delete ' + quantity(plan.total, 'revision');
				zero.hidden = !plan.zero_items;
				zero.textContent = quantity(plan.zero_items, 'item') + (plan.zero_items === 1 ? ' has' : ' have') + ' a limit of 0. All saved revisions for these items will be deleted; autosaves will be preserved.';
				status.textContent = 'Preview complete. Nothing has been deleted. Review the count, then confirm cleanup or cancel. This preview expires after 30 minutes.';
				panel.hidden = false;
			}
			controls(false);
		} catch (error) { stopped(error); }
	});

	confirm.addEventListener('click', async function () {
		if (busy || !plan || dirty()) return;
		if (!window.confirm('Permanently delete ' + quantity(plan.total, 'revision') + ' from ' + quantity(plan.items, 'item') + ' using your saved limits?\n\nAutosaves and the newest revisions within each limit will be preserved. This cannot be undone.')) return;
		controls(true);
		panel.hidden = true;
		const fields = Array.from(form.elements);
		fields.forEach(field => { field.disabled = true; });
		status.textContent = 'Deleting confirmed revisions…';
		try {
			do {
				plan = await request('delete', true);
				status.textContent = 'Deleted ' + number(plan.deleted) + ' of ' + number(plan.total) + ' previewed revisions…';
			} while (plan.phase === 'deleting');
			status.textContent = 'Cleanup complete. Deleted ' + quantity(plan.deleted, 'revision') + '. Skipped: ' + number(plan.skipped) + ' (already removed or now protected). Could not delete: ' + number(plan.failed) + '. Autosaves were preserved.';
		} catch (error) { stopped(error); }
		finally {
			fields.forEach(field => { field.disabled = false; });
			controls(false);
		}
	});

	cancel.addEventListener('click', async function () {
		if (busy || !plan) return;
		controls(true);
		try {
			await request('cancel', false);
			plan = null;
			panel.hidden = true;
			status.textContent = 'Cleanup cancelled. No revisions were deleted.';
			controls(false);
		} catch (error) { stopped(error); }
	});

	function settingsChanged() {
		if (busy) return;
		preview.disabled = dirty();
		if (dirty()) {
			panel.hidden = true;
			status.textContent = 'Save revision limits before previewing cleanup.';
		}
	}
	form.addEventListener('input', settingsChanged);
	form.addEventListener('change', settingsChanged);
}());
/* END KO Divi Revisions Limiter: Preview and confirmation controls. */
