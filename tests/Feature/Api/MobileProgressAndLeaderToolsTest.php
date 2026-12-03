<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\OrganisationUnit;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileProgressAndLeaderToolsTest extends TestCase
{
    use RefreshDatabase;

    private function youth(string $name, ?OrganisationUnit $church = null): User
    {
        $user = User::factory()->create(['name' => $name]);
        YouthProfile::query()->create([
            'user_id' => $user->id,
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'age_category' => 'youth',
            'organisation_unit_id' => $church?->id,
        ]);

        return $user;
    }

    private function staff(string $role, ?int $unitId = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => $role, 'organisation_unit_id' => $unitId, 'is_active' => true]);

        return $user;
    }

    public function test_member_gets_their_own_progress(): void
    {
        $user = $this->youth('Grace');
        $course = Course::query()->create(['title' => 'Faith Foundations', 'is_published' => true]);
        CourseEnrolment::query()->create(['course_id' => $course->id, 'user_id' => $user->id, 'progress_percent' => 40]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/progress')
            ->assertOk()
            ->assertJsonPath('data.courses.0.title', 'Faith Foundations')
            ->assertJsonPath('data.courses.0.status', 'in_progress')
            ->assertJsonPath('data.totals.enrolled', 1)
            ->assertJsonPath('data.next_steps.0.target.screen', 'profile')
            ->assertJsonStructure(['data' => ['profile' => ['percent', 'checks', 'missing'], 'engagement' => ['streak_current'], 'academy']]);
    }

    public function test_me_describes_the_account_kind(): void
    {
        Sanctum::actingAs($this->youth('Grace'));
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('account.is_admin', false)
            ->assertJsonPath('account.has_youth_profile', true)
            ->assertJsonPath('account.can_view_youth_progress', false)
            ->assertJsonPath('account.admin_url', null);

        $unit = OrganisationUnit::query()->create(['name' => 'Mine Diocese', 'type' => 'diocese']);
        Sanctum::actingAs($this->staff('diocesan_admin', $unit->id));
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('account.is_admin', true)
            ->assertJsonPath('account.has_youth_profile', false)
            ->assertJsonPath('account.can_view_youth_progress', true)
            ->assertJsonPath('account.roles.0.label', 'Diocesan Admin')
            ->assertJsonPath('account.roles.0.unit', 'Mine Diocese');

        Sanctum::actingAs($this->staff('finance_admin'));
        $this->getJson('/api/v1/me')->assertJsonPath('account.is_admin', true)->assertJsonPath('account.can_view_youth_progress', false);
    }

    public function test_leader_lists_only_youth_in_their_units(): void
    {
        $mine = OrganisationUnit::query()->create(['name' => 'Mine Diocese', 'type' => 'diocese']);
        $church = OrganisationUnit::query()->create(['name' => 'St Paul', 'type' => 'local_church', 'parent_id' => $mine->id]);
        $other = OrganisationUnit::query()->create(['name' => 'Other', 'type' => 'local_church']);
        $inside = $this->youth('Inside Youth', $church);
        $outside = $this->youth('Outside Youth', $other);

        Sanctum::actingAs($this->staff('diocesan_admin', $mine->id));

        $this->getJson('/api/v1/admin/youth-progress')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Inside Youth')
            ->assertJsonPath('data.0.church', 'St Paul')
            ->assertJsonPath('stats.youth', 1)
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/admin/youth-progress?q=nobody')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/admin/youth-progress/{$inside->id}")->assertOk()->assertJsonPath('data.member.name', 'Inside Youth')->assertJsonPath('data.next_steps', []);
        $this->getJson("/api/v1/admin/youth-progress/{$outside->id}")->assertNotFound();
    }

    public function test_roles_without_youth_oversight_and_youth_are_refused(): void
    {
        Sanctum::actingAs($this->staff('finance_admin'));
        $this->getJson('/api/v1/admin/youth-progress')->assertForbidden();

        Sanctum::actingAs($this->youth('Grace'));
        $this->getJson('/api/v1/admin/youth-progress')->assertForbidden();
    }

    public function test_api_admin_routes_keep_super_admin_only_rules(): void
    {
        $unit = OrganisationUnit::query()->create(['name' => 'Mine Diocese', 'type' => 'diocese']);
        Sanctum::actingAs($this->staff('diocesan_admin', $unit->id));

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_signs_in_on_mobile_with_a_one_time_code(): void
    {
        config(['cou_auth.admin_two_factor' => true]);
        $sent = [];
        $this->app->instance(SmsSender::class, new class($sent) extends SmsSender
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $message): bool
            {
                $this->sent[] = $message;

                return true;
            }
        });

        $admin = $this->staff('super_admin', null, ['password' => Hash::make('Password123!'), 'phone' => '256772000999', 'phone_verified_at' => now()]);

        $challenge = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'Password123!'])
            ->assertStatus(202)
            ->assertJsonPath('two_factor_required', true)
            ->json('challenge');

        preg_match('/\b(\d{6})\b/', (string) end($sent), $match);

        $this->postJson('/api/v1/auth/two-factor/verify', ['challenge' => $challenge, 'code' => $match[1]])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonPath('account.is_admin', true)
            ->assertJsonPath('account.can_view_youth_progress', true);
    }
}
