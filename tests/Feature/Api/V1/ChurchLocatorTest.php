<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\ChurchLocation;
use App\Models\OrganisationUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ChurchLocatorTest extends TestCase
{
    use RefreshDatabase;

    private function church(string $name, OrganisationUnit $parent, array $location = []): ChurchLocation
    {
        $unit = OrganisationUnit::query()->create(['type' => 'local_church', 'name' => $name, 'parent_id' => $parent->id, 'is_active' => true]);

        return ChurchLocation::query()->create(['organisation_unit_id' => $unit->id, ...$location]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $kampala = OrganisationUnit::query()->create(['type' => 'diocese', 'name' => 'Kampala Diocese', 'is_active' => true]);
        $ntinda = OrganisationUnit::query()->create(['type' => 'parish', 'name' => 'Ntinda Parish', 'parent_id' => $kampala->id, 'is_active' => true]);
        $mbarara = OrganisationUnit::query()->create(['type' => 'diocese', 'name' => 'Ankole Diocese', 'is_active' => true]);

        $this->church("St Luke's", $ntinda, ['address' => 'Ntinda Road', 'latitude' => 0.3540, 'longitude' => 32.6140]);
        $this->church('All Saints', $kampala, ['address' => 'Nakasero Hill', 'latitude' => 0.3200, 'longitude' => 32.5800]);
        $this->church('St James', $mbarara, ['address' => 'Ruharo', 'latitude' => -0.6070, 'longitude' => 30.6580]);
    }

    public function test_search_matches_name_address_parish_and_diocese(): void
    {
        $names = fn (string $q) => collect($this->getJson('/api/v1/church-locator?q='.urlencode($q))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(["St Luke's"], $names('luke'));
        $this->assertSame(['All Saints'], $names('nakasero'));
        $this->assertSame(["St Luke's"], $names('ntinda parish'));
        $this->assertSame(['All Saints', "St Luke's"], $names('kampala'));
        $this->assertSame(['St James'], $names('ankole'));
        $this->assertSame([], $names('gulu'));
    }

    public function test_results_carry_name_parish_and_diocese(): void
    {
        $row = $this->getJson('/api/v1/church-locator?q=luke')->json('data.0');

        $this->assertSame('Ntinda Parish', $row['parish']);
        $this->assertSame('Kampala Diocese', $row['diocese']);
    }

    public function test_nearest_churches_come_first_with_distance(): void
    {
        $rows = $this->getJson('/api/v1/church-locator?lat=0.3476&lng=32.5825')->assertOk()->json('data');

        $this->assertSame(['All Saints', "St Luke's", 'St James'], array_column($rows, 'name'));
        $this->assertLessThan($rows[1]['distance_km'], $rows[0]['distance_km']);
    }
}
