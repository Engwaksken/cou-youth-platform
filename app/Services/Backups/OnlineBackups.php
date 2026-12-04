<?php

declare(strict_types=1);

namespace App\Services\Backups;

use App\Models\SiteSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Backups sent to online storage that speaks the S3 protocol: Amazon S3, Backblaze B2,
 * Wasabi, DigitalOcean Spaces, Cloudflare R2 or MinIO. Set up in Admin > Settings > Backups.
 *
 * A backup is one ZIP holding the database (a copy of the SQLite file, or a mysqldump),
 * optionally the uploaded files, and a manifest. The .env file is left out on purpose:
 * it holds passwords and keys that should not be stored with an outside provider.
 */
final class OnlineBackups
{
    /** Service providers offered in Settings, with the address format of each. */
    public const PROVIDERS = [
        's3' => ['label' => 'Amazon S3', 'endpoint' => ''],
        'b2' => ['label' => 'Backblaze B2', 'endpoint' => 'https://s3.<region>.backblazeb2.com'],
        'wasabi' => ['label' => 'Wasabi', 'endpoint' => 'https://s3.<region>.wasabisys.com'],
        'spaces' => ['label' => 'DigitalOcean Spaces', 'endpoint' => 'https://<region>.digitaloceanspaces.com'],
        'r2' => ['label' => 'Cloudflare R2', 'endpoint' => 'https://<account-id>.r2.cloudflarestorage.com'],
        'other' => ['label' => 'Other S3-compatible storage', 'endpoint' => 'https://storage.example.com'],
    ];

    public const FREQUENCIES = ['daily' => 'Every day', 'weekly' => 'Every Monday'];

    /** Setting keys, all stored in site_settings. The secret is stored encrypted. */
    public const KEYS = [
        'backup_online_enabled', 'backup_provider', 'backup_endpoint', 'backup_region', 'backup_bucket',
        'backup_key', 'backup_secret', 'backup_folder', 'backup_path_style', 'backup_frequency', 'backup_keep',
        'backup_include_uploads',
    ];

    /** Lets tests (and future providers) supply the storage instead of building an S3 disk. */
    public const DISK_BINDING = 'backups.online-disk';

    /** @return array<string, mixed> The saved settings, secret decrypted, with defaults filled in. */
    public function settings(): array
    {
        $secret = (string) SiteSetting::get('backup_secret', '');
        try {
            $secret = $secret !== '' ? Crypt::decryptString($secret) : '';
        } catch (Throwable) {
            $secret = '';
        }

        return [
            'enabled' => (bool) SiteSetting::get('backup_online_enabled', false),
            'provider' => (string) (SiteSetting::get('backup_provider') ?: 's3'),
            'endpoint' => trim((string) SiteSetting::get('backup_endpoint', '')),
            'region' => trim((string) (SiteSetting::get('backup_region') ?: 'us-east-1')),
            'bucket' => trim((string) SiteSetting::get('backup_bucket', '')),
            'key' => trim((string) SiteSetting::get('backup_key', '')),
            'secret' => $secret,
            'folder' => trim((string) (SiteSetting::get('backup_folder') ?: 'cou-youth-backups'), '/'),
            'path_style' => (bool) SiteSetting::get('backup_path_style', false),
            'frequency' => array_key_exists((string) SiteSetting::get('backup_frequency'), self::FREQUENCIES) ? (string) SiteSetting::get('backup_frequency') : 'daily',
            'keep' => max(1, (int) (SiteSetting::get('backup_keep') ?: 14)),
            'include_uploads' => SiteSetting::get('backup_include_uploads') === null ? true : (bool) SiteSetting::get('backup_include_uploads'),
        ];
    }

    public function isConfigured(): bool
    {
        $s = $this->settings();

        return $s['bucket'] !== '' && $s['key'] !== '' && $s['secret'] !== '';
    }

    /** True once the S3 storage package is installed (composer require league/flysystem-aws-s3-v3). */
    public static function driverInstalled(): bool
    {
        return class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class);
    }

    /** @return array{at: ?string, ok: ?bool, message: ?string} */
    public function lastRun(): array
    {
        $status = SiteSetting::get('backup_last_status');

        return [
            'at' => SiteSetting::get('backup_last_run_at'),
            'ok' => $status === null ? null : $status === 'ok',
            'message' => SiteSetting::get('backup_last_message'),
        ];
    }

    /** Writes a small file and removes it again, so the settings are known to work. */
    public function testConnection(): void
    {
        $disk = $this->disk();
        $path = $this->path('connection-test-'.now()->format('YmdHis').'.txt');
        $disk->put($path, 'COU Youth Platform backup connection test');
        $disk->delete($path);
    }

    /**
     * Makes a backup, uploads it, removes copies beyond the number to keep, and records the
     * outcome for the Settings page. Returns the uploaded file name.
     */
    public function run(): string
    {
        $zip = null;
        try {
            $disk = $this->disk();
            $zip = $this->createArchive($this->settings()['include_uploads']);
            $name = basename($zip);

            $stream = fopen($zip, 'rb');
            try {
                $disk->writeStream($this->path($name), $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $removed = $this->prune($disk);
            $this->record(true, 'Uploaded '.$name.' ('.$this->size((int) filesize($zip)).').'.($removed ? " Removed {$removed} older ".($removed === 1 ? 'copy' : 'copies').'.' : ''));

            return $name;
        } catch (Throwable $e) {
            $this->record(false, $this->explain($e));
            throw new RuntimeException($this->explain($e), 0, $e);
        } finally {
            if ($zip && File::exists($zip)) {
                File::delete($zip);
            }
        }
    }

    /** Whether the scheduled run should back up now (daily, or Mondays for weekly). */
    public function isDue(): bool
    {
        $s = $this->settings();

        return $s['enabled'] && $this->isConfigured() && ($s['frequency'] === 'daily' || now()->isMonday());
    }

    public function createArchive(bool $includeUploads): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir, 0700, true);
        $path = $dir.DIRECTORY_SEPARATOR.'backup-'.now()->format('Y-m-d-His').'.zip';

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the backup file.');
        }

        $connection = (string) config('database.default');
        $db = (array) config("database.connections.$connection");
        $dumpFile = null;
        switch ($db['driver'] ?? null) {
            case 'sqlite':
                $file = (string) ($db['database'] ?? '');
                if ($file === '' || ! File::exists($file)) {
                    throw new RuntimeException('The SQLite database file was not found.');
                }
                $zip->addFile($file, 'database.sqlite');
                break;
            case 'mysql':
            case 'mariadb':
                $dumpFile = $this->mysqlDump($db);
                $zip->addFile($dumpFile, 'database.sql');
                break;
            default:
                throw new RuntimeException('Online backups support SQLite and MySQL databases.');
        }

        $uploads = storage_path('app/public');
        if ($includeUploads && File::isDirectory($uploads)) {
            foreach (File::allFiles($uploads) as $file) {
                $zip->addFile($file->getPathname(), 'uploads/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }

        $zip->addFromString('manifest.json', (string) json_encode([
            'created_at' => now()->toIso8601String(),
            'app' => config('app.name'),
            'release' => config('release.version'),
            'database_driver' => $db['driver'] ?? null,
            'includes_uploads' => $includeUploads,
            'note' => 'The .env file is not included. Keep a copy of it (especially APP_KEY) somewhere safe.',
        ], JSON_PRETTY_PRINT));
        $zip->close();

        if ($dumpFile) {
            File::delete($dumpFile);
        }
        @chmod($path, 0600);

        return $path;
    }

    private function mysqlDump(array $db): string
    {
        $file = storage_path('app/backups/database-'.now()->format('YmdHis').'.sql');
        $process = new Process(
            ['mysqldump', '--single-transaction', '--quick', '--routines', '--triggers', '-h', (string) ($db['host'] ?? '127.0.0.1'), '-P', (string) ($db['port'] ?? 3306), '-u', (string) ($db['username'] ?? ''), '--result-file='.$file, (string) ($db['database'] ?? '')],
            null,
            // MYSQL_PWD keeps the password off the process list.
            ! empty($db['password']) ? ['MYSQL_PWD' => (string) $db['password']] : null,
        );
        $process->setTimeout(900);
        $process->run();
        if (! $process->isSuccessful()) {
            File::delete($file);
            throw new RuntimeException('The database export (mysqldump) failed: '.trim($process->getErrorOutput() ?: 'is mysqldump installed on the server?'));
        }

        return $file;
    }

    private function disk(): Filesystem
    {
        if (app()->bound(self::DISK_BINDING)) {
            return app(self::DISK_BINDING);
        }
        if (! self::driverInstalled()) {
            throw new RuntimeException('The S3 storage package is not installed on the server. Run: composer require league/flysystem-aws-s3-v3');
        }
        if (! $this->isConfigured()) {
            throw new RuntimeException('Enter the bucket, access key and secret key, then save settings.');
        }

        $s = $this->settings();

        return Storage::build(array_filter([
            'driver' => 's3',
            'key' => $s['key'],
            'secret' => $s['secret'],
            'region' => $s['region'],
            'bucket' => $s['bucket'],
            'endpoint' => $s['endpoint'] !== '' ? $s['endpoint'] : null,
            'use_path_style_endpoint' => $s['path_style'],
            'throw' => true,
        ], fn ($value) => $value !== null));
    }

    private function path(string $name): string
    {
        $folder = $this->settings()['folder'];

        return $folder !== '' ? $folder.'/'.$name : $name;
    }

    /** Deletes the oldest backups so only the number to keep remain. */
    private function prune(Filesystem $disk): int
    {
        $folder = $this->settings()['folder'];
        $backups = collect($disk->files($folder))
            ->filter(fn (string $file) => preg_match('/(^|\/)backup-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $file) === 1)
            ->sort()
            ->values();
        $old = $backups->slice(0, max(0, $backups->count() - $this->settings()['keep']));
        $old->each(fn (string $file) => $disk->delete($file));

        return $old->count();
    }

    private function record(bool $ok, string $message): void
    {
        SiteSetting::set('backup_last_run_at', now()->toIso8601String());
        SiteSetting::set('backup_last_status', $ok ? 'ok' : 'failed');
        SiteSetting::set('backup_last_message', mb_substr($message, 0, 500));
    }

    /** A short, readable reason, without the long SDK messages. */
    private function explain(Throwable $e): string
    {
        $first = fn (string $text): string => trim((string) strtok($text, "\n"));
        $message = $first($e->getMessage()) ?: 'The backup failed.';
        // Storage errors wrap the provider's own reason (wrong key, missing bucket...).
        if ($e->getPrevious() && ($reason = $first($e->getPrevious()->getMessage())) !== '' && ! str_contains($message, $reason)) {
            $message .= ' '.$reason;
        }

        return mb_strlen($message) > 300 ? mb_substr($message, 0, 297).'…' : $message;
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
