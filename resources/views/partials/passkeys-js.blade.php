{{--
    Passkey (WebAuthn) helpers: sign in, confirm and add a passkey with the
    device's fingerprint, face or screen lock. Biometric data never leaves the
    device; the browser only returns a signature for the server's challenge.
    Elements with data-passkey="login|confirm|register" are wired up here.
--}}
<script>
(function () {
    if (window.CouPasskeys) return;

    const b64urlToBuf = (value) => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
        return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0)).buffer;
    };
    const bufToB64url = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());

    async function call(method, url, body) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest'},
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await response.json().catch(() => ({}));
        if (response.status === 423 && data.confirm_url) {
            window.location.href = data.confirm_url;
            throw new Error('Confirm it is you first.');
        }
        if (!response.ok) {
            const firstError = data.errors ? Object.values(data.errors)[0] : null;
            throw new Error((Array.isArray(firstError) ? firstError[0] : firstError) || data.message || 'Something went wrong. Please try again.');
        }
        return data;
    }

    function requestOptions(options) {
        if (window.PublicKeyCredential && PublicKeyCredential.parseRequestOptionsFromJSON) {
            return PublicKeyCredential.parseRequestOptionsFromJSON(options);
        }
        return Object.assign({}, options, {
            challenge: b64urlToBuf(options.challenge),
            allowCredentials: (options.allowCredentials || []).map((c) => Object.assign({}, c, {id: b64urlToBuf(c.id)})),
        });
    }

    function creationOptions(options) {
        if (window.PublicKeyCredential && PublicKeyCredential.parseCreationOptionsFromJSON) {
            return PublicKeyCredential.parseCreationOptionsFromJSON(options);
        }
        return Object.assign({}, options, {
            challenge: b64urlToBuf(options.challenge),
            user: Object.assign({}, options.user, {id: b64urlToBuf(options.user.id)}),
            excludeCredentials: (options.excludeCredentials || []).map((c) => Object.assign({}, c, {id: b64urlToBuf(c.id)})),
        });
    }

    function serialise(credential) {
        if (typeof credential.toJSON === 'function') return credential.toJSON();
        const r = credential.response;
        const response = {clientDataJSON: bufToB64url(r.clientDataJSON)};
        if (r.attestationObject) {
            response.attestationObject = bufToB64url(r.attestationObject);
            response.transports = typeof r.getTransports === 'function' ? r.getTransports() : [];
        } else {
            response.authenticatorData = bufToB64url(r.authenticatorData);
            response.signature = bufToB64url(r.signature);
            response.userHandle = r.userHandle ? bufToB64url(r.userHandle) : null;
        }
        return {
            id: credential.id,
            rawId: bufToB64url(credential.rawId),
            type: credential.type,
            response,
            clientExtensionResults: credential.getClientExtensionResults ? credential.getClientExtensionResults() : {},
            authenticatorAttachment: credential.authenticatorAttachment || null,
        };
    }

    async function verify(optionsUrl, submitUrl, extra) {
        const {options} = await call('GET', optionsUrl);
        const credential = await navigator.credentials.get({publicKey: requestOptions(options)});
        return call('POST', submitUrl, Object.assign({credential: serialise(credential)}, extra || {}));
    }

    window.CouPasskeys = {
        supported: () => !!(window.PublicKeyCredential && navigator.credentials),
        login: (remember) => verify(@json(route('passkey.login-options')), @json(route('passkey.login')), {remember: !!remember}),
        confirm: () => verify(@json(route('passkey.confirm-options')), @json(route('passkey.confirm'))),
        async register(name) {
            const {options} = await call('GET', @json(route('passkey.registration-options')));
            const credential = await navigator.credentials.create({publicKey: creationOptions(options)});
            return call('POST', @json(route('passkey.store')), {name, credential: serialise(credential)});
        },
    };

    const friendly = (error) => error && error.name === 'NotAllowedError'
        ? 'The fingerprint or face check was cancelled or timed out.'
        : (error && error.message) || 'Passkey sign-in did not work. Use your code or password instead.';

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-passkey]').forEach((button) => {
            const status = document.getElementById(button.dataset.passkeyStatus || '');
            if (!window.CouPasskeys.supported()) {
                button.hidden = true;
                return;
            }
            button.addEventListener('click', async () => {
                button.disabled = true;
                if (status) status.textContent = '';
                try {
                    const mode = button.dataset.passkey;
                    let result;
                    if (mode === 'register') {
                        const input = document.getElementById(button.dataset.passkeyName || '');
                        result = await window.CouPasskeys.register((input && input.value.trim()) || 'My device');
                        window.location.reload();
                        return;
                    }
                    result = mode === 'login'
                        ? await window.CouPasskeys.login(document.querySelector('input[name="remember"]')?.checked)
                        : await window.CouPasskeys.confirm();
                    window.location.href = result.redirect || '/';
                } catch (error) {
                    if (status) status.textContent = friendly(error);
                    button.disabled = false;
                }
            });
        });
    });
})();
</script>
