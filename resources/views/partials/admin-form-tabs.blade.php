{{-- Admin modal sizes and tabbed modal forms (see components/admin/form-tabs). Included once by the admin layout. --}}
<style>
/* Standard dialog sizes. Forms show at most two fields per row; tabs keep long forms short. */
.modal-card{width:min(40rem,100%)}
.modal-card.large{width:min(48rem,100%)}
.modal-card.small{width:min(28.75rem,100%)}
.modal-card .form-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
.form-grid>.span-2,.form-grid>.span-full{grid-column:1/-1}
@media(max-width:600px){.modal-card .form-grid{grid-template-columns:1fr}}
/* Long modal forms scroll inside the card; the title and the Save/Cancel row stay in view. */
.modal-card{overscroll-behavior:contain}
.modal-card .modal-actions{position:sticky;bottom:-20px;z-index:2;flex-wrap:wrap;margin:18px -20px -20px;padding:12px 20px 16px;background:#fff;border-top:1px solid var(--border,#eaecf0);border-radius:0 0 18px 18px}
.modal-card form>.modal-actions:last-child{margin-bottom:-20px}
html:has(.modal.open){overflow:hidden}
@media(max-width:600px){
    .modal{padding:0;align-items:flex-end}
    .modal-card,.modal-card.large,.modal-card.small{width:100%;max-height:94dvh;border-radius:18px 18px 0 0}
    .modal-card .modal-actions{border-radius:0;padding-bottom:calc(14px + env(safe-area-inset-bottom))}
    .modal-card .modal-actions .btn{flex:1;justify-content:center}
}

.form-tabs-list{display:flex;gap:4px;flex-wrap:wrap;margin:0 0 16px;padding:4px;border-radius:12px;background:var(--primary-soft,#f4f1fa);width:fit-content;max-width:100%}
.form-tabs-list [role=tab]{position:relative;display:inline-flex;align-items:center;gap:6px;border:0;background:transparent;padding:8px 14px;border-radius:9px;font-weight:700;font-size:.8125rem;color:var(--muted,#667085);cursor:pointer;white-space:nowrap}
.form-tabs-list [role=tab]:hover{color:var(--primary)}
.form-tabs-list [role=tab][aria-selected=true]{background:#fff;color:var(--primary);box-shadow:0 1px 3px rgba(16,24,40,.12)}
.form-tabs-list [role=tab]:focus-visible{outline:3px solid var(--primary);outline-offset:1px}
.form-tab-flag{width:7px;height:7px;border-radius:50%;background:#d92d20}
.form-tabs-panel[hidden]{display:none}
.form-tabs-panel{min-height:120px}
@media(max-width:600px){.form-tabs-list{width:100%}.form-tabs-list [role=tab]{flex:1;justify-content:center;padding-inline:8px}}
</style>
<script>
(function () {
    var tabsOf = function (set) {
        return Array.prototype.filter.call(set.querySelectorAll('[role=tab]'), function (t) { return t.closest('[data-form-tabs]') === set; });
    };
    var show = function (set, tab, focus) {
        tabsOf(set).forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            var panel = document.getElementById(t.getAttribute('aria-controls'));
            if (panel) panel.hidden = !on;
        });
        if (focus) tab.focus();
    };

    document.addEventListener('click', function (e) {
        var tab = e.target.closest('[data-form-tabs] [role=tab]');
        if (tab) { show(tab.closest('[data-form-tabs]'), tab); return; }

        // Opening a modal starts its form on the first tab.
        var opener = e.target.closest('[data-open-modal]');
        if (opener) {
            var modal = document.getElementById(opener.getAttribute('data-open-modal'));
            if (modal) modal.querySelectorAll('[data-form-tabs]').forEach(function (set) {
                var tabs = tabsOf(set);
                if (tabs.length) show(set, tabs[0]);
                set.querySelectorAll('.form-tab-flag').forEach(function (f) { f.hidden = true; });
            });
        }
    });

    document.addEventListener('keydown', function (e) {
        var tab = e.target.closest && e.target.closest('[data-form-tabs] [role=tab]');
        if (!tab) return;
        var set = tab.closest('[data-form-tabs]');
        var tabs = tabsOf(set);
        var i = tabs.indexOf(tab);
        var next = e.key === 'ArrowRight' ? tabs[(i + 1) % tabs.length]
            : e.key === 'ArrowLeft' ? tabs[(i - 1 + tabs.length) % tabs.length]
            : e.key === 'Home' ? tabs[0]
            : e.key === 'End' ? tabs[tabs.length - 1] : null;
        if (next) { e.preventDefault(); show(set, next, true); }
    });

    // A required field on a hidden tab blocks saving: open that tab, flag it, and show the message.
    document.addEventListener('invalid', function (e) {
        var panel = e.target.closest && e.target.closest('.form-tabs-panel');
        if (!panel) return;
        var set = panel.closest('[data-form-tabs]');
        var tab = tabsOf(set).find(function (t) { return t.getAttribute('aria-controls') === panel.id; });
        if (!tab) return;
        var flag = tab.querySelector('.form-tab-flag');
        if (flag) flag.hidden = false;
        if (panel.hidden) {
            show(set, tab);
            setTimeout(function () { e.target.reportValidity(); }, 0);
        }
    }, true);
})();
</script>
