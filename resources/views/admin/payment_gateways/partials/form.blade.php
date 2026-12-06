@php
    $editing = isset($gateway) && $gateway;
    $settings = is_array($settings ?? null) ? $settings : [];
    $credentials = $editing && is_array($gateway->credentials ?? null) ? $gateway->credentials : [];
    $credentialsConfigured = $editing && ! empty($credentials);
    $webhookSecretConfigured = $editing && (
        ! empty($credentials['webhook_secret'] ?? null)
        || ! empty($settings['webhook_secret'] ?? null)
    );
    $provider = old('provider', $editing ? $gateway->provider : 'mtn_momo');
    if (! array_key_exists($provider, \App\Support\PaymentProviders::PROVIDERS)) {
        $provider = 'http';
    }
    $formKey = 'gateway-'.($editing ? $gateway->id : 'new');
    $webhookBase = url('/api/v1/payments/webhooks');
    // A secret field shows "saved" when the gateway already has a value for it.
    $savedHint = fn (string $field, string $fallback) => ! empty($credentials[$field] ?? null) ? 'Saved. Leave blank to keep it' : $fallback;
@endphp

<div class="gateway-form" data-gateway-form data-webhook-base="{{ $webhookBase }}">
<x-admin.form-tabs :prefix="$formKey" :tabs="['general' => 'General', 'credentials' => 'Credentials', 'endpoints' => 'Endpoints & status']">
<x-admin.form-tab name="general">
<div class="form-grid gateway-form-grid">
    <label>
        Gateway name
        <input type="text" name="name" value="{{ old('name', $editing ? $gateway->name : '') }}" maxlength="120" required placeholder="e.g. MTN Mobile Money">
    </label>

    <label>
        Provider
        <select name="provider" required data-provider-select>
            @foreach(\App\Support\PaymentProviders::PROVIDERS as $key => $meta)
                <option value="{{ $key }}" @selected($provider === $key)>{{ $meta['label'] }}</option>
            @endforeach
        </select>
    </label>

    <label>
        Slug
        <input type="text" name="slug" value="{{ old('slug', $editing ? $gateway->slug : '') }}" maxlength="120" placeholder="Generated from name when blank" data-slug-input>
    </label>

    <label>
        Currency
        <input type="text" name="currency" value="{{ old('currency', $editing ? strtoupper($gateway->currency) : 'UGX') }}" maxlength="3" minlength="3" required placeholder="UGX">
    </label>

    <label data-field="country">
        Country code
        <input type="text" name="country" value="{{ old('country', $settings['country'] ?? 'UG') }}" maxlength="2" minlength="2" placeholder="UG">
    </label>

    <label>
        Sort order
        <input placeholder="e.g. 1" type="number" name="sort_order" value="{{ old('sort_order', $editing ? (int) $gateway->sort_order : 0) }}" min="0" max="65535" step="1">
    </label>

    <label>
        Timeout (seconds)
        <input placeholder="e.g. 30" type="number" name="timeout" value="{{ old('timeout', $settings['timeout'] ?? 30) }}" min="5" max="120" step="1">
    </label>

    <label data-field="target_environment">
        Target environment
        <input type="text" name="target_environment" value="{{ old('target_environment', $settings['target_environment'] ?? ($editing && !$gateway->is_test_mode ? '' : 'sandbox')) }}" placeholder="sandbox, or the live environment MTN gave you (e.g. mtnuganda)">
    </label>

    <label data-field="charges_category">
        Who pays ioTec's charges
        @php $charges = old('charges_category', $settings['charges_category'] ?? 'ChargeWallet'); @endphp
        <select name="charges_category">
            <option value="ChargeWallet" @selected($charges === 'ChargeWallet')>Church wallet pays the charges</option>
            <option value="ChargeCustomer" @selected($charges === 'ChargeCustomer')>Giver pays the charges</option>
        </select>
    </label>

    <label class="span-2" data-field="test_outcome">
        Test outcome
        @php $outcome = old('test_outcome', $settings['test_outcome'] ?? 'success'); @endphp
        <select name="test_outcome">
            @foreach(\App\Services\Payments\Drivers\TestGatewayDriver::OUTCOMES as $key => $label)
                <option value="{{ $key }}" @selected($outcome === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <small>Only admins see a test gateway, so youth can't pay into it. Sign in as an admin on the portal or the app to try giving. No money moves and nothing counts as money raised.</small>
    </label>

    <div class="span-2 gateway-form-section" data-field="merchant_code">
        <h3><i class="fas fa-mobile-screen-button"></i> Merchant code</h3>
        <p>Members pay to this merchant code from their phone (e.g. MTN MoMoPay or Airtel Pay), then enter the transaction ID from their SMS.</p>
    </div>
    <label data-field="merchant_network">
        Network / service
        <input type="text" name="merchant_network" value="{{ old('merchant_network', $settings['merchant_network'] ?? '') }}" maxlength="80" placeholder="e.g. MTN MoMoPay" list="merchant-networks-{{ $formKey }}">
        <datalist id="merchant-networks-{{ $formKey }}"><option value="MTN MoMoPay"><option value="Airtel Money Pay"><option value="MTN MoMoPay / Airtel Pay"></datalist>
    </label>
    <label data-field="merchant_code">
        Merchant code
        <input type="text" name="merchant_code" value="{{ old('merchant_code', $settings['merchant_code'] ?? '') }}" maxlength="60" placeholder="e.g. 123456">
    </label>
    <label data-field="merchant_name">
        Merchant name (as shown on the phone)
        <input type="text" name="merchant_name" value="{{ old('merchant_name', $settings['merchant_name'] ?? '') }}" maxlength="120" placeholder="e.g. COU Youth Ministry">
    </label>
    <label data-field="merchant_ussd">
        USSD code to dial (optional)
        <input type="text" name="merchant_ussd" value="{{ old('merchant_ussd', $settings['merchant_ussd'] ?? '') }}" maxlength="60" placeholder="e.g. *165*3*123456#">
        <small>On phones, members can tap it to dial.</small>
    </label>

    <div class="span-2 gateway-form-section" data-field="bank_account_number">
        <h3><i class="fas fa-building-columns"></i> Bank account</h3>
        <p>For bank deposits and transfers. Members enter the deposit slip or transfer reference.</p>
    </div>
    <label data-field="bank_name">
        Bank
        <input type="text" name="bank_name" value="{{ old('bank_name', $settings['bank_name'] ?? '') }}" maxlength="120" placeholder="e.g. Stanbic Bank Uganda">
    </label>
    <label data-field="bank_account_name">
        Account name
        <input type="text" name="bank_account_name" value="{{ old('bank_account_name', $settings['bank_account_name'] ?? '') }}" maxlength="160" placeholder="e.g. Church of Uganda Youth Ministry">
    </label>
    <label data-field="bank_account_number">
        Account number
        <input type="text" name="bank_account_number" value="{{ old('bank_account_number', $settings['bank_account_number'] ?? '') }}" maxlength="60" placeholder="e.g. 9030012345678">
    </label>
    <label data-field="bank_branch">
        Branch
        <input type="text" name="bank_branch" value="{{ old('bank_branch', $settings['bank_branch'] ?? '') }}" maxlength="120" placeholder="e.g. Kampala Road">
    </label>
    <label data-field="bank_swift">
        SWIFT / BIC (for transfers from abroad, optional)
        <input type="text" name="bank_swift" value="{{ old('bank_swift', $settings['bank_swift'] ?? '') }}" maxlength="20" placeholder="e.g. SBICUGKX">
    </label>
    <label class="span-2" data-field="payment_instructions">
        Extra instructions for members (optional)
        <textarea name="payment_instructions" rows="3" maxlength="2000" placeholder="e.g. Use your name as the payment reason. Payments are confirmed within 2 working days.">{{ old('payment_instructions', $settings['payment_instructions'] ?? '') }}</textarea>
        <small>Fill in the merchant code, the bank account, or both. Payments stay "Awaiting confirmation" until you confirm them in Donations.</small>
    </label>

    <label class="span-2" data-field="base_url">
        Base URL
        <input type="url" name="base_url" value="{{ old('base_url', $settings['base_url'] ?? '') }}" placeholder="Leave blank to use the default" data-base-url>
        <small data-base-hint></small>
    </label>

    <div class="span-2 gateway-toggle-row">
        <label class="gateway-toggle">
            <input type="checkbox" name="is_test_mode" value="1" @checked(old('is_test_mode', $editing ? $gateway->is_test_mode : true)) data-test-mode>
            <span><strong>Test mode</strong><small>Use sandbox or non-production credentials.</small></span>
        </label>

        <label class="gateway-toggle">
            <input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $editing ? $gateway->is_enabled : true))>
            <span><strong>Enabled</strong><small>Allow this gateway to be used by the platform.</small></span>
        </label>
    </div>
</div>
</x-admin.form-tab>

<x-admin.form-tab name="credentials">
<div class="form-grid gateway-form-grid">
    <div class="span-2 gateway-form-section gateway-first-section">
        <h3><i class="fas fa-key"></i> <span data-provider-name></span> credentials</h3>
        <p>{{ $editing ? 'Leave secret fields blank to keep credentials already saved.' : 'Credentials are encrypted before they are stored.' }}</p>
    </div>

    <label data-field="subscription_key">
        <span data-label-for="subscription_key">Subscription key</span>
        <input type="password" name="subscription_key" autocomplete="new-password" placeholder="{{ $savedHint('subscription_key', 'Collections subscription key') }}">
    </label>

    <label data-field="api_user">
        <span data-label-for="api_user">API User</span>
        <input type="password" name="api_user" autocomplete="new-password" placeholder="{{ $savedHint('api_user', 'API User UUID') }}">
    </label>

    <label data-field="api_key">
        <span data-label-for="api_key">API key</span>
        <input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $savedHint('api_key', 'Enter the API key') }}">
    </label>

    <label data-field="api_secret">
        <span data-label-for="api_secret">API secret</span>
        <input type="password" name="api_secret" autocomplete="new-password" placeholder="{{ $savedHint('api_secret', 'Enter the API secret') }}">
    </label>

    <label data-field="client_id">
        <span data-label-for="client_id">Client ID</span>
        <input type="password" name="client_id" autocomplete="new-password" placeholder="{{ $savedHint('client_id', 'Client ID') }}">
    </label>

    <label data-field="client_secret">
        <span data-label-for="client_secret">Client Secret</span>
        <input type="password" name="client_secret" autocomplete="new-password" placeholder="{{ $savedHint('client_secret', 'Client Secret') }}">
    </label>

    <label class="span-2" data-field="wallet_id">
        ioTec wallet ID
        <input type="password" name="wallet_id" autocomplete="new-password" placeholder="{{ $savedHint('wallet_id', 'e.g. 5e83b187-801e-410e-b76e-f491928547e0') }}">
        <small>The wallet that receives the money. Copy its ID from the wallet page in the ioTec Pay portal. Test numbers: 0111777771 succeeds, 0111777991 fails.</small>
    </label>

    @if($credentialsConfigured)
        <div class="span-2 gateway-secret-hint"><i class="fas fa-lock"></i> Encrypted provider credentials are already configured. Blank secret fields do not erase them.</div>
    @endif
</div>
</x-admin.form-tab>

<x-admin.form-tab name="endpoints">
<div class="form-grid gateway-form-grid">
    <div class="span-2 gateway-form-section gateway-first-section" data-endpoints-section>
        <h3><i class="fas fa-route"></i> Provider addresses the platform calls</h3>
        <p>Built in for <span data-provider-name></span>. Change them through the Base URL on the General tab if your provider gave you a different one.</p>
        <dl class="gateway-endpoints" data-endpoints></dl>
    </div>

    <label class="span-2" data-field="initialize_url">
        Initialise / checkout URL
        <input type="url" name="initialize_url" value="{{ old('initialize_url', $settings['initialize_url'] ?? '') }}" placeholder="https://provider.example.com/payments">
        <small>The platform POSTs each gift here (reference, amount, currency, customer). A "checkout_url" in the reply sends the giver to the provider's payment page.</small>
    </label>

    <label class="span-2" data-field="status_url">
        Status URL
        <input type="url" name="status_url" value="{{ old('status_url', $settings['status_url'] ?? '') }}" placeholder="https://provider.example.com/payments/{reference}">
        <small>The platform GETs this to check a payment. Put {reference} where the gift reference goes; without it, ?reference=… is added. The reply's "status" (e.g. SUCCESSFUL, FAILED, PENDING) updates the gift.</small>
    </label>

    <div class="span-2 gateway-form-section">
        <h3><i class="fas fa-link"></i> Callbacks to this platform</h3>
        <p>The provider tells the platform about payments at this address. Paste <strong>exactly this</strong> into the provider's portal (for ioTec: wallet → Settings → Callback URLs, category Collection), then save this gateway before testing.</p>
        <div class="gateway-webhook-row">
            <code class="gateway-webhook" data-webhook-address></code>
            <button type="button" class="btn btn-light btn-sm" data-copy-webhook><i class="fas fa-copy"></i> Copy</button>
        </div>
        @if($editing && ! $gateway->is_enabled)
            <p class="gateway-webhook-warning"><i class="fas fa-triangle-exclamation"></i> This gateway is turned off, so callbacks to it are refused (HTTP 404). Turn it on before testing the callback.</p>
        @endif
        <p data-verification></p>
    </div>

    <label class="span-2" data-field="callback_url">
        <span data-label-for="callback_url">Callback URL</span>
        <input type="url" name="callback_url" value="{{ old('callback_url', $settings['callback_url'] ?? '') }}" placeholder="Usually the address shown above" data-callback-input>
    </label>

    <label class="span-2" data-field="webhook_url">
        Webhook URL
        <input type="url" name="webhook_url" value="{{ old('webhook_url', $settings['webhook_url'] ?? '') }}" placeholder="Usually the address shown above">
    </label>

    <label class="span-2" data-field="webhook_secret">
        Webhook secret
        <input type="password" name="webhook_secret" autocomplete="new-password" placeholder="{{ $webhookSecretConfigured ? 'Leave blank to keep the encrypted webhook secret' : 'Shared secret used to sign webhooks' }}">
        @if($webhookSecretConfigured)
            <small class="gateway-secret-hint"><i class="fas fa-lock"></i> An encrypted webhook secret is configured.</small>
        @endif
    </label>
</div>
</x-admin.form-tab>
</x-admin.form-tabs>
</div>

<div class="modal-actions">
    <button type="button" class="btn btn-light" data-close-modal><i class="fas fa-xmark"></i> Cancel</button>
    <button type="submit" class="btn btn-primary"><i class="fas {{ $submitIcon ?? 'fa-floppy-disk' }}"></i> {{ $submitLabel ?? 'Save Gateway' }}</button>
</div>

@once
<style>.gateway-webhook-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.gateway-webhook-row .gateway-webhook{flex:1;min-width:0;word-break:break-all}.gateway-webhook-warning{color:#b42318;background:#fef3f2;border:1px solid #fecdca;border-radius:10px;padding:8px 10px;margin-top:8px}</style>
<style>
    .gateway-form-section { border-top:1px solid var(--border); padding-top:14px; margin-top:4px; }
    .gateway-form-section.gateway-first-section { border-top:0; padding-top:0; margin-top:0; }
    .gateway-form-section h3 { margin:0; font-size:0.9375rem; color:var(--text); }
    .gateway-form-section h3 i { color:var(--primary); margin-right:6px; }
    .gateway-form-section p { margin:5px 0 0; color:var(--muted); font-size:0.75rem; font-weight:400; }
    .gateway-toggle-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    .gateway-toggle { display:flex; align-items:flex-start; gap:10px; border:1px solid var(--border); border-radius:10px; padding:12px; background:#fafafa; cursor:pointer; }
    .gateway-toggle input { width:auto !important; margin:3px 0 0 !important; }
    .gateway-toggle strong,.gateway-toggle small { display:block; }
    .gateway-toggle small { color:var(--muted); font-weight:400; margin-top:3px; line-height:1.4; }
    .gateway-secret-hint { display:block; margin-top:6px; color:var(--muted); font-weight:400; }
    .gateway-form small { font-weight:400; color:var(--muted); line-height:1.4; }
    .gateway-form [data-field][hidden], .gateway-form [data-endpoints-section][hidden] { display:none !important; }
    .gateway-endpoints { display:grid; grid-template-columns:max-content minmax(0,1fr); gap:6px 14px; margin:10px 0 0; font-size:.8rem; }
    .gateway-endpoints dt { font-weight:700; color:var(--text); }
    .gateway-endpoints dd { margin:0; font-family:ui-monospace,Consolas,monospace; overflow-wrap:anywhere; color:var(--muted); }
    .gateway-webhook { display:block; margin:6px 0; padding:8px 10px; border-radius:8px; background:#f4f2f8; font-size:.8rem; overflow-wrap:anywhere; }
    @media(max-width:700px){ .gateway-toggle-row{grid-template-columns:1fr;} .gateway-endpoints{grid-template-columns:1fr} }
</style>
<script>
(function () {
    const providers = @json(\App\Support\PaymentProviders::forBrowser());
    const labels = @json(collect(\App\Support\PaymentProviders::PROVIDERS)->map(fn ($p) => $p['label']));
    const defaults = { api_key: 'API key', api_secret: 'API secret', client_id: 'Client ID', client_secret: 'Client Secret', subscription_key: 'Subscription key', api_user: 'API User', callback_url: 'Callback URL' };

    function slugify(value) {
        return value.toLowerCase().normalize('NFKD').replace(/[^\w\s-]/g, '').trim().replace(/[\s_-]+/g, '-').replace(/^-+|-+$/g, '');
    }

    function apply(form) {
        const key = form.querySelector('[data-provider-select]').value;
        const config = providers[key] || providers.http;
        const testMode = form.querySelector('[data-test-mode]')?.checked;

        // Show only this provider's fields; hidden ones are disabled so they are not sent.
        form.querySelectorAll('[data-field]').forEach((field) => {
            const show = config.fields.includes(field.dataset.field);
            field.hidden = !show;
            field.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !show; });
        });
        form.querySelectorAll('[data-label-for]').forEach((label) => {
            label.textContent = config.labels[label.dataset.labelFor] || defaults[label.dataset.labelFor] || label.textContent;
        });
        form.querySelectorAll('[data-provider-name]').forEach((el) => { el.textContent = labels[key] || key; });

        // Base URL default and the provider addresses built from it.
        const baseInput = form.querySelector('[data-base-url]');
        const fallback = config.base_urls ? (testMode ? config.base_urls.test : config.base_urls.live) : '';
        const base = (baseInput?.value.trim() || fallback).replace(/\/+$/, '');
        const hint = form.querySelector('[data-base-hint]');
        if (hint) {
            hint.textContent = fallback
                ? 'Blank uses ' + fallback + (testMode ? ' (test mode).' : '.')
                : (config.base_urls ? 'Required in live mode: enter the production URL your provider gave you.' : '');
        }
        if (baseInput) baseInput.placeholder = fallback || 'https://provider-api.example.com';

        const section = form.querySelector('[data-endpoints-section]');
        const list = form.querySelector('[data-endpoints]');
        const endpoints = Object.entries(config.endpoints || {});
        section.hidden = endpoints.length === 0;
        list.replaceChildren(...endpoints.flatMap(([name, template]) => {
            const dt = document.createElement('dt'); dt.textContent = name;
            const dd = document.createElement('dd'); dd.textContent = base ? template.replace('{base}', base) : template.replace('{base}', '(set the Base URL)');
            return [dt, dd];
        }));

        // The platform's own callback address for this gateway.
        const slugInput = form.querySelector('[data-slug-input]');
        const nameInput = form.querySelector('[name="name"]');
        const slug = slugify(slugInput?.value || nameInput?.value || '') || '{gateway-slug}';
        const address = form.dataset.webhookBase + '/' + slug;
        form.querySelector('[data-webhook-address]').textContent = address;
        form.querySelector('[data-verification]').textContent = config.verification || '';
        const callback = form.querySelector('[data-callback-input]');
        if (callback) callback.placeholder = address;
    }

    function init() {
        document.querySelectorAll('[data-gateway-form]').forEach((form) => {
            form.querySelector('[data-copy-webhook]')?.addEventListener('click', (event) => {
                const text = form.querySelector('[data-webhook-address]').textContent.trim();
                const button = event.currentTarget;
                const done = () => { button.innerHTML = '<i class="fas fa-check"></i> Copied'; setTimeout(() => { button.innerHTML = '<i class="fas fa-copy"></i> Copy'; }, 1800); };
                if (navigator.clipboard) navigator.clipboard.writeText(text).then(done); else { const r = document.createRange(); r.selectNodeContents(form.querySelector('[data-webhook-address]')); getSelection().removeAllRanges(); getSelection().addRange(r); document.execCommand('copy'); done(); }
            });
            apply(form);
            form.addEventListener('change', () => apply(form));
            form.addEventListener('input', (event) => {
                if (event.target.matches('[data-base-url], [data-slug-input], [name="name"]')) apply(form);
            });
        });
    }

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
})();
</script>
@endonce
