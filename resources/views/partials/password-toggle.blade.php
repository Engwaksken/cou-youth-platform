{{-- Adds a show/hide eye button to every password field on the page.
     Fields that already have their own toggle, or carry data-no-eye, are left alone. --}}
<style>
    .pw-eye-wrap{position:relative;display:block;max-width:100%}
    .pw-eye-wrap.is-inline{display:inline-block}
    .pw-eye-wrap > input{padding-right:44px!important}
    .pw-eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;padding:0;margin:0;border:0;border-radius:8px;background:transparent;color:#667085;cursor:pointer;line-height:1;min-height:0;box-shadow:none}
    .pw-eye:hover,.pw-eye:focus-visible{color:#4b2e83;background:rgba(75,46,131,.08)}
    .pw-eye:focus-visible{outline:2px solid #4b2e83;outline-offset:1px}
</style>
<script>
(function () {
    var OWN_TOGGLE = '.password-toggle,.pw-toggle,[data-pw-toggle],.pw-eye';

    function enhance(input) {
        if (input.dataset.eye || input.hasAttribute('data-no-eye')) return;
        input.dataset.eye = '1';

        var parent = input.parentElement;
        if (!parent || parent.querySelector(OWN_TOGGLE)) return;

        var style = window.getComputedStyle(input);
        var wrap = document.createElement('span');
        wrap.className = 'pw-eye-wrap' + (style.display === 'block' ? '' : ' is-inline');
        // Move the field's vertical spacing onto the wrapper so the eye stays centred on the field.
        wrap.style.marginTop = style.marginTop;
        wrap.style.marginBottom = style.marginBottom;
        input.style.marginTop = '0';
        input.style.marginBottom = '0';
        parent.insertBefore(wrap, input);
        wrap.appendChild(input);

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'pw-eye';
        button.setAttribute('aria-label', 'Show password');
        button.setAttribute('aria-pressed', 'false');
        button.innerHTML = '<i class="fas fa-eye" aria-hidden="true"></i>';
        button.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(show));
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            var icon = button.querySelector('i');
            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);
            input.focus();
        });
        wrap.appendChild(button);
    }

    function scan(root) {
        if (root.matches && root.matches('input[type=password]')) enhance(root);
        if (root.querySelectorAll) root.querySelectorAll('input[type=password]').forEach(enhance);
    }

    function start() {
        scan(document);
        // Catch fields added later, such as modals and dynamically built forms.
        new MutationObserver(function (mutations) {
            mutations.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) scan(n); }); });
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
</script>
