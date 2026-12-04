<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Auth\SignInTimeouts;
use App\Services\Backups\OnlineBackups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SignInTimeoutAndOnlineBackupTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }

    /** Online storage settings, saved through the Settings form. */
    private function backupFields(array $overrides = []): array
    {
        return array_merge([
            'backup_online_enabled' => '1', 'backup_provider' => 'b2', 'backup_endpoint' => 'https://s3.eu-central-003.backblazeb2.com',
            'backup_region' => 'eu-central-003', 'backup_bucket' => 'cou-backups', 'backup_key' => 'key-id', 'backup_secret' => 'top-secret',
            'backup_folder' => 'nightly', 'backup_frequency' => 'daily', 'backup_keep' => '2', 'backup_include_uploads' => '1', 'backup_path_style' => '0',
        ], $overrides);
    }

    /** Tests use a fake disk and a real SQLite file in place of the online storage and database. */
    private function fakeStorageAndDatabase(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        $disk = Storage::fake('online-backups');
        $this->app->instance(OnlineBackups::DISK_BINDING, $disk);
        $file = storage_path('framework/testing/backup-test.sqlite');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, 'sqlite data');
        config(['database.connections.'.config('database.default').'.database' => $file]);

        return $disk;
    }

    public function test_people_stay_signed_in_for_at_least_eight_hours_by_default(): void
    {
        config(['session.lifetime' => 120]);
        SignInTimeouts::forget();
        SignInTimeouts::apply();

        $this->assertSame(480, config('session.lifetime'));
    }

    public function test_admin_chooses_the_sign_in_timeouts(): void
    {
        $this->actingAs($this->superAdmin())->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="settings-security"', false)
            ->assertSee('name="session_lifetime"', false);

        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), ['session_lifetime' => 1440, 'step_up_minutes' => 60])
            ->assertSessionHasNoErrors();

        SignInTimeouts::apply();
        $this->assertSame(1440, config('session.lifetime'));
        $this->assertSame(60, config('cou_auth.step_up.minutes'));

        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), ['session_lifetime' => 5])
            ->assertSessionHasErrors('session_lifetime');
    }

    public function test_backup_settings_are_saved_with_the_secret_encrypted_and_kept_when_left_blank(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->backupFields())->assertSessionHasNoErrors();

        $stored = (string) SiteSetting::get('backup_secret');
        $this->assertNotSame('top-secret', $stored);
        $this->assertSame('top-secret', Crypt::decryptString($stored));

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->backupFields(['backup_secret' => '']))->assertSessionHasNoErrors();
        $this->assertSame('top-secret', app(OnlineBackups::class)->settings()['secret']);

        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertDontSee('top-secret')
            ->assertSee('Saved. Enter a new key only to change it');
    }

    public function test_back_up_now_uploads_a_zip_and_keeps_only_the_newest_copies(): void
    {
        $admin = $this->superAdmin();
        $disk = $this->fakeStorageAndDatabase();
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->backupFields())->assertSessionHasNoErrors();
        $disk->put('nightly/backup-2020-01-01-000000.zip', 'old');
        $disk->put('nightly/backup-2020-01-02-000000.zip', 'old');
        $disk->put('nightly/notes.txt', 'not a backup');

        $this->actingAs($admin)->post(route('admin.settings.backup-remote'))
            ->assertRedirect(route('admin.settings.index').'#settings-backups')
            ->assertSessionHas('success');

        $files = collect($disk->files('nightly'))->sort()->values();
        $this->assertCount(3, $files, 'Two backups are kept, plus the unrelated file.');
        $this->assertContains('nightly/backup-2020-01-02-000000.zip', $files);
        $this->assertNotContains('nightly/backup-2020-01-01-000000.zip', $files);
        $this->assertContains('nightly/notes.txt', $files);

        $newest = $files->first(fn ($f) => ! str_contains($f, '2020') && str_ends_with($f, '.zip'));
        $zip = new \ZipArchive();
        $local = storage_path('framework/testing/downloaded.zip');
        File::put($local, $disk->get($newest));
        $zip->open($local);
        $this->assertNotFalse($zip->locateName('database.sqlite'));
        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertFalse($zip->locateName('.env'));
        $zip->close();

        $this->assertSame('ok', SiteSetting::get('backup_last_status'));
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Uploaded backup-');
    }

    public function test_connection_test_reports_success_and_explains_a_missing_package(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->backupFields())->assertSessionHasNoErrors();

        if (! OnlineBackups::driverInstalled()) {
            $this->actingAs($admin)->post(route('admin.settings.backup-test'))
                ->assertSessionHasErrors(['backup' => 'Could not connect: The S3 storage package is not installed on the server. Run: composer require league/flysystem-aws-s3-v3']);
        }

        $this->fakeStorageAndDatabase();
        $this->actingAs($admin)->post(route('admin.settings.backup-test'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Connected to the online storage. Backups can be saved there.');
    }

    public function test_the_nightly_command_runs_only_when_switched_on_and_due(): void
    {
        $disk = $this->fakeStorageAndDatabase();
        $this->actingAs($this->superAdmin())->put(route('admin.settings.update'), $this->backupFields(['backup_online_enabled' => '0']))->assertSessionHasNoErrors();

        $this->artisan('cou:backup-online')->assertSuccessful();
        $this->assertSame([], $disk->files('nightly'));

        SiteSetting::set('backup_online_enabled', '1');
        SiteSetting::set('backup_frequency', 'weekly');
        Carbon::setTestNow(Carbon::parse('next tuesday 02:30'));
        $this->artisan('cou:backup-online')->assertSuccessful();
        $this->assertSame([], $disk->files('nightly'));

        Carbon::setTestNow(Carbon::parse('next monday 02:30'));
        $this->artisan('cou:backup-online')->assertSuccessful();
        $this->assertCount(1, $disk->files('nightly'));
        Carbon::setTestNow();
    }

    public function test_blank_sms_key_and_mail_password_keep_the_saved_ones(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put(route('admin.settings.update'), ['sms_api_key' => 'sms-key-1', 'mail_password' => 'mail-pass-1'])->assertSessionHasNoErrors();

        // Saving any tab sends the fields empty: the saved secrets must stay.
        $this->actingAs($admin)->put(route('admin.settings.update'), ['system_name' => 'Youth Platform', 'sms_api_key' => '', 'mail_password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('sms-key-1', SiteSetting::get('sms_api_key'));
        $this->assertSame('mail-pass-1', SiteSetting::get('mail_password'));

        $this->actingAs($admin)->put(route('admin.settings.update'), ['sms_api_key' => 'sms-key-2', 'mail_password' => 'mail-pass-2'])->assertSessionHasNoErrors();
        $this->assertSame('sms-key-2', SiteSetting::get('sms_api_key'));
        $this->assertSame('mail-pass-2', SiteSetting::get('mail_password'));
    }
}
