{{-- Styles and behaviour for the survey question builder (admin/surveys/_form). Included once per page. --}}
<style>
.qb{display:grid;gap:12px}
.qb-list{display:grid;gap:12px}
.qb-card{position:relative;padding:8px 18px 0 18px;border:1px solid #e4e7ec;border-left:6px solid transparent;border-radius:12px;background:#fff;box-shadow:0 1px 2px rgba(16,24,40,.06);transition:border-color .15s,box-shadow .15s}
.qb-card:focus-within{border-left-color:var(--primary);box-shadow:0 4px 14px rgba(16,24,40,.1)}
.qb-card.has-error{border-color:#fda29b;border-left-color:#d92d20}
.qb-card.is-dragging{opacity:.45}
.qb-card.is-readonly{padding:14px 18px}
.qb-grip{display:flex;justify-content:center;width:100%;border:0;background:none;color:#98a2b3;cursor:grab;padding:2px 0 4px;font-size:.85rem}
.qb-grip:hover,.qb-grip:focus-visible{color:var(--primary)}.qb-grip:active{cursor:grabbing}
.qb-head{display:grid;grid-template-columns:auto 1fr 210px;gap:10px;align-items:center}
.qb-num{display:inline-grid;place-items:center;min-width:26px;height:26px;padding:0 6px;border-radius:999px;background:var(--primary-soft,#f4f1fa);color:var(--primary);font-weight:800;font-size:.78rem}
.qb-card input,.qb-card select{font:inherit;color:inherit}
.qb-prompt{width:100%;padding:12px;border:0;border-bottom:1px solid #d0d5dd;border-radius:8px 8px 0 0;background:#f9fafb;font-size:1rem!important;font-weight:600}
.qb-prompt:focus,.qb-help:focus,.qb-opt input:focus{outline:0;border-bottom:2px solid var(--primary)}
.qb-type{width:100%;padding:10px;border:1px solid #d0d5dd;border-radius:10px;background:#fff}
.qb-help{width:100%;margin-top:8px;padding:6px 2px;border:0;border-bottom:1px solid transparent;background:none;font-size:.85rem;color:#475467}
.qb-help:hover{border-bottom-color:#e4e7ec}
.qb-body{padding:10px 0 12px}
.qb-options{list-style:none;margin:0;padding:0;display:grid;gap:2px;counter-reset:opt}
.qb-opt{display:grid;grid-template-columns:18px 22px 1fr 34px;gap:6px;align-items:center;counter-increment:opt}
.qb-opt.is-dragging{opacity:.4}
.qb-opt-grip{border:0;background:none;color:transparent;cursor:grab;padding:0}.qb-opt:hover .qb-opt-grip{color:#98a2b3}
.qb-opt input{width:100%;padding:8px 2px;border:0;border-bottom:1px solid transparent;background:none}
.qb-opt input:hover{border-bottom-color:#e4e7ec}
.qb-mark{display:inline-block;width:16px;height:16px;border:2px solid #98a2b3;border-radius:50%}
.qb-card[data-type=multiple_choice] .qb-mark{border-radius:4px}
.qb-card[data-type=dropdown] .qb-opt .qb-mark{border:0;width:auto;height:auto;font-size:.85rem;color:#667085}
.qb-card[data-type=dropdown] .qb-opt .qb-mark::before{content:counter(opt) "."}
.qb-card[data-type=dropdown] .qb-addopt .qb-mark{visibility:hidden}
.qb-x{width:34px;height:34px;border:0;border-radius:50%;background:none;color:#667085;cursor:pointer}.qb-x:hover{background:#f2f4f7;color:#b42318}
.qb-addopt{display:inline-flex;align-items:center;gap:12px;margin:4px 0 0 24px;padding:8px 2px;border:0;background:none;color:#667085;cursor:pointer;font-weight:600}.qb-addopt:hover{color:var(--primary)}
.qb-preview{display:none;margin:4px 0 0;padding:8px 2px;width:min(100%,22rem);border-bottom:1px dotted #d0d5dd;color:#98a2b3;font-size:.9rem}
.qb-card[data-type=text] .qb-preview[data-preview=text]{width:100%}
.qb-scale{align-items:center;gap:14px;border:0!important}.qb-scale b{display:grid;place-items:center;width:32px;height:32px;border:2px solid #d0d5dd;border-radius:50%;color:#475467;font-size:.85rem}.qb-scale span{font-size:.8rem}
.qb-card:not([data-type=single_choice]):not([data-type=multiple_choice]):not([data-type=dropdown]) .qb-choices{display:none}
.qb-card[data-type=short_text] [data-preview=short_text],.qb-card[data-type=text] [data-preview=text],.qb-card[data-type=date] [data-preview=date]{display:block}
.qb-card[data-type=rating] [data-preview=rating]{display:flex}
.qb-foot{display:flex;justify-content:flex-end;align-items:center;gap:14px;flex-wrap:wrap;padding:8px 0 10px;border-top:1px solid #eaecf0}
.qb-tools{display:flex;gap:2px;padding-right:14px;border-right:1px solid #eaecf0}
.qb-tools button{width:36px;height:36px;border:0;border-radius:50%;background:none;color:#475467;cursor:pointer}
.qb-tools button:hover:not(:disabled),.qb-tools button:focus-visible{background:#f2f4f7;color:var(--primary)}
.qb-tools button:disabled{color:#d0d5dd;cursor:default}
.qb-tools [data-delete]:hover{color:#b42318!important}
.qb-required{display:flex!important;align-items:center;gap:10px;font-size:.85rem;font-weight:600;color:#344054;cursor:pointer}
.qb-switch{appearance:none;-webkit-appearance:none;position:relative;width:36px!important;height:20px;margin:0!important;padding:0!important;border:0!important;border-radius:999px;background:#d0d5dd;cursor:pointer;transition:background .15s}
.qb-switch::after{content:"";position:absolute;top:2px;left:2px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:transform .15s}
.qb-switch:checked{background:var(--primary)}.qb-switch:checked::after{transform:translateX(16px)}
.qb-switch:focus-visible{outline:3px solid var(--primary-soft);outline-offset:2px}
.qb-add-bar{display:flex;align-items:center;gap:12px;position:sticky;bottom:-20px;padding:10px 0;background:linear-gradient(transparent,#fff 30%)}
.qb-add{border-style:dashed!important}
.qb-count{font-size:.8rem;color:var(--muted)}
.qb-error{margin:6px 0 0;color:#b42318;font-size:.85rem;font-weight:600}
.qb-locked-note{margin:0 0 12px;padding:10px 12px;border-radius:10px;background:#fffaeb;color:#93370d;font-size:.88rem}
.qb-ro-title{margin:0;font-weight:700;display:flex;gap:8px;align-items:center}.qb-ro-help{margin:6px 0 0 34px;color:#475467;font-size:.85rem}.qb-ro-type{margin:6px 0 0 34px;color:var(--muted);font-size:.8rem}.qb-req{color:#d92d20}
@media(max-width:640px){.qb-head{grid-template-columns:auto 1fr}.qb-type{grid-column:1/-1}.qb-card{padding-inline:12px}.qb-tools{border-right:0;padding-right:0}}
</style>
<script>
(function () {
    var CHOICE_TYPES = ['single_choice', 'multiple_choice', 'dropdown'];
    var drag = null; // { el, list } while something is being dragged

    // Drag to reorder: items become draggable only while their handle is held, so text in inputs stays selectable.
    function sortable(list, itemSelector, handleKind, onChange) {
        list.addEventListener('pointerdown', function (e) {
            var handle = e.target.closest('[data-drag-handle="' + handleKind + '"]');
            var item = handle && handle.closest(itemSelector);
            if (item && item.parentElement === list) item.draggable = true;
        });
        list.addEventListener('dragstart', function (e) {
            var item = e.target;
            if (!item.matches || !item.matches(itemSelector) || item.parentElement !== list) return;
            e.stopPropagation();
            drag = { el: item, list: list };
            item.classList.add('is-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', ''); } catch (err) {}
        });
        list.addEventListener('dragover', function (e) {
            if (!drag || drag.list !== list) return;
            e.preventDefault();
            e.stopPropagation();
            var over = e.target.closest(itemSelector);
            while (over && over.parentElement !== list) over = over.parentElement.closest(itemSelector);
            if (!over || over === drag.el) return;
            var box = over.getBoundingClientRect();
            list.insertBefore(drag.el, e.clientY < box.top + box.height / 2 ? over : over.nextSibling);
        });
        list.addEventListener('drop', function (e) { if (drag && drag.list === list) { e.preventDefault(); e.stopPropagation(); } });
        list.addEventListener('dragend', function (e) {
            if (!drag || drag.list !== list) return;
            drag.el.classList.remove('is-dragging');
            drag = null;
            list.closest('[data-survey-builder]').querySelectorAll('[draggable=true]').forEach(function (el) { el.draggable = false; });
            onChange();
        });
    }

    // A handle that was pressed but not dragged leaves its item draggable; reset it.
    document.addEventListener('pointerup', function () {
        if (!drag) document.querySelectorAll('[data-survey-builder] [draggable=true]').forEach(function (el) { el.draggable = false; });
    });

    function initBuilder(root) {
        var list = root.querySelector('[data-q-list]');
        var template = root.querySelector('[data-q-template]');
        var count = root.querySelector('[data-q-count]');

        function cards() { return Array.prototype.slice.call(list.querySelectorAll(':scope > [data-q]')); }

        // Field names follow the on-screen order, so the server saves questions in that order.
        function reindex() {
            var all = cards();
            all.forEach(function (card, i) {
                card.querySelectorAll('[data-field]').forEach(function (el) {
                    var field = el.getAttribute('data-field');
                    el.name = 'questions[' + i + '][' + field + ']' + (field === 'options' ? '[]' : '');
                });
                card.querySelector('[data-q-num]').textContent = i + 1;
                card.querySelector('[data-move="-1"]').disabled = i === 0;
                card.querySelector('[data-move="1"]').disabled = i === all.length - 1;
                card.querySelectorAll('[data-opt] input').forEach(function (input, n) {
                    input.placeholder = 'Option ' + (n + 1);
                    input.setAttribute('aria-label', 'Option ' + (n + 1));
                });
            });
            if (count) count.textContent = all.length + (all.length === 1 ? ' question' : ' questions');
        }

        function setupCard(card) {
            sortable(card.querySelector('[data-options]'), '[data-opt]', 'opt', reindex);
        }

        function newCard(after, type) {
            var card = template.content.firstElementChild.cloneNode(true);
            if (type) { card.dataset.type = type; card.querySelector('[data-type-select]').value = type; }
            list.insertBefore(card, after ? after.nextSibling : null);
            setupCard(card);
            reindex();
            card.querySelector('.qb-prompt').focus();
            card.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            return card;
        }

        function addOption(card, afterOpt) {
            var options = card.querySelector('[data-options]');
            var source = options.querySelector('[data-opt]');
            var opt = source.cloneNode(true);
            opt.querySelector('input').value = '';
            options.insertBefore(opt, afterOpt ? afterOpt.nextSibling : null);
            reindex();
            opt.querySelector('input').focus();
        }

        function removeOption(opt) {
            var card = opt.closest('[data-q]');
            var options = card.querySelectorAll('[data-opt]');
            if (options.length <= 1) { opt.querySelector('input').value = ''; return null; }
            var prev = opt.previousElementSibling || opt.nextElementSibling;
            opt.remove();
            reindex();
            return prev;
        }

        root.addEventListener('click', function (e) {
            var btn = e.target.closest('button');
            if (!btn || !root.contains(btn)) return;
            var card = btn.closest('[data-q]');

            if (btn.hasAttribute('data-add-q')) {
                var last = cards().pop();
                newCard(last, last ? last.dataset.type : null);
            } else if (btn.hasAttribute('data-add-opt')) {
                addOption(card, null);
            } else if (btn.hasAttribute('data-remove-opt')) {
                var next = removeOption(btn.closest('[data-opt]'));
                if (next) next.querySelector('input').focus();
            } else if (btn.hasAttribute('data-duplicate')) {
                var copy = card.cloneNode(true);
                // cloneNode copies attributes, not live values of selects.
                copy.querySelector('[data-type-select]').value = card.querySelector('[data-type-select]').value;
                copy.classList.remove('has-error');
                copy.querySelectorAll('.qb-error').forEach(function (el) { el.remove(); });
                list.insertBefore(copy, card.nextSibling);
                setupCard(copy);
                reindex();
                copy.querySelector('.qb-prompt').focus();
            } else if (btn.hasAttribute('data-delete')) {
                var focusNext = card.nextElementSibling || card.previousElementSibling;
                card.remove();
                if (!cards().length) { newCard(null); return; }
                reindex();
                if (focusNext) focusNext.querySelector('.qb-prompt').focus();
            } else if (btn.hasAttribute('data-move')) {
                var dir = parseInt(btn.getAttribute('data-move'), 10);
                if (dir < 0 && card.previousElementSibling) list.insertBefore(card, card.previousElementSibling);
                if (dir > 0 && card.nextElementSibling) list.insertBefore(card.nextElementSibling, card);
                reindex();
                var same = card.querySelector('[data-move="' + dir + '"]');
                (same.disabled ? card.querySelector('[data-move="' + (-dir) + '"]') : same).focus();
            }
        });

        root.addEventListener('change', function (e) {
            if (!e.target.matches('[data-type-select]')) return;
            var card = e.target.closest('[data-q]');
            card.dataset.type = e.target.value;
            if (CHOICE_TYPES.indexOf(e.target.value) !== -1) {
                var first = card.querySelector('[data-opt] input');
                if (first && !first.value) first.focus();
            }
        });

        // Like Google Forms: Enter in an option adds the next one; Backspace in an empty one removes it.
        root.addEventListener('keydown', function (e) {
            var input = e.target.closest('[data-opt] input');
            if (input) {
                var opt = input.closest('[data-opt]');
                if (e.key === 'Enter') { e.preventDefault(); addOption(opt.closest('[data-q]'), opt); }
                else if (e.key === 'Backspace' && input.value === '' && opt.parentElement.children.length > 1) {
                    e.preventDefault();
                    var prev = removeOption(opt);
                    if (prev) prev.querySelector('input').focus();
                }
                return;
            }
            // Enter in a question title should not submit the whole survey.
            if (e.key === 'Enter' && e.target.matches('.qb-prompt, .qb-help')) e.preventDefault();
        });

        sortable(list, '[data-q]', 'q', reindex);
        cards().forEach(setupCard);
        reindex();
        var form = root.closest('form');
        if (form) form.addEventListener('submit', reindex);
    }

    document.querySelectorAll('[data-survey-builder]').forEach(initBuilder);
})();
</script>
