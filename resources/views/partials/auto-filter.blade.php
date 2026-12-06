{{--
    Filters apply by themselves: every search/filter form (a <form method="get">) reloads
    the list as soon as a choice changes, and shortly after typing stops. The Filter /
    Search / Apply buttons and the Reset / Clear links are hidden, since emptying a field
    or choosing "All" brings the full list back.

    Per form:  data-no-auto-filter   leave the form as it is (buttons stay, nothing auto-submits)
    Per button: a submit button with a name (e.g. name="export") is kept, as it does something else.
    Without JavaScript the buttons stay visible and work as before.
--}}
<style>
    .auto-filter .auto-filter-hidden{display:none!important}
    .auto-filter.is-filtering{opacity:.65;transition:opacity .15s ease}
    .auto-filter.auto-filter-flex{display:flex!important;flex-wrap:wrap;align-items:center;gap:10px}
    .auto-filter.auto-filter-flex>*{flex:1 1 170px;min-width:0}
    .auto-filter.auto-filter-flex>input[type=search],.auto-filter.auto-filter-flex>input[type=text],.auto-filter.auto-filter-flex>input:not([type]){flex:2 1 240px}
    .auto-filter.auto-filter-flex>label.checkbox,.auto-filter.auto-filter-flex>label:has(input[type=checkbox]),.auto-filter.auto-filter-flex>label:has(input[type=radio]){flex:0 0 auto}
</style>
<script>
(function () {
    var STORE = 'cou-auto-filter';
    var TYPING_DELAY = 550;
    var TEXT = /^(text|search|email|tel|url|number)$/;

    function isFilterForm(form) {
        return form instanceof HTMLFormElement
            && (form.getAttribute('method') || 'get').toLowerCase() === 'get'
            && !form.hasAttribute('data-no-auto-filter')
            && !form.closest('[data-no-auto-filter], dialog, .search-dialog');
    }

    function samePage(url, form) {
        var target = new URL(form.getAttribute('action') || location.href, location.href);
        return url.origin === target.origin && url.pathname.replace(/\/$/, '') === target.pathname.replace(/\/$/, '');
    }

    /** A link inside the form back to the unfiltered list ("Reset", "Clear", the x in a search box). */
    function isResetLink(link, form) {
        var url;
        try { url = new URL(link.getAttribute('href'), location.href); } catch (e) { return false; }
        if (!samePage(url, form)) return false;
        var kept = Array.prototype.map.call(form.querySelectorAll('input[type=hidden][name]'), function (i) { return i.name; });
        var onlyKept = true;
        url.searchParams.forEach(function (value, name) { if (kept.indexOf(name) === -1) onlyKept = false; });
        return onlyKept;
    }

    function setUp(form) {
        if (form.classList.contains('auto-filter')) return;
        var fields = form.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=image]), select, textarea');
        if (!fields.length) return;
        form.classList.add('auto-filter');

        var resetHash = '';
        form.querySelectorAll('button, input[type=submit], input[type=image]').forEach(function (button) {
            var type = (button.getAttribute('type') || 'submit').toLowerCase();
            if ((type === 'submit' || type === 'image') && !button.name && !button.hasAttribute('data-keep')) {
                button.classList.add('auto-filter-hidden');
            }
        });
        form.querySelectorAll('a[href]').forEach(function (link) {
            if (!link.hasAttribute('data-keep') && isResetLink(link, form)) {
                link.classList.add('auto-filter-hidden');
                if (!resetHash && link.hash) resetHash = link.hash;
            }
        });
        // Keep the open tab / list section after the page reloads.
        form.dataset.autoFilterHash = resetHash || location.hash || '';

        // Grid rows were sized for the buttons: let the remaining fields share the row.
        if (getComputedStyle(form).display === 'grid') form.classList.add('auto-filter-flex');

        form.setAttribute('aria-description', 'Results update automatically as you change the filters.');
    }

    function filter(form) {
        if (form.dataset.autoFilterBusy === '1') return;
        if (!form.checkValidity()) return; // e.g. a year still being typed

        var active = document.activeElement;
        try {
            sessionStorage.setItem(STORE, JSON.stringify({
                path: location.pathname,
                field: active && active.form === form ? active.name : null,
                caret: active && typeof active.selectionStart === 'number' ? active.selectionStart : null,
                scroll: window.scrollY
            }));
        } catch (e) {}

        var hash = form.dataset.autoFilterHash || '';
        if (hash) {
            var action = new URL(form.getAttribute('action') || location.href, location.href);
            action.hash = hash;
            action.search = '';
            form.setAttribute('action', action.toString());
        }
        form.dataset.autoFilterBusy = '1';
        form.classList.add('is-filtering');
        HTMLFormElement.prototype.submit.call(form);
    }

    var timers = new WeakMap();
    function later(form, field) {
        clearTimeout(timers.get(form));
        timers.set(form, setTimeout(function () {
            if (field.value !== field.dataset.autoFilterLast) filter(form);
        }, TYPING_DELAY));
    }

    function owner(target) {
        var form = target && target.form;
        return form && form.classList.contains('auto-filter') ? form : null;
    }

    document.addEventListener('input', function (event) {
        var field = event.target, form = owner(field);
        if (!form || field.tagName === 'SELECT') return;
        if (field.tagName === 'TEXTAREA' || TEXT.test(field.type)) later(form, field);
    });

    document.addEventListener('change', function (event) {
        var field = event.target, form = owner(field);
        if (!form || field.hasAttribute('onchange')) return; // already submits itself
        if (field.tagName === 'TEXTAREA' || (field.tagName === 'INPUT' && TEXT.test(field.type))) {
            if (field.value !== field.dataset.autoFilterLast) filter(form);
            return;
        }
        filter(form);
    });

    // The x in a search box empties it: show everything straight away.
    document.addEventListener('search', function (event) {
        var form = owner(event.target);
        if (form && event.target.value !== event.target.dataset.autoFilterLast) filter(form);
    }, true);

    // Enter still searches at once, even though the button is hidden.
    document.addEventListener('keydown', function (event) {
        var field = event.target, form = owner(field);
        if (form && event.key === 'Enter' && field.tagName === 'INPUT') {
            event.preventDefault();
            clearTimeout(timers.get(form));
            filter(form);
        }
    });

    function init() {
        document.querySelectorAll('form').forEach(function (form) {
            if (isFilterForm(form)) setUp(form);
        });
        document.querySelectorAll('form.auto-filter input, form.auto-filter textarea').forEach(function (field) {
            field.dataset.autoFilterLast = field.value;
        });

        // Put the cursor back where it was, so typing can carry on after the reload.
        var saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(STORE) || 'null'); sessionStorage.removeItem(STORE); } catch (e) {}
        if (!saved || saved.path !== location.pathname) return;
        if (typeof saved.scroll === 'number') {
            window.scrollTo(0, saved.scroll);
            window.addEventListener('load', function () { window.scrollTo(0, saved.scroll); }, { once: true });
        }
        if (!saved.field) return;
        var field = Array.prototype.find.call(document.querySelectorAll('form.auto-filter [name]'), function (el) { return el.name === saved.field; });
        if (!field) return;
        field.focus({ preventScroll: true });
        if (typeof field.setSelectionRange === 'function' && saved.caret !== null) {
            try { field.setSelectionRange(saved.caret, saved.caret); } catch (e) {}
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    // The browser "back" button can show the page from memory with a dimmed form.
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form.auto-filter').forEach(function (form) {
            delete form.dataset.autoFilterBusy;
            form.classList.remove('is-filtering');
        });
    });
})();
</script>
