{{--
    Tables that work on every screen size.

    Phones (up to 760px): each row becomes a card and each value is labelled with its
    column heading, so nothing has to be scrolled sideways. Select-all checkboxes stay
    visible above the cards.
    Tablets and desktops: tables keep their columns; when a table is wider than the
    screen it scrolls inside its box, with a shadow at the edge that shows there is more.

    A table opts out with data-no-stack. Tables that already label their own cells
    (td data-label) and the small chart and permission tables are left as they are.
--}}
<style>
.table-wrap{max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;
    background:linear-gradient(to right,#fff 30%,rgba(255,255,255,0)) left center/40px 100% no-repeat local,
        linear-gradient(to left,#fff 30%,rgba(255,255,255,0)) right center/40px 100% no-repeat local,
        radial-gradient(farthest-side at 0 50%,rgba(16,24,40,.14),rgba(16,24,40,0)) left center/12px 100% no-repeat scroll,
        radial-gradient(farthest-side at 100% 50%,rgba(16,24,40,.14),rgba(16,24,40,0)) right center/12px 100% no-repeat scroll}
/* main{overflow-wrap:anywhere} let columns shrink until words split ("Dioces|e"). In
   tables, only break a word that cannot fit on its own line. */
table td,table th{overflow-wrap:break-word}
@media(max-width:760px){
    .table-wrap:has(> table.rt){background:none;padding:10px;overflow:visible}
    table.rt{min-width:0!important;width:100%;border-collapse:separate;border-spacing:0}
    table.rt caption{text-align:left}
    table.rt thead tr{display:flex;flex-wrap:wrap;gap:8px}
    table.rt thead th{display:none}
    table.rt thead th:has(input[type="checkbox"]){display:flex;align-items:center;gap:8px;width:auto;padding:4px 2px 10px;background:none;border:0;font-size:.8rem;text-transform:none;letter-spacing:0;color:inherit}
    table.rt thead th:has(input[type="checkbox"])::after{content:"Select all";font-weight:700}
    table.rt tbody,table.rt tfoot,table.rt tr{display:block}
    table.rt tbody tr,table.rt tfoot tr{position:relative;margin:0 0 10px;padding:4px 14px;border:1px solid var(--border,#e7e9f0);border-radius:12px;background:var(--surface,#fff);box-shadow:0 2px 8px rgba(16,24,40,.04)}
    table.rt tbody tr:hover{background:var(--surface,#fff)}
    table.rt td,table.rt tbody th,table.rt tfoot th{display:grid;grid-template-columns:minmax(6.5rem,36%) minmax(0,1fr);gap:4px 12px;align-items:start;justify-items:start;width:auto!important;max-width:none!important;padding:9px 0;border:0;border-bottom:1px dashed #eceef2;text-align:left!important;background:none;font-size:.9rem}
    table.rt td::before,table.rt tbody th::before,table.rt tfoot th::before{content:attr(data-label);font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.03em;color:var(--muted,#667085);padding-top:2px}
    table.rt tr > :last-child{border-bottom:0}
    table.rt td.rt-full,table.rt td[data-label=""]{display:block}
    table.rt td.rt-full::before,table.rt td[data-label=""]::before{content:none}
    table.rt td.rt-full{text-align:center!important}
    table.rt td.rt-select{display:flex;align-items:center;gap:8px;padding:10px 0 6px;border-bottom:0}
    table.rt td.rt-select::before{order:2;content:"Select";text-transform:none;letter-spacing:0;font-size:.8rem;padding:0}
    table.rt td.rt-actions{grid-template-columns:1fr}
    table.rt td.rt-actions::before{content:none}
    table.rt td .actions{justify-content:flex-start}
    table.rt td small{margin-top:2px}
    table.rt td > *{min-width:0}
    table.rt td,table.rt th{overflow-wrap:anywhere}
}
</style>
<script>
(() => {
    const SKIP = '[data-no-stack], .viz-table, .perm-matrix, .bulk-names';
    const label = (th) => {
        if (!th) return '';
        if (th.querySelector('input[type="checkbox"]')) return '';
        const clone = th.cloneNode(true);
        clone.querySelectorAll('.tab-count, .badge, .sr-only, .users-sr-only, [aria-hidden="true"]').forEach((el) => el.remove());
        return clone.textContent.replace(/\s+/g, ' ').trim() || (th.getAttribute('aria-label') || '').trim();
    };

    const enhance = (table) => {
        if (table.dataset.rtReady || table.closest(SKIP) || table.querySelector('td[data-label]')) return;
        table.dataset.rtReady = '1';

        // Keep every table inside a box that can scroll sideways.
        const parent = table.parentElement;
        if (parent && !parent.classList.contains('table-wrap') && !/(auto|scroll)/.test(getComputedStyle(parent).overflowX)) {
            const wrap = document.createElement('div');
            wrap.className = 'table-wrap';
            parent.insertBefore(wrap, table);
            wrap.appendChild(table);
        }

        const headRow = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
        if (!headRow) return;
        const columns = [];
        Array.from(headRow.cells).forEach((th) => {
            for (let i = 0; i < (th.colSpan || 1); i++) columns.push(th);
        });
        if (columns.length < 2) return;

        table.classList.add('rt');
        Array.from(table.querySelectorAll(':scope > tbody > tr, :scope > tfoot > tr')).forEach((row) => {
            const cells = Array.from(row.cells);
            if (cells.length === 1 && (cells[0].colSpan || 1) > 1) { cells[0].classList.add('rt-full'); return; }
            let col = 0;
            cells.forEach((cell) => {
                const th = columns[col];
                col += cell.colSpan || 1;
                const text = label(th);
                cell.setAttribute('data-label', text);
                if (th && th.querySelector('input[type="checkbox"]')) cell.classList.add('rt-select');
                else if (!text && cell.querySelector('.actions, button, form, a.btn')) cell.classList.add('rt-actions');
                else if (/^actions?$/i.test(text)) cell.classList.add('rt-actions');
            });
        });
    };

    // Exposed so content added later (for example in a modal) can call it.
    window.enhanceTables = (root = document) => root.querySelectorAll('table').forEach(enhance);
    const start = () => window.enhanceTables();
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
</script>
