<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\YouthProfile;
use App\Support\ChurchOfUgandaDioceses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileProfileEditTest extends TestCase
{
    use RefreshDatabase;

    private OrganisationUnit $kampala;

    private OrganisationUnit $mbale;

    protected function setUp(): void
    {
        parent::setUp();
        ChurchOfUgandaDioceses::seed();
        $this->kampala = OrganisationUnit::query()->where('code', ChurchOfUgandaDioceses::code('Kampala'))->firstOrFail();
        $this->mbale = OrganisationUnit::query()->where('code', ChurchOfUgandaDioceses::code('Mbale'))->firstOrFail();
    }

    private function church(string $name, OrganisationUnit $diocese, ?string $parish = null): OrganisationUnit
    {
        $parent = $parish
            ? OrganisationUnit::query()->create(['type' => 'parish', 'name' => $parish, 'parent_id' => $diocese->id, 'is_active' => true])
            : $diocese;

        return OrganisationUnit::query()->create(['type' => 'local_church', 'name' => $name, 'parent_id' => $parent->id, 'is_active' => true]);
    }

    private function member(array $profile = []): User
    {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
        YouthProfile::query()->create([
            'user_id' => $user->id,
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'age_category' => 'youth',
            ...$profile,
        ]);

        return $user;
    }

    public function test_lists_dioceses_and_the_churches_in_one_diocese(): void
    {
        $this->church("St Paul's", $this->kampala, 'Mengo Parish');
        $this->church('Nabumali Church', $this->mbale);

        $this->getJson('/api/v1/profile-options')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->kampala->id, 'name' => 'Kampala Diocese']);

        $this->getJson('/api/v1/profile-options/churches?diocese_id='.$this->kampala->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', "St Paul's")
            ->assertJsonPath('data.0.parish', 'Mengo Parish');

        $this->getJson('/api/v1/profile-options/churches')->assertUnprocessable();
    }

    public function test_member_updates_every_profile_field_from_the_app(): void
    {
        $church = $this->church("St Paul's", $this->kampala, 'Mengo Parish');
        $user = $this->member();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', [
            'date_of_birth' => now()->subYears(25)->toDateString(),
            'diocese_id' => $this->kampala->id,
            'organisation_unit_id' => $church->id,
            'school_institution' => 'Makerere University',
            'phone' => '0772 123456',
            'interests' => ['Music', 'music', ' Football '],
            'talents' => 'Singing, Drums',
            'skills' => [],
            'ministry_interests' => 'Worship',
            'profile_public' => true,
        ])
            ->assertOk()
            ->assertJsonPath('youth_profile.age_category', 'young_adult')
            ->assertJsonPath('youth_profile.diocese_name', 'Kampala Diocese')
            ->assertJsonPath('youth_profile.church_name', "St Paul's")
            ->assertJsonPath('youth_profile.interests', ['Music', 'Football'])
            ->assertJsonPath('youth_profile.talents', ['Singing', 'Drums'])
            ->assertJsonPath('youth_profile.skills', [])
            ->assertJsonPath('youth_profile.profile_public', true);

        $this->assertSame('256772123456', $user->fresh()->phone);
    }

    public function test_church_must_be_in_the_chosen_diocese(): void
    {
        $church = $this->church('Nabumali Church', $this->mbale);
        Sanctum::actingAs($this->member(['diocese_id' => $this->kampala->id]));

        $this->patchJson('/api/v1/me', ['organisation_unit_id' => $church->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('organisation_unit_id');

        $this->patchJson('/api/v1/me', ['diocese_id' => $this->mbale->id, 'organisation_unit_id' => $church->id])->assertOk();
    }

    public function test_changing_diocese_clears_a_church_from_the_old_one(): void
    {
        $church = $this->church("St Paul's", $this->kampala);
        $user = $this->member(['diocese_id' => $this->kampala->id, 'organisation_unit_id' => $church->id]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['diocese_id' => $this->mbale->id])
            ->assertOk()
            ->assertJsonPath('youth_profile.organisation_unit_id', null);
    }

    public function test_member_can_type_a_church_that_is_not_listed(): void
    {
        $church = $this->church("St Paul's", $this->kampala);
        $user = $this->member(['diocese_id' => $this->kampala->id, 'organisation_unit_id' => $church->id]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', [
            'diocese_id' => $this->kampala->id,
            'organisation_unit_id' => null,
            'other_church_name' => '  St Mark Church, Kireka  ',
        ])
            ->assertOk()
            ->assertJsonPath('youth_profile.organisation_unit_id', null)
            ->assertJsonPath('youth_profile.other_church_name', 'St Mark Church, Kireka')
            ->assertJsonPath('youth_profile.church_name', 'St Mark Church, Kireka');

        // Choosing a listed church again replaces the typed name.
        $this->patchJson('/api/v1/me', [
            'diocese_id' => $this->kampala->id,
            'organisation_unit_id' => $church->id,
            'other_church_name' => null,
        ])
            ->assertOk()
            ->assertJsonPath('youth_profile.other_church_name', null)
            ->assertJsonPath('youth_profile.church_name', "St Paul's");

        $this->patchJson('/api/v1/me', [
            'diocese_id' => $this->kampala->id,
            'organisation_unit_id' => $church->id,
            'other_church_name' => 'Somewhere else',
        ])->assertUnprocessable()->assertJsonValidationErrors('other_church_name');
    }

    public function test_changing_diocese_clears_a_typed_church(): void
    {
        $user = $this->member(['diocese_id' => $this->kampala->id, 'other_church_name' => 'St Mark Church']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['diocese_id' => $this->mbale->id])
            ->assertOk()
            ->assertJsonPath('youth_profile.other_church_name', null);
    }

    public function test_age_rules_match_the_website(): void
    {
        Sanctum::actingAs($this->member());

        $this->patchJson('/api/v1/me', ['date_of_birth' => now()->subYears(40)->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_of_birth');

        $this->patchJson('/api/v1/me', ['date_of_birth' => now()->subYears(15)->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_of_birth');
    }

    public function test_a_verified_phone_is_not_changed_here(): void
    {
        $user = $this->member();
        $user->forceFill(['phone' => '+256700000001', 'phone_verified_at' => now()])->save();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['phone' => '0772 999999'])->assertOk();

        $this->assertSame('+256700000001', $user->fresh()->phone);
    }

    public function test_photo_is_saved_on_the_account_and_can_be_removed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profiles/old.jpg', 'x');
        $user = $this->member(['profile_photo' => 'profiles/old.jpg']);
        Sanctum::actingAs($user);

        // Old app builds saved photos on the youth profile; that one is still shown.
        $this->getJson('/api/v1/me')->assertJsonPath('youth_profile.profile_photo', 'profiles/old.jpg');

        $png = base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        $response = $this->patchJson('/api/v1/me', ['profile_photo_base64' => $png, 'profile_photo_name' => 'me.png'])->assertOk();

        $path = $user->fresh()->profile_photo;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertMissing('profiles/old.jpg');
        $response->assertJsonPath('youth_profile.profile_photo', $path);

        $this->patchJson('/api/v1/me', ['remove_photo' => true])->assertOk();
        $this->assertNull($user->fresh()->profile_photo);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_rejects_a_file_that_is_not_a_photo(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->member());

        $this->patchJson('/api/v1/me', ['profile_photo_base64' => base64_encode('not an image'), 'profile_photo_name' => 'x.jpg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile_photo_base64');
    }

    public function test_older_app_builds_sending_only_a_few_fields_still_work(): void
    {
        $user = $this->member(['diocese_id' => $this->kampala->id, 'interests' => ['Music']]);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['name' => 'Grace A', 'email' => 'grace@example.org', 'school_institution' => 'Gayaza', 'profile_public' => false])
            ->assertOk()
            ->assertJsonPath('youth_profile.diocese_id', $this->kampala->id)
            ->assertJsonPath('youth_profile.interests', ['Music']);
    }

    public function test_staff_saving_account_details_does_not_get_a_youth_profile(): void
    {
        Storage::fake('public');
        $staff = User::factory()->create();
        Sanctum::actingAs($staff);

        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        $this->patchJson('/api/v1/me', ['name' => 'Rev. Okello', 'profile_photo_base64' => $png, 'profile_photo_name' => 'me.png'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Rev. Okello')
            ->assertJsonPath('youth_profile', null);

        $this->assertNotNull($staff->fresh()->profile_photo);
        $this->assertFalse(YouthProfile::query()->where('user_id', $staff->id)->exists());
    }
}
