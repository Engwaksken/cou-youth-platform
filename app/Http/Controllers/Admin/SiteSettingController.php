<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Auth\SignInTimeouts;
use App\Services\Backups\OnlineBackups;
use App\Services\Branding\AppearanceService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class SiteSettingController extends Controller
{
    public function index()
    {
        $settings = [];
        try {
            $settings = SiteSetting::pluck('value', 'key')->toArray();
        } catch (\Throwable $e) {
        }
        $backups = app(OnlineBackups::class);

        return view('admin.settings.index', [
            'settings' => $settings,
            'appearance' => app(AppearanceService::class)->data(),
            'timeouts' => SignInTimeouts::saved(),
            'backup' => $backups->settings(),
            'backupReady' => $backups->isConfigured(),
            'backupDriver' => OnlineBackups::driverInstalled(),
            'backupLast' => $backups->lastRun(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'system_name' => 'nullable|string|max:180',
            'short_name' => 'nullable|string|max:60',
            'tagline' => 'nullable|string|max:255',
            'mission' => 'nullable|string|max:5000',
            'vision' => 'nullable|string|max:5000',
            'logo' => 'nullable|file|image|max:2048',
            // PNG or JPEG only: certificates are drawn to PDF, which cannot show SVG or WebP reliably.
            'cou_logo' => 'nullable|file|mimes:png,jpg,jpeg|max:1500',
            'remove_cou_logo' => ['nullable', 'boolean'],
            'favicon' => 'nullable|file|mimes:ico,png,svg,webp|max:1024',
            'show_brand_name' => ['nullable', 'boolean'],
            'show_brand_logo' => ['nullable', 'boolean'],
            'sms_username' => 'nullable|string|max:120',
            'sms_api_key' => 'nullable|string|max:255',
            'sms_sender' => 'nullable|string|max:50',
            'mail_host' => 'nullable|string|max:120',
            'mail_port' => 'nullable|integer',
            'mail_username' => 'nullable|string|max:120',
            'mail_password' => 'nullable|string|max:255',
            'mobile_api_base_url' => ['nullable', 'string', 'max:300', 'url:https'],
            'android_package_name' => ['nullable', 'string', 'max:150', 'regex:/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/'],
            'play_store_url' => ['nullable', 'string', 'max:500', 'url:https', $this->storeHost('play.google.com', 'Google Play')],
            'app_store_url' => ['nullable', 'string', 'max:500', 'url:https', $this->storeHost('apps.apple.com', 'Apple App Store')],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'background_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sidebar_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sidebar_default' => ['nullable', 'boolean'],
            'heading_font' => ['nullable', Rule::in(array_keys(AppearanceService::FONTS))],
            'body_font' => ['nullable', Rule::in(array_keys(AppearanceService::FONTS))],
            'theme_style' => ['nullable', Rule::in(array_keys(AppearanceService::STYLES))],
            'reset_appearance' => ['nullable', 'boolean'],
            'session_lifetime' => ['nullable', Rule::in(array_keys(SignInTimeouts::SESSION_CHOICES))],
            'step_up_minutes' => ['nullable', Rule::in(array_keys(SignInTimeouts::STEP_UP_CHOICES))],
            'backup_online_enabled' => ['nullable', 'boolean'],
            'backup_provider' => ['nullable', Rule::in(array_keys(OnlineBackups::PROVIDERS))],
            'backup_endpoint' => ['nullable', 'string', 'max:300', 'url:https,http'],
            'backup_region' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/i'],
            'backup_bucket' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9.\-_]+$/i'],
            'backup_key' => ['nullable', 'string', 'max:200'],
            'backup_secret' => ['nullable', 'string', 'max:300'],
            'backup_folder' => ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._\-\/]+$/'],
            'backup_path_style' => ['nullable', 'boolean'],
            'backup_frequency' => ['nullable', Rule::in(array_keys(OnlineBackups::FREQUENCIES))],
            'backup_keep' => ['nullable', 'integer', 'min:1', 'max:365'],
            'backup_include_uploads' => ['nullable', 'boolean'],
        ], [
            'backup_endpoint.url' => 'Enter the full storage address, starting with https://.',
            'backup_region.regex' => 'Enter the region code, for example us-east-1 or eu-central-003.',
            'backup_bucket.regex' => 'A bucket name has only letters, numbers, dots, dashes and underscores.',
            'backup_folder.regex' => 'A folder name has only letters, numbers, dots, dashes, underscores and slashes.',
            '*.regex' => 'Choose a colour from the colour picker.',
            'cou_logo.mimes' => 'Upload the Church of Uganda logo as a PNG or JPEG image.',
            'cou_logo.max' => 'The Church of Uganda logo must be 1.5 MB or smaller.',
            'android_package_name.regex' => 'Enter a package name like org.couyouth.app (letters, digits and underscores, separated by dots).',
            'mobile_api_base_url.url' => 'Enter the full https:// address of the API, e.g. https://couyp.kemmytech.com/api/v1.',
            'play_store_url.url' => 'Enter the full https:// link to the app on Google Play.',
            'app_store_url.url' => 'Enter the full https:// link to the app on the Apple App Store.',
        ]);
        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('branding', 'public');
            SiteSetting::set('logo', $path);
        }
        if ($request->hasFile('cou_logo')) {
            $old = SiteSetting::get('cou_logo');
            SiteSetting::set('cou_logo', $request->file('cou_logo')->store('branding', 'public'));
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        } elseif ($request->boolean('remove_cou_logo') && ($old = SiteSetting::get('cou_logo'))) {
            SiteSetting::set('cou_logo', null);
            Storage::disk('public')->delete($old);
        }
        if ($request->hasFile('favicon')) {
            $path = $request->file('favicon')->store('branding', 'public');
            SiteSetting::set('favicon', $path);
        }
        foreach (['system_name', 'short_name', 'tagline', 'mission', 'vision', 'sms_username', 'sms_sender', 'mail_host', 'mail_port', 'mail_username', 'android_package_name', 'play_store_url', 'app_store_url'] as $k) {
            if (array_key_exists($k, $data)) SiteSetting::set($k, $data[$k]);
        }
        // Secrets are never shown in the form, so a blank field means "keep the saved one".
        foreach (['sms_api_key', 'mail_password'] as $k) {
            if (isset($data[$k]) && $data[$k] !== '') SiteSetting::set($k, $data[$k]);
        }

        // Only saved when the form sends them, so other forms posting here leave them alone.
        foreach (['show_brand_name', 'show_brand_logo'] as $k) {
            if ($request->has($k)) SiteSetting::set($k, $request->boolean($k) ? '1' : '0');
        }

        if (array_key_exists('mobile_api_base_url', $data)) {
            SiteSetting::set('mobile_api_base_url', self::normaliseApiUrl($data['mobile_api_base_url']));
        }

        if ($request->boolean('reset_appearance')) {
            foreach (AppearanceService::KEYS as $key) {
                SiteSetting::set($key, null);
            }
        } else {
            foreach (['primary_color', 'secondary_color', 'accent_color', 'background_color', 'heading_font', 'body_font', 'theme_style'] as $key) {
                if (! empty($data[$key])) SiteSetting::set($key, $data[$key]);
            }
            if ($request->has('sidebar_color') || $request->has('sidebar_default')) {
                SiteSetting::set('sidebar_color', $request->boolean('sidebar_default') ? null : ($data['sidebar_color'] ?? null));
            }
        }

        AppearanceService::forget();

        foreach (['session_lifetime', 'step_up_minutes'] as $key) {
            if (! empty($data[$key])) SiteSetting::set($key, $data[$key]);
        }
        SignInTimeouts::forget();

        // Online backups: the form always sends these, so only save when the backup fields are present.
        if ($request->has('backup_bucket')) {
            foreach (['backup_provider', 'backup_endpoint', 'backup_region', 'backup_bucket', 'backup_key', 'backup_folder', 'backup_frequency', 'backup_keep'] as $key) {
                SiteSetting::set($key, isset($data[$key]) ? trim((string) $data[$key]) : null);
            }
            foreach (['backup_online_enabled', 'backup_path_style', 'backup_include_uploads'] as $key) {
                SiteSetting::set($key, $request->boolean($key) ? '1' : '0');
            }
            // The secret is never shown again; a blank field keeps the saved one.
            if (! empty($data['backup_secret'])) {
                SiteSetting::set('backup_secret', Crypt::encryptString($data['backup_secret']));
            }
        }

        return back()->with('success', $request->boolean('reset_appearance') ? 'Settings saved. Appearance is back to the default look.' : 'Settings saved.');
    }

    /**
     * Keeps the API address in one shape: no query or trailing slash, ending in /api/v1.
     * "https://example.org" becomes "https://example.org/api/v1".
     */
    public static function normaliseApiUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $parts = parse_url($url);
        $origin = strtolower($parts['scheme'] ?? 'https').'://'.strtolower($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = rtrim($parts['path'] ?? '', '/');
        if (! str_ends_with($path, '/api/v1')) {
            $path .= '/api/v1';
        }

        return $origin.$path;
    }

    /** A link must point at the named store, so a typo cannot send visitors elsewhere. */
    private function storeHost(string $host, string $store): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($host, $store): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            if (strtolower((string) parse_url($value, PHP_URL_HOST)) !== $host) {
                $fail("The link must point to {$store} (https://{$host}/...).");
            }
        };
    }

    public function backup()
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) mkdir($dir, 0755, true);
        $file = 'backup-' . date('Ymd-His') . '.zip';
        $full = $dir . DIRECTORY_SEPARATOR . $file;
        $zip = new \ZipArchive();
        $zip->open($full, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $db = database_path('database.sqlite');
        if (file_exists($db)) $zip->addFile($db, 'database.sqlite');
        foreach (['.env', 'storage/app/public'] as $extra) {
            $p = base_path($extra);
            if (is_file($p)) $zip->addFile($p, $extra);
            elseif (is_dir($p)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p, \RecursiveDirectoryIterator::SKIP_DOTS));
                foreach ($it as $f) $zip->addFile($f->getPathname(), 'public/' . $it->getSubPathName());
            }
        }
        $zip->close();
        return response()->download($full);
    }

    /** Back up to the online storage now (Settings > Backups > Back up now). */
    public function backupRemote(OnlineBackups $backups)
    {
        try {
            $name = $backups->run();

            return redirect()->to(route('admin.settings.index').'#settings-backups')->with('success', 'Backup uploaded to online storage: '.$name);
        } catch (\Throwable $e) {
            return redirect()->to(route('admin.settings.index').'#settings-backups')->withErrors(['backup' => 'Online backup failed: '.$e->getMessage()]);
        }
    }

    /** Checks the saved online storage settings by writing and removing a small file. */
    public function backupTest(OnlineBackups $backups)
    {
        try {
            $backups->testConnection();

            return redirect()->to(route('admin.settings.index').'#settings-backups')->with('success', 'Connected to the online storage. Backups can be saved there.');
        } catch (\Throwable $e) {
            return redirect()->to(route('admin.settings.index').'#settings-backups')->withErrors(['backup' => 'Could not connect: '.$e->getMessage()]);
        }
    }
}
