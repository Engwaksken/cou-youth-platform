<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Support\ChurchOfUgandaDioceses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChurchImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = "diocese,archdeaconry,parish,church,address,latitude,longitude,service_times,youth_fellowship_times,phone,email\n";

    protected function setUp(): void
    {
        parent::setUp();
        ChurchOfUgandaDioceses::seed();
    }

    private function diocese(string $name): OrganisationUnit
    {
        return OrganisationUnit::query()->where('code', ChurchOfUgandaDioceses::code($name))->firstOrFail();
    }

    private function admin(string $role = 'super_admin', ?int $unitId = null): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    private function upload(User $admin, string $csv, bool $dryRun = false)
    {
        return $this->actingAs($admin)
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->from(route('admin.organisation-units.index'))
            ->post(route('admin.organisation-units.import'), [
                'file' => UploadedFile::fake()->createWithContent('churches.csv', $csv),
                'dry_run' => $dryRun ? '1' : '0',
            ]);
    }

    public function test_builds_the_structure_under_each_diocese_and_adds_locations(): void
    {
        $csv = self::HEAD
            ."Kampala,Namirembe,Mengo Parish,St Paul's Mengo,Mengo Hill,0.3021,32.5603,\"Sun 8am, 10am\",Fri 5pm,0772000001,mengo@example.org\n"
            ."Kampala Diocese,Namirembe,Mengo Parish,St John's Kisenyi,,,,,,,\n"
            ."Diocese of Mbale,,Nabumali Parish,Nabumali Church,,,,,,,\n";

        $this->upload($this->admin(), $csv)
            ->assertRedirect()
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === true
                && $r['created'] === ['archdeaconry' => 1, 'parish' => 2, 'local_church' => 3]
                && $r['locations'] === 1
                && $r['errors'] === []);

        $kampala = $this->diocese('Kampala');
        $archdeaconry = OrganisationUnit::query()->where(['type' => 'archdeaconry', 'name' => 'Namirembe'])->sole();
        $parish = OrganisationUnit::query()->where(['type' => 'parish', 'name' => 'Mengo Parish'])->sole();
        $church = OrganisationUnit::query()->where(['type' => 'local_church', 'name' => "St Paul's Mengo"])->sole();

        $this->assertSame($kampala->id, $archdeaconry->parent_id);
        $this->assertSame($archdeaconry->id, $parish->parent_id);
        $this->assertSame($parish->id, $church->parent_id);
        $this->assertSame('Mengo Hill', $church->address);

        $location = ChurchLocation::query()->where('organisation_unit_id', $church->id)->sole();
        $this->assertSame('Sun 8am, 10am', $location->service_times);
        $this->assertSame('mengo@example.org', $location->email);
        $this->assertEqualsWithDelta(32.5603, (float) $location->longitude, 0.0001);

        // A parish with no archdeaconry sits straight under the diocese.
        $nabumali = OrganisationUnit::query()->where(['type' => 'parish', 'name' => 'Nabumali Parish'])->sole();
        $this->assertSame($this->diocese('Mbale')->id, $nabumali->parent_id);
    }

    public function test_uploading_again_matches_existing_names_instead_of_duplicating(): void
    {
        $admin = $this->admin();
        $this->upload($admin, self::HEAD."Kampala,Namirembe,Mengo Parish,St. Paul's Mengo,,,,,,,\n");

        $this->upload($admin, self::HEAD."kampala , namirembe,MENGO  PARISH,St Pauls Mengo,Mengo Hill,,,,,0772000001,\n")
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === true
                && array_sum($r['created']) === 0
                && $r['updated'] === 1);

        $this->assertSame(1, OrganisationUnit::query()->where('type', 'local_church')->count());
        $this->assertSame('0772000001', OrganisationUnit::query()->where('type', 'local_church')->value('phone'));
    }

    public function test_one_bad_row_saves_nothing_and_says_which_rows_to_fix(): void
    {
        $csv = self::HEAD
            ."Kampala,,Mengo Parish,St Paul's Mengo,,,,,,,\n"
            ."Atlantis,,,Lost Church,,,,,,,\n"
            ."Kampala,,,Swapped Church,,32.56,0.30,,,,\n"
            ."Kampala,Namirembe,,No Parish Church,,,,,,,\n"
            ."Kampala,,,,,,,,,,\n";

        $this->upload($this->admin(), $csv)
            ->assertSessionHas('import_report', function ($r) {
                $this->assertFalse($r['saved']);
                $this->assertCount(4, $r['errors']);
                $this->assertStringStartsWith('Row 3: "Atlantis" is not a diocese', $r['errors'][0]);
                $this->assertStringContainsString('Row 4: that latitude and longitude is outside Uganda', $r['errors'][1]);
                $this->assertStringContainsString('Row 5: a church goes under a parish', $r['errors'][2]);
                $this->assertStringContainsString('Row 6: the church name is blank', $r['errors'][3]);

                return true;
            });

        $this->assertSame(0, OrganisationUnit::query()->whereIn('type', ['parish', 'local_church', 'archdeaconry'])->count());
    }

    public function test_check_only_reports_without_saving(): void
    {
        $this->upload($this->admin(), self::HEAD."Kampala,,Mengo Parish,St Paul's Mengo,,,,,,,\n", dryRun: true)
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false
                && $r['dry_run'] === true
                && $r['created']['local_church'] === 1);

        $this->assertSame(0, OrganisationUnit::query()->where('type', 'local_church')->count());
    }

    public function test_a_checked_file_is_saved_with_one_click_without_uploading_again(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $csv = self::HEAD
            ."Kampala,,Kansanga,St. Apollo Kivebulaaya Church,\"Kansanga, Kampala\",,,Sunday 07:00,Friday 18:00,+256779535553,\n"
            ."Kampala,,Kansanga,Kansanga Chapel,,0.2870,32.6060,,,,\n";

        $this->upload($admin, $csv, dryRun: true)
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false && $r['token'] !== null && $r['mapped'] === 1);
        $token = session('import_report')['token'];
        Storage::disk('local')->assertExists('church-imports/'.$token.'.csv');

        $this->actingAs($admin)->get(route('admin.organisation-units.index'))
            ->assertSee('Save these churches now')
            ->assertSee('2 Church Locator entries')
            ->assertSee('1 with map positions; 1 without a latitude and longitude');

        $this->actingAs($admin)
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->post(route('admin.organisation-units.import.confirm'), ['token' => $token])
            ->assertRedirect()
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === true && $r['created']['local_church'] === 2);

        $this->assertSame(2, OrganisationUnit::query()->where('type', 'local_church')->count());
        Storage::disk('local')->assertMissing('church-imports/'.$token.'.csv');

        // The same token cannot save twice.
        $this->actingAs($admin)
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->post(route('admin.organisation-units.import.confirm'), ['token' => $token])
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false && str_contains($r['errors'][0], 'expired or was already saved'));
    }

    public function test_a_wrong_or_old_token_saves_nothing(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->upload($admin, self::HEAD."Kampala,,Kansanga,Kansanga Chapel,,,,,,,\n", dryRun: true);
        $token = session('import_report')['token'];

        $this->actingAs($admin)
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->post(route('admin.organisation-units.import.confirm'), ['token' => '00000000-0000-0000-0000-000000000000'])
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false);
        $this->assertSame(0, OrganisationUnit::query()->where('type', 'local_church')->count());

        // A fresh check that passes again; after an hour it can no longer be saved.
        $this->upload($admin, self::HEAD."Kampala,,Kansanga,Kansanga Chapel,,,,,,,\n", dryRun: true);
        $token = session('import_report')['token'];
        $this->travel(61)->minutes();

        $this->actingAs($admin)
            ->withSession(['auth.two_factor_at' => now()->getTimestamp(), 'auth.password_confirmed_at' => now()->getTimestamp()])
            ->post(route('admin.organisation-units.import.confirm'), ['token' => $token])
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false);
        $this->assertSame(0, OrganisationUnit::query()->where('type', 'local_church')->count());
    }

    public function test_diocese_admin_can_only_import_into_their_own_diocese(): void
    {
        $admin = $this->admin('diocesan_admin', $this->diocese('Kampala')->id);

        $this->upload($admin, self::HEAD."Mbale,,,Nabumali Church,,,,,,,\n")
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === false
                && str_contains($r['errors'][0], 'only import churches into dioceses you manage'));

        $this->upload($admin, self::HEAD."Kampala,,,Kampala Youth Chapel,,,,,,,\n")
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === true);
    }

    public function test_reads_excel_style_files_with_semicolons_and_old_encoding(): void
    {
        $csv = "\xEF\xBB\xBFDiocese;Parish;Church Name;Lat;Lng\r\n"
            .mb_convert_encoding("Kampala;Mengo Parish;Église St Paul;0.30;32.56\r\n", 'Windows-1252', 'UTF-8');

        $this->upload($this->admin(), $csv)
            ->assertSessionHas('import_report', fn ($r) => $r['saved'] === true && $r['locations'] === 1);

        $this->assertTrue(OrganisationUnit::query()->where('name', 'Église St Paul')->exists());
    }

    public function test_template_download_and_admin_page_show_the_import(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.organisation-units.import-template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($admin)->get(route('admin.organisation-units.index'))
            ->assertOk()
            ->assertSee('Import churches and locations');
    }

    public function test_command_imports_a_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'churches');
        file_put_contents($path, self::HEAD."Kampala,,Mengo Parish,St Paul's Mengo,,,,,,,\n");

        $this->artisan('churches:import', ['file' => $path, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, OrganisationUnit::query()->where('type', 'local_church')->count());

        $this->artisan('churches:import', ['file' => $path])->assertSuccessful();
        $this->assertSame(1, OrganisationUnit::query()->where('type', 'local_church')->count());

        unlink($path);
    }
}
