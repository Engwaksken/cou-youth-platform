@extends('admin.layout')
@section('title','Settings')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-gear"></i> Site Settings</h1><p>Manage branding, the mobile app, communication providers and backups from organised tabs.</p></div></div>

@php($brandDisplay = ['name' => \App\Services\Branding\BrandingService::shown('show_brand_name'), 'logo' => \App\Services\Branding\BrandingService::shown('show_brand_logo')])
<form id="siteSettingsForm" method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
@csrf @method('PUT')
<div data-tabs class="settings-tabs-wrap">
    <div class="tabs settings-tabs" role="tablist" aria-label="Site settings sections">
        <button type="button" class="tab active" data-tab-target="settings-branding"><i class="fas fa-palette"></i> Branding</button>
        <button type="button" class="tab" data-tab-target="settings-appearance"><i class="fas fa-swatchbook"></i> Appearance</button>
        <button type="button" class="tab" data-tab-target="settings-mobile-app"><i class="fas fa-mobile-screen-button"></i> Mobile App</button>
        <button type="button" class="tab" data-tab-target="settings-sms"><i class="fas fa-comment-sms"></i> SMS</button>
        <button type="button" class="tab" data-tab-target="settings-mail"><i class="fas fa-envelope"></i> Email</button>
        <button type="button" class="tab" data-tab-target="settings-backups"><i class="fas fa-database"></i> Backups</button>
    </div>

    <section id="settings-branding" class="tab-panel active">
        <div class="card settings-card">
            <div class="settings-section-head"><div><h2><i class="fas fa-palette"></i> Branding & Identity</h2><p>Control the name, tagline, mission and vision shown across the website and mobile app. Logo, favicon, colours and fonts are in the Appearance tab; the favicon (or the logo, when the favicon is small) is also used as the app icon.</p></div></div>
            <div class="form-grid">
                <label>System name<input name="system_name" maxlength="180" placeholder="Church of Uganda Youth Platform" value="{{ old('system_name', $settings['system_name'] ?? '') }}"><small>Full name, used in page titles, the footer, emails and the mobile app.</small></label>
                <label>Short name<input name="short_name" maxlength="60" placeholder="COU Youth Platform" value="{{ old('short_name', $settings['short_name'] ?? '') }}"><small>Shown in the website header and under app icons. Leave blank to use the system name.</small></label>
                <label class="span-2">Tagline<input name="tagline" maxlength="255" placeholder="Connecting Young People. Growing Disciples. Transforming Nations." value="{{ old('tagline', $settings['tagline'] ?? '') }}"><small>Shown in the website footer and the mobile app.</small></label>
                <fieldset class="span-2 brand-display">
                    <legend>Show on the website</legend>
                    <input type="hidden" name="show_brand_name" value="0">
                    <label class="inline-check"><input type="checkbox" name="show_brand_name" value="1" @checked(old('show_brand_name', $brandDisplay['name']))> Show the system name in the website header and footer</label>
                    <input type="hidden" name="show_brand_logo" value="0">
                    <label class="inline-check"><input type="checkbox" name="show_brand_logo" value="1" @checked(old('show_brand_logo', $brandDisplay['logo']))> Show the logo in the website header and footer</label>
                    <small>Turn one off when the logo already contains the name. The name still appears in browser tabs, emails and the mobile app.</small>
                </fieldset>
                <label class="span-2">Mission<textarea name="mission" rows="4" placeholder="Enter the ministry mission statement">{{ old('mission', $settings['mission'] ?? '') }}</textarea><small>Displayed in the mobile Annual Theme screen.</small></label>
                <label class="span-2">Vision<textarea name="vision" rows="4" placeholder="Enter the ministry vision statement">{{ old('vision', $settings['vision'] ?? '') }}</textarea><small>Displayed in the mobile Annual Theme screen.</small></label>
                <label>Church of Uganda logo<input type="file" name="cou_logo" accept="image/png,image/jpeg"><small>PNG or JPEG, up to 1.5 MB. Printed at the top left of every certificate, with the COU Youth logo (Appearance tab) at the top right.</small></label>
                <div class="brand-preview">
                    <span>Current Church of Uganda logo</span>
                    <div class="preview-row">
                        @if(!empty($settings['cou_logo']))
                            <div class="preview-box preview-logo"><img src="{{ asset('storage/'.$settings['cou_logo']) }}" alt="Current Church of Uganda logo"></div>
                            <label class="checkbox"><input type="checkbox" name="remove_cou_logo" value="1"> Remove</label>
                        @else
                            <div class="preview-box preview-logo preview-empty"><i class="fas fa-church"></i><small>No logo yet</small></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    @include('admin.settings._appearance')

    <section id="settings-mobile-app" class="tab-panel">
        <div class="card settings-card">
            <div class="settings-section-head"><div><h2><i class="fas fa-mobile-screen-button"></i> Mobile App</h2><p>Set the app's API address, package name and store links. Google Play and App Store buttons appear in the website footer and on the home page once a link is saved.</p></div></div>
            <div class="form-grid">
                <label class="span-2">Mobile app API address<input type="url" name="mobile_api_base_url" inputmode="url" autocapitalize="off" spellcheck="false" placeholder="https://couyp.kemmytech.com/api/v1" value="{{ old('mobile_api_base_url', $settings['mobile_api_base_url'] ?? '') }}"><small>Where installed apps send their requests. Apps check that the new address answers before switching, and keep their built-in address if it does not. Leave blank to use the address built into the app. <strong>/api/v1</strong> is added if missing.</small></label>
                <label class="span-2">Android package name<input name="android_package_name" placeholder="e.g. org.couyouth.app" autocapitalize="off" spellcheck="false" value="{{ old('android_package_name', $settings['android_package_name'] ?? '') }}"><small>The application ID from the Android build (applicationId). When the Google Play link is left blank, it is built from this name.</small></label>
                <label class="span-2"><span><i class="fab fa-google-play"></i> Google Play link</span><input type="url" name="play_store_url" inputmode="url" placeholder="https://play.google.com/store/apps/details?id=org.couyouth.app" value="{{ old('play_store_url', $settings['play_store_url'] ?? '') }}"><small>Must be a play.google.com link.</small></label>
                <label class="span-2"><span><i class="fab fa-apple"></i> Apple App Store link</span><input type="url" name="app_store_url" inputmode="url" placeholder="https://apps.apple.com/app/id1234567890" value="{{ old('app_store_url', $settings['app_store_url'] ?? '') }}"><small>Must be an apps.apple.com link. Leave blank to hide the App Store button.</small></label>
            </div>
            @php($appLinks = app(\App\Services\Branding\BrandingService::class)->appLinks())
            <div class="brand-preview app-links-preview">
                <span>Preview on the website</span>
                @if($appLinks['play_store'] || $appLinks['app_store'])
                    <x-app-store-badges :links="$appLinks" />
                @else
                    <p>No store links yet, so the website shows no app buttons.</p>
                @endif
            </div>
        </div>
    </section>

    <section id="settings-sms" class="tab-panel">
        <div class="card settings-card">
            <div class="settings-section-head"><div><h2><i class="fas fa-comment-sms"></i> SMS Configuration</h2><p>Configure Africa's Talking for bulk SMS and platform messaging.</p></div></div>
            <div class="form-grid">
                <label>SMS provider username<input name="sms_username" placeholder="e.g. myusername" value="{{ old('sms_username', $settings['sms_username'] ?? '') }}"></label>
                <label>SMS sender ID<input name="sms_sender" placeholder="e.g. COUYOUTH" value="{{ old('sms_sender', $settings['sms_sender'] ?? '') }}"></label>
                <label class="span-2">SMS API key<input type="password" name="sms_api_key" placeholder="Enter a new key only when changing it" autocomplete="new-password"><small>For security, the existing API key is not displayed.</small></label>
            </div>
        </div>
    </section>

    <section id="settings-mail" class="tab-panel">
        <div class="card settings-card">
            <div class="settings-section-head"><div><h2><i class="fas fa-envelope"></i> Email Configuration</h2><p>Configure the SMTP server used for branded platform emails and notifications.</p></div></div>
            <div class="form-grid">
                <label>Mail host<input name="mail_host" placeholder="e.g. smtp.example.com" value="{{ old('mail_host', $settings['mail_host'] ?? '') }}"></label>
                <label>Mail port<input name="mail_port" inputmode="numeric" placeholder="e.g. 587" value="{{ old('mail_port', $settings['mail_port'] ?? '') }}"></label>
                <label>Mail username<input name="mail_username" autocomplete="username" placeholder="e.g. notifications@example.com" value="{{ old('mail_username', $settings['mail_username'] ?? '') }}"></label>
                <label>Mail password<input type="password" name="mail_password" autocomplete="new-password" placeholder="Enter only when changing password"><small>Leave blank to keep the current password.</small></label>
            </div>
        </div>
    </section>

    <section id="settings-backups" class="tab-panel">
        <div class="card settings-card">
            <div class="settings-section-head"><div><h2><i class="fas fa-database"></i> Backups</h2><p>Create a downloadable system backup or send a backup to the configured remote storage.</p></div></div>
            <div class="backup-grid">
                <div class="backup-option"><span class="backup-icon"><i class="fas fa-file-zipper"></i></span><div><strong>Download backup</strong><p>Create and download a ZIP backup to this device.</p><a class="btn btn-light" href="{{ route('admin.settings.backup') }}"><i class="fas fa-download"></i> Download backup</a></div></div>
                <div class="backup-option"><span class="backup-icon"><i class="fas fa-cloud-arrow-up"></i></span><div><strong>Remote backup</strong><p>Send the backup to the configured S3 or remote/local backup destination.</p><button class="btn btn-light" type="submit" form="remoteBackupForm"><i class="fas fa-cloud-arrow-up"></i> Run remote backup</button></div></div>
            </div>
        </div>
    </section>
</div>

<div class="settings-savebar"><span><i class="fas fa-circle-info"></i> Save changes made in Branding, Appearance, Mobile App, SMS or Email tabs.</span><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk"></i> Save settings</button></div>
</form>

<form id="remoteBackupForm" method="POST" action="{{ route('admin.settings.backup-remote') }}" hidden>
    @csrf
</form>

<style>
.settings-tabs-wrap{min-width:0}.settings-tabs{margin-top:0;position:sticky;top:var(--top-h);background:var(--bg);z-index:20;padding-top:4px}.settings-card{max-width:1000px}.settings-section-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:18px}.settings-section-head h2{margin:0;font-size:1.25rem}.settings-section-head h2 i{color:var(--primary);margin-right:8px}.settings-section-head p{margin:6px 0 0;color:var(--muted);max-width:720px}.form-grid small{display:block;margin-top:6px;color:var(--muted);font-weight:400;line-height:1.4}.brand-preview{border:1px solid var(--border);border-radius:11px;padding:12px;background:#fafafa}.brand-preview>span{display:block;font-size:0.75rem;font-weight:800;color:#4b5563;margin-bottom:9px}.preview-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.preview-box{display:grid;place-items:center;border:1px solid var(--border);background:#fff;border-radius:11px;overflow:hidden}.preview-logo{width:150px;height:76px}.preview-favicon{width:52px;height:52px}.preview-box img{display:block;max-width:100%;max-height:100%;object-fit:contain;padding:5px}.preview-empty{color:#9ca3af;gap:4px}.preview-empty small{margin:0}.app-links-preview{margin-top:16px;background:#24183f;border-color:#24183f}.app-links-preview>span{color:#ddd4ef}.app-links-preview p{margin:0;color:#ddd4ef}.brand-display{border:1px solid var(--border);border-radius:11px;padding:12px 14px;margin:0}.brand-display legend{font-weight:700;padding:0 6px}.backup-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.backup-option{display:flex;gap:14px;border:1px solid var(--border);border-radius:12px;padding:16px;background:#fafafa}.backup-icon{width:46px;height:46px;min-width:46px;border-radius:11px;display:grid;place-items:center;background:#ede9fe;color:var(--primary);font-size:1.1875rem}.backup-option strong{display:block;margin-bottom:4px}.backup-option p{margin:0 0 13px;color:var(--muted);line-height:1.5}.settings-savebar{position:sticky;bottom:0;z-index:30;margin-top:16px;padding:12px 14px;background:rgba(255,255,255,.96);backdrop-filter:blur(8px);border:1px solid var(--border);border-radius:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;box-shadow:0 -6px 24px rgba(15,23,42,.06)}.settings-savebar span{color:var(--muted);font-size:0.8125rem}.settings-savebar span i{color:var(--primary);margin-right:5px}@media(max-width:800px){.settings-tabs{top:68px}.backup-grid{grid-template-columns:1fr}.settings-savebar{align-items:stretch;flex-direction:column}.settings-savebar .btn{width:100%}.preview-logo{width:120px;height:66px}}
</style>
@endsection