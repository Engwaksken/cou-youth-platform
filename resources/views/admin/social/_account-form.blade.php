@php
    $editing = (bool) $account;
    $formId = 'social-account-'.($editing ? $account->id : 'new');
    $platform = old('platform', $account?->platform ?? 'facebook');
    $settings = $editing && is_array($account->settings) ? $account->settings : [];
    $saved = $editing && is_array($account->credentials) ? $account->credentials : [];
@endphp
{{-- The wrapper holds both tabs so the platform picker can show/hide the key sections. --}}
<div id="{{ $formId }}" data-social-account-form>
<x-admin.form-tabs :prefix="$formId" :tabs="['account' => 'Account', 'keys' => 'API keys']">
<x-admin.form-tab name="account">
<div class="form-grid">
    <label>Platform
        <select name="platform" required data-platform-select>
            @foreach(\App\Models\SocialAccount::PLATFORMS as $key => $meta)
                <option value="{{ $key }}" @selected($platform === $key)>{{ $meta['label'] }}{{ $meta['publish'] ? '' : ' (link only)' }}</option>
            @endforeach
        </select>
    </label>
    <label>Account name
        <input type="text" name="name" value="{{ old('name', $account?->name) }}" maxlength="120" required placeholder="e.g. COU Youth Facebook">
    </label>
    <label>Handle
        <input type="text" name="handle" value="{{ old('handle', $account?->handle) }}" maxlength="120" placeholder="e.g. @couyouth">
    </label>
    <label>Profile link
        <input type="url" name="profile_url" value="{{ old('profile_url', $account?->profile_url) }}" maxlength="500" placeholder="https://facebook.com/couyouth">
    </label>
    <label>Order
        <input type="number" name="sort_order" value="{{ old('sort_order', $account?->sort_order ?? 0) }}" min="0" max="65535" placeholder="e.g. 1">
    </label>

    <div class="span-2 social-toggles">
        <label class="social-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account?->is_active ?? true))><span><strong>Active</strong><small>Offer this account when posting.</small></span></label>
        <label class="social-check"><input type="checkbox" name="show_in_footer" value="1" @checked(old('show_in_footer', $account?->show_in_footer ?? true))><span><strong>Show in website footer</strong><small>Needs a profile link.</small></span></label>
    </div>
</div>
</x-admin.form-tab>
<x-admin.form-tab name="keys">
<div class="form-grid">

    @foreach(\App\Services\Social\SocialPublisher::DRIVERS as $key => $driver)
        <div class="span-2 social-keys" data-platform-keys="{{ $key }}" @if($platform !== $key) hidden @endif>
            <h3><i class="{{ \App\Models\SocialAccount::PLATFORMS[$key]['icon'] }}"></i> {{ \App\Models\SocialAccount::PLATFORMS[$key]['label'] }} keys</h3>
            <div class="form-grid">
                @foreach($driver::credentialFields() as $field => $label)
                    @php $isSecret = ! in_array($field, ['page_id', 'ig_user_id', 'organization_id', 'chat_id'], true); @endphp
                    <label>{{ $label }}
                        <input type="{{ $isSecret ? 'password' : 'text' }}" name="credentials[{{ $field }}]" autocomplete="new-password"
                            value="{{ $isSecret ? '' : ($editing && $account->platform === $key ? ($saved[$field] ?? '') : '') }}"
                            placeholder="{{ $isSecret && $editing && $account->platform === $key && !empty($saved[$field]) ? 'Saved. Leave blank to keep it' : $label }}">
                    </label>
                @endforeach
                @if(in_array($key, ['facebook', 'instagram'], true))
                    <label>Graph API version <span class="muted">(optional)</span>
                        <input type="text" name="graph_version" value="{{ old('graph_version', $settings['graph_version'] ?? '') }}" placeholder="Blank uses your app's default">
                    </label>
                @elseif($key === 'linkedin')
                    <label>LinkedIn API version <span class="muted">(optional)</span>
                        <input type="text" name="api_version" value="{{ old('api_version', $settings['api_version'] ?? '') }}" placeholder="e.g. {{ now()->subMonths(2)->format('Ym') }}">
                    </label>
                @endif
            </div>
        </div>
    @endforeach

    <div class="span-2 social-keys" data-platform-keys="link-only" @if(\App\Models\SocialAccount::PLATFORMS[$platform]['publish'] ?? false) hidden @endif>
        <p class="muted"><i class="fas fa-link"></i> This platform has no general posting API. It is listed with a link in the website footer.</p>
    </div>
</div>
</x-admin.form-tab>
</x-admin.form-tabs>
</div>
<div class="modal-actions">
    <button type="button" class="btn btn-light" data-close-modal><i class="fas fa-xmark"></i> Cancel</button>
    <button type="submit" class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save account</button>
</div>
@once
<style>.social-keys{border-top:1px solid var(--border);padding-top:12px}.social-keys h3{margin:0 0 10px;font-size:.95rem}.social-keys[hidden]{display:none!important}.social-toggles{display:grid;grid-template-columns:1fr 1fr;gap:10px}.social-toggles .social-check{display:flex;align-items:flex-start;gap:10px;padding:10px;border:1px solid var(--border);border-radius:10px}.social-toggles .social-check input{width:auto!important;margin:3px 0 0}.social-toggles span{display:flex;flex-direction:column}.social-toggles small{color:var(--muted);font-weight:400}@media(max-width:700px){.social-toggles{grid-template-columns:1fr}}</style>
<script>
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-platform-select]');
    if (!select) return;
    const form = select.closest('[data-social-account-form]');
    const publishing = @json(\App\Models\SocialAccount::publishingPlatforms());
    form.querySelectorAll('[data-platform-keys]').forEach((section) => {
        const key = section.dataset.platformKeys;
        const show = key === 'link-only' ? !publishing.includes(select.value) : key === select.value;
        section.hidden = !show;
        // Hidden key fields are not sent, so another platform's keys never get saved.
        section.querySelectorAll('input').forEach((input) => { input.disabled = !show; });
    });
});
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-platform-keys][hidden] input').forEach((input) => { input.disabled = true; });
});
</script>
@endonce
