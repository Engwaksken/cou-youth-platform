<?php

declare(strict_types=1);

namespace App\Services\Organisation;

use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads archdeaconries, parishes, local churches and church locations from a
 * spreadsheet saved as CSV, one row per church.
 *
 * Rows are matched by name (case and spacing ignored) under the same parent,
 * so a file can be uploaded again after corrections without making
 * duplicates. Nothing is saved unless every row is valid.
 */
final class ChurchImport
{
    /** Columns of the template, in order. */
    public const COLUMNS = [
        'diocese',
        'archdeaconry',
        'parish',
        'church',
        'address',
        'latitude',
        'longitude',
        'service_times',
        'youth_fellowship_times',
        'phone',
        'email',
    ];

    /** Other spellings people use for a column heading. */
    private const ALIASES = [
        'diocese_name' => 'diocese',
        'archdeaconry_name' => 'archdeaconry',
        'parish_name' => 'parish',
        'local_church' => 'church',
        'church_name' => 'church',
        'congregation' => 'church',
        'lat' => 'latitude',
        'lng' => 'longitude',
        'long' => 'longitude',
        'lon' => 'longitude',
        'services' => 'service_times',
        'sunday_services' => 'service_times',
        'youth_fellowship' => 'youth_fellowship_times',
        'fellowship_times' => 'youth_fellowship_times',
        'telephone' => 'phone',
        'phone_number' => 'phone',
        'contact_phone' => 'phone',
        'email_address' => 'email',
        'contact_email' => 'email',
        'location' => 'address',
    ];

    /** Rough box around Uganda, to catch swapped or mistyped coordinates. */
    private const LAT_RANGE = [-1.6, 4.4];

    private const LNG_RANGE = [29.4, 35.1];

    public const MAX_ROWS = 20000;

    /** @var array<string, OrganisationUnit> units by "parentId|type|name" */
    private array $units = [];

    /** @var array<string, int> */
    private array $dioceses = [];

    public function __construct(private readonly HierarchyScopeService $scope) {}

    /** The template file: just the headings. */
    public static function template(): string
    {
        return implode(',', self::COLUMNS)."\r\n";
    }

    /**
     * Read a CSV file into rows keyed by column name, with the file's line number.
     *
     * @return array{rows: list<array{line: int, values: array<string, string>}>, errors: list<string>}
     */
    public function read(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if (! mb_check_encoding($raw, 'UTF-8')) {
            // Excel on Windows saves "CSV" in Windows-1252.
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $lines = preg_split('/\r\n|\n|\r/', $raw) ?: [];
        $firstLine = (string) ($lines[0] ?? '');
        // Some spreadsheet settings save with semicolons.
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $raw);
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter, '"', '');
        if (! is_array($header)) {
            return ['rows' => [], 'errors' => ['The file is empty.']];
        }

        $columns = array_map(function ($heading) {
            $key = Str::of((string) $heading)->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

            return self::ALIASES[$key] ?? $key;
        }, $header);

        $missing = array_diff(['diocese', 'church'], $columns);
        if ($missing !== []) {
            return ['rows' => [], 'errors' => [
                'The first row must hold the column headings. Missing: '.implode(', ', $missing).'. Download the template to see them all.',
            ]];
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || trim(implode('', array_map('strval', $cells))) === '') {
                continue;
            }

            $values = [];
            foreach ($columns as $index => $column) {
                if (in_array($column, self::COLUMNS, true)) {
                    $values[$column] = Str::squish((string) ($cells[$index] ?? ''));
                }
            }
            $rows[] = ['line' => $line, 'values' => $values];

            if (count($rows) > self::MAX_ROWS) {
                fclose($handle);

                return ['rows' => [], 'errors' => ['The file has more than '.number_format(self::MAX_ROWS).' churches. Split it into smaller files, for example one per diocese.']];
            }
        }
        fclose($handle);

        if ($rows === []) {
            return ['rows' => [], 'errors' => ['The file has headings but no churches.']];
        }

        return ['rows' => $rows, 'errors' => []];
    }

    /**
     * Import the rows. With $dryRun, or when any row has a problem, nothing is saved.
     *
     * @param  list<array{line: int, values: array<string, string>}>  $rows
     * @return array{saved: bool, created: array<string, int>, updated: int, locations: int, mapped: int, errors: list<string>}
     */
    public function import(array $rows, ?User $by = null, bool $dryRun = false): array
    {
        $report = [
            'saved' => false,
            'created' => ['archdeaconry' => 0, 'parish' => 0, 'local_church' => 0],
            'updated' => 0,
            'locations' => 0,
            // Locations with a latitude and longitude: only these show on the map.
            'mapped' => 0,
            'errors' => [],
        ];

        $this->loadUnits();

        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                $error = $this->importRow($row['values'], $by, $report);
                if ($error !== null) {
                    $report['errors'][] = 'Row '.$row['line'].': '.$error;
                }
            }

            if ($dryRun || $report['errors'] !== []) {
                DB::rollBack();
            } else {
                DB::commit();
                $report['saved'] = true;
            }
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $report;
    }

    /** @param array<string, string> $v */
    private function importRow(array $v, ?User $by, array &$report): ?string
    {
        $dioceseName = $v['diocese'] ?? '';
        $churchName = $v['church'] ?? '';
        $archdeaconry = $v['archdeaconry'] ?? '';
        $parish = $v['parish'] ?? '';

        if ($dioceseName === '') {
            return 'the diocese is blank.';
        }
        if ($churchName === '') {
            return 'the church name is blank.';
        }
        foreach (['church' => $churchName, 'parish' => $parish, 'archdeaconry' => $archdeaconry] as $label => $name) {
            if (mb_strlen($name) > 160) {
                return "the {$label} name is longer than 160 characters.";
            }
        }

        $dioceseId = $this->dioceses[$this->key($this->bareDiocese($dioceseName))] ?? null;
        if ($dioceseId === null) {
            return "\"{$dioceseName}\" is not a diocese on the platform. Use the name as it appears under Church Structure, for example \"Kampala\" or \"Kampala Diocese\".";
        }
        if ($by !== null && ! $this->scope->canManage($by, $dioceseId)) {
            return "you can only import churches into dioceses you manage (not {$dioceseName}).";
        }
        if ($archdeaconry !== '' && $parish === '') {
            return 'a church goes under a parish. Add the parish, or leave the archdeaconry blank.';
        }

        $contact = $this->contact($v);
        if (is_string($contact)) {
            return $contact;
        }

        $parentId = $dioceseId;
        if ($archdeaconry !== '') {
            $parentId = $this->findOrCreate($parentId, 'archdeaconry', $archdeaconry, $report)->id;
        }
        if ($parish !== '') {
            $parentId = $this->findOrCreate($parentId, 'parish', $parish, $report)->id;
        }

        $church = $this->findOrCreate($parentId, 'local_church', $churchName, $report, $created);

        $unitChanges = array_filter([
            'address' => $contact['address'],
            'latitude' => $contact['latitude'],
            'longitude' => $contact['longitude'],
            'phone' => $contact['phone'],
            'email' => $contact['email'],
        ], fn ($value) => $value !== null);
        if ($unitChanges !== []) {
            $church->fill($unitChanges);
            if (! $created && $church->isDirty()) {
                $report['updated']++;
            }
            $church->save();
        }

        $locationFields = array_filter($contact, fn ($value) => $value !== null);
        if ($locationFields !== []) {
            $location = ChurchLocation::query()->firstOrNew(['organisation_unit_id' => $church->id]);
            $location->fill($locationFields);
            if ($location->isDirty()) {
                $location->save();
                $report['locations']++;
                if ($location->latitude !== null && $location->longitude !== null) {
                    $report['mapped']++;
                }
            }
        }

        return null;
    }

    /**
     * Validated contact and location values, null where the cell is blank, or an error.
     *
     * @param  array<string, string>  $v
     * @return array<string, string|float|null>|string
     */
    private function contact(array $v): array|string
    {
        $blank = fn (string $key) => ($v[$key] ?? '') === '' ? null : $v[$key];

        $lat = $blank('latitude');
        $lng = $blank('longitude');
        if (($lat === null) !== ($lng === null)) {
            return 'give both latitude and longitude, or neither.';
        }
        if ($lat !== null) {
            if (! is_numeric($lat) || ! is_numeric($lng)) {
                return 'latitude and longitude must be decimal numbers, such as 0.3136 and 32.5811.';
            }
            $lat = (float) $lat;
            $lng = (float) $lng;
            if ($lat < self::LAT_RANGE[0] || $lat > self::LAT_RANGE[1] || $lng < self::LNG_RANGE[0] || $lng > self::LNG_RANGE[1]) {
                return 'that latitude and longitude is outside Uganda. Check the numbers are not swapped.';
            }
        }

        $email = $blank('email');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return "\"{$email}\" is not a valid email address.";
        }

        $limits = ['address' => 255, 'service_times' => 1000, 'youth_fellowship_times' => 1000, 'phone' => 40, 'email' => 190];
        foreach ($limits as $key => $max) {
            if (mb_strlen((string) $blank($key)) > $max) {
                return str_replace('_', ' ', $key)." is longer than {$max} characters.";
            }
        }

        return [
            'address' => $blank('address'),
            'latitude' => $lat,
            'longitude' => $lng,
            'service_times' => $blank('service_times'),
            'youth_fellowship_times' => $blank('youth_fellowship_times'),
            'phone' => $blank('phone'),
            'email' => $email,
        ];
    }

    private function findOrCreate(int $parentId, string $type, string $name, array &$report, ?bool &$created = null): OrganisationUnit
    {
        $key = $parentId.'|'.$type.'|'.$this->key($name);
        $created = false;

        if (! isset($this->units[$key])) {
            $this->units[$key] = OrganisationUnit::query()->create([
                'parent_id' => $parentId,
                'type' => $type,
                'name' => $name,
                'is_active' => true,
            ]);
            $report['created'][$type]++;
            $created = true;
        }

        return $this->units[$key];
    }

    private function loadUnits(): void
    {
        $this->units = [];
        $this->dioceses = [];

        OrganisationUnit::query()
            ->whereIn('type', ['diocese', 'archdeaconry', 'parish', 'local_church'])
            ->orderBy('id')
            ->get()
            ->each(function (OrganisationUnit $unit): void {
                if ($unit->type === 'diocese') {
                    if ($unit->is_active) {
                        $this->dioceses[$this->key($this->bareDiocese($unit->name))] ??= (int) $unit->id;
                        if ($unit->code) {
                            $this->dioceses[$this->key($unit->code)] ??= (int) $unit->id;
                        }
                    }

                    return;
                }

                $this->units[$unit->parent_id.'|'.$unit->type.'|'.$this->key($unit->name)] ??= $unit;
            });
    }

    /** "Diocese of Kampala", "Kampala Diocese" and "Kampala" all mean the same diocese. */
    private function bareDiocese(string $name): string
    {
        $name = preg_replace('/^(the\s+)?diocese\s+of\s+/i', '', trim($name)) ?? $name;

        return preg_replace('/\s+diocese$/i', '', $name) ?? $name;
    }

    private function key(string $name): string
    {
        $name = mb_strtolower(Str::squish($name));

        // Treat "St Paul's", "St. Paul's" and "St Pauls" as the same church.
        return preg_replace(['/\bst\.\s*/u', '/[\'’`]/u'], ['st ', ''], $name) ?? $name;
    }
}
