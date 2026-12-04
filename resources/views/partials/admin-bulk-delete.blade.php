{{--
    Select several table rows and delete them together.

    Any admin table whose rows have a delete button (an inline DELETE form, or a button that
    opens a modal or dialog holding one) gets a checkbox column and a "Delete selected" bar.
    Each selected row is sent to its own delete route, so permissions and rules still apply
    per row; the BulkDeleteResponse middleware turns each answer into {ok, message}.
    A table opts out with data-no-bulk-delete, and tables that already have their own
    checkboxes are left alone.
--}}
<style>
.bulk-col{width:42px;padding-right:0!important}
.bulk-col input{width:18px;height:18px;margin:0;cursor:pointer;accent-color:var(--primary)}
.bulk-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 10px;padding:10px 12px;border:1px solid #fecaca;border-radius:12px;background:#fef2f2}
.bulk-bar[hidden]{display:none}
.bulk-bar strong{color:#991b1b;margin-right:auto}
.bulk-bar .btn{min-height:38px}
tr.bulk-selected>td{background:#fdf4ff}
#bulk-delete-modal{z-index:200}
.bulk-names{margin:10px 0 0;padding-left:20px;color:var(--muted);font-size:.85rem}
.bulk-progress{margin:12px 0 0;font-weight:700;color:var(--primary)}
.bulk-result ul{margin:6px 0 0;padding-left:20px}
</style>
<div id="bulk-delete-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="bulk-delete-title">
    <div class="modal-card small">
        <div class="modal-head"><h2 id="bulk-delete-title">Delete selected?</h2><button class="icon-btn" type="button" data-close-modal aria-label="Close"><i class="fas fa-xmark"></i></button></div>
        <p class="danger-copy" data-bulk-message></p>
        <ul class="bulk-names" data-bulk-names></ul>
        <p class="bulk-progress" data-bulk-progress aria-live="polite" hidden></p>
        <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal data-bulk-cancel>Cancel</button><button type="button" class="btn btn-danger" data-bulk-confirm><i class="fas fa-trash"></i> Delete</button></div>
    </div>
</div>
<script>
(() => {
    const STORE = 'adminBulkDeleteResult';
    const modal = document.getElementById('bulk-delete-modal');
    const isDelete = (form) => form && (form.querySelector('input[name="_method"]')?.value || '').toUpperCase() === 'DELETE';
    const hasTrash = (el) => !!el.querySelector('.fa-trash, .fa-trash-can');

    // The delete form for a row: an inline one, or one inside the modal or dialog its delete button opens.
    const deleteFormFor = (row) => {
        const inline = Array.from(row.querySelectorAll('form')).find((f) => isDelete(f) && hasTrash(f));
        if (inline) return inline;
        const icon = row.querySelector('.fa-trash, .fa-trash-can');
        const button = icon && icon.closest('button, a');
        if (!button) return null;
        for (const attr of Array.from(button.attributes)) {
            if (!attr.name.startsWith('data-') || !attr.value) continue;
            const target = document.getElementById(attr.value);
            const form = target && Array.from(target.querySelectorAll('form')).find(isDelete);
            if (form) return form;
        }
        return null;
    };

    const rowName = (row) => {
        const cell = Array.from(row.cells).find((c) => !c.classList.contains('bulk-col'));
        const el = cell && (cell.querySelector('strong') || cell);
        const text = (el ? el.textContent : '').replace(/\s+/g, ' ').trim();
        return text.length > 80 ? text.slice(0, 77) + '…' : (text || 'Item');
    };

    const enhance = (table) => {
        if (table.dataset.bulkReady || table.closest('[data-no-bulk-delete], .viz-table') || !table.tHead || !table.tBodies.length) return;
        const rows = Array.from(table.tBodies[0].rows);
        if (rows.some((r) => r.cells[0] && r.cells[0].querySelector('input[type="checkbox"]'))) return;
        const forms = new Map();
        rows.forEach((r) => { const f = deleteFormFor(r); if (f) forms.set(r, f); });
        if (!forms.size) return;
        table.dataset.bulkReady = '1';

        const headRow = table.tHead.rows[0];
        const th = document.createElement('th');
        th.className = 'bulk-col';
        th.innerHTML = '<input type="checkbox" data-bulk-all aria-label="Select all rows on this page">';
        headRow.insertBefore(th, headRow.firstChild);

        rows.forEach((r) => {
            if (r.cells.length === 1 && r.cells[0].colSpan > 1) { r.cells[0].colSpan += 1; return; }
            const td = document.createElement('td');
            td.className = 'bulk-col';
            if (forms.has(r)) {
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.dataset.bulkItem = '';
                box.setAttribute('aria-label', 'Select ' + rowName(r));
                td.appendChild(box);
            }
            r.insertBefore(td, r.firstChild);
        });

        const bar = document.createElement('div');
        bar.className = 'bulk-bar';
        bar.hidden = true;
        bar.innerHTML = '<strong data-bulk-count aria-live="polite"></strong><button type="button" class="btn btn-light" data-bulk-clear>Clear selection</button><button type="button" class="btn btn-danger" data-bulk-delete><i class="fas fa-trash"></i> Delete selected</button>';
        const anchor = table.closest('.table-wrap') || table;
        anchor.parentNode.insertBefore(bar, anchor);

        const items = () => Array.from(table.querySelectorAll('input[data-bulk-item]'));
        const all = th.querySelector('input');
        const refresh = () => {
            const chosen = items().filter((b) => b.checked);
            items().forEach((b) => b.closest('tr').classList.toggle('bulk-selected', b.checked));
            all.checked = chosen.length > 0 && chosen.length === items().length;
            all.indeterminate = chosen.length > 0 && chosen.length < items().length;
            bar.hidden = chosen.length === 0;
            bar.querySelector('[data-bulk-count]').textContent = chosen.length + ' selected';
        };
        all.addEventListener('change', () => { items().forEach((b) => { b.checked = all.checked; }); refresh(); });
        table.addEventListener('change', (e) => { if (e.target.matches('input[data-bulk-item]')) refresh(); });
        bar.querySelector('[data-bulk-clear]').addEventListener('click', () => { items().forEach((b) => { b.checked = false; }); refresh(); });
        bar.querySelector('[data-bulk-delete]').addEventListener('click', () => {
            const chosen = items().filter((b) => b.checked).map((b) => b.closest('tr'));
            if (chosen.length) confirmDelete(chosen.map((r) => ({ name: rowName(r), form: forms.get(r) })));
        });
    };

    let pending = [];
    const confirmDelete = (list) => {
        pending = list;
        const n = list.length;
        modal.querySelector('#bulk-delete-title').textContent = 'Delete ' + n + ' selected ' + (n === 1 ? 'item' : 'items') + '?';
        modal.querySelector('[data-bulk-message]').textContent = 'This cannot be undone. Items that cannot be deleted are skipped and listed afterwards.';
        const names = modal.querySelector('[data-bulk-names]');
        names.innerHTML = '';
        list.slice(0, 6).forEach((item) => { const li = document.createElement('li'); li.textContent = item.name; names.appendChild(li); });
        if (n > 6) { const li = document.createElement('li'); li.textContent = 'and ' + (n - 6) + ' more'; names.appendChild(li); }
        modal.querySelector('[data-bulk-progress]').hidden = true;
        modal.querySelector('[data-bulk-confirm]').disabled = false;
        modal.querySelector('[data-bulk-cancel]').disabled = false;
        window.openModal ? window.openModal('bulk-delete-modal') : modal.classList.add('open');
    };

    const sendOne = async (form) => {
        try {
            const res = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Bulk-Delete': '1', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            let data = {};
            try { data = await res.json(); } catch (_) {}
            if (res.status === 423) return { ok: false, stop: true, message: data.message || 'Confirm it is you, then try again.', confirmUrl: data.confirm_url };
            if (res.status === 419) return { ok: false, stop: true, message: 'Your session expired. Reload the page and try again.' };
            if (res.ok && data.ok !== false) return { ok: true };
            return { ok: false, message: data.message || (res.status === 403 ? 'You do not have permission to delete this.' : 'It could not be deleted.') };
        } catch (_) {
            return { ok: false, message: 'The connection failed.' };
        }
    };

    modal.querySelector('[data-bulk-confirm]').addEventListener('click', async () => {
        const progress = modal.querySelector('[data-bulk-progress]');
        modal.querySelector('[data-bulk-confirm]').disabled = true;
        modal.querySelector('[data-bulk-cancel]').disabled = true;
        progress.hidden = false;
        const result = { deleted: 0, failed: [], confirmUrl: null };
        for (let i = 0; i < pending.length; i++) {
            progress.textContent = 'Deleting ' + (i + 1) + ' of ' + pending.length + '…';
            const outcome = await sendOne(pending[i].form);
            if (outcome.ok) { result.deleted++; continue; }
            result.failed.push({ name: pending[i].name, message: outcome.message });
            if (outcome.stop) {
                result.confirmUrl = outcome.confirmUrl || null;
                pending.slice(i + 1).forEach((item) => result.failed.push({ name: item.name, message: 'Not tried.' }));
                break;
            }
        }
        try { sessionStorage.setItem(STORE, JSON.stringify(result)); } catch (_) {}
        location.reload();
    });

    // After the reload, say what happened.
    const showResult = () => {
        let result = null;
        try { result = JSON.parse(sessionStorage.getItem(STORE) || 'null'); sessionStorage.removeItem(STORE); } catch (_) {}
        const main = document.querySelector('main.main');
        if (!result || !main) return;
        const box = document.createElement('div');
        box.className = 'bulk-result';
        if (result.deleted) {
            const ok = document.createElement('div');
            ok.className = 'alert';
            ok.setAttribute('role', 'status');
            ok.innerHTML = '<i class="fas fa-circle-check"></i> ';
            ok.append(result.deleted + (result.deleted === 1 ? ' item' : ' items') + ' deleted.');
            box.appendChild(ok);
        }
        if (result.failed && result.failed.length) {
            const bad = document.createElement('div');
            bad.className = 'alert alert-error';
            bad.setAttribute('role', 'alert');
            const head = document.createElement('strong');
            head.textContent = result.failed.length + (result.failed.length === 1 ? ' item was' : ' items were') + ' not deleted:';
            bad.appendChild(head);
            const ul = document.createElement('ul');
            result.failed.forEach((f) => { const li = document.createElement('li'); li.textContent = f.name + ': ' + f.message; ul.appendChild(li); });
            bad.appendChild(ul);
            if (result.confirmUrl) {
                const a = document.createElement('a');
                a.href = result.confirmUrl;
                a.textContent = 'Confirm it is you';
                bad.appendChild(a);
            }
            box.appendChild(bad);
        }
        main.insertBefore(box, main.firstChild);
    };

    const start = () => { showResult(); document.querySelectorAll('main.main table').forEach(enhance); };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
</script>
