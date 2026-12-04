<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AiAnswerReport;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Safeguarding\AgeCategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Rules the app stores require: minimum age 13 and reporting of AI answers. */
final class StorePolicyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function registration(int $age): array
    {
        return [
            'name' => 'Young Member',
            'email' => 'young@example.test',
            'password' => 'StrongPass9',
            'password_confirmation' => 'StrongPass9',
            'date_of_birth' => now()->subYears($age)->subDay()->toDateString(),
            'guardian_name' => 'Parent Member',
            'guardian_relationship' => 'Parent',
            'guardian_phone' => '+256700000000',
            'guardian_email' => 'parent@example.test',
            'guardian_confirmed' => true,
        ];
    }

    public function test_twelve_year_olds_cannot_register(): void
    {
        $this->postJson('/api/v1/register', $this->registration(12))->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'young@example.test']);
    }

    public function test_thirteen_year_olds_register_as_teens(): void
    {
        $this->postJson('/api/v1/register', $this->registration(13))
            ->assertCreated()
            ->assertJsonPath('data.category', 'teen');
    }

    public function test_age_rule_message_names_the_new_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ages 13 to 35');

        app(AgeCategoryService::class)->resolve(now()->subYears(12)->subDay()->toDateString());
    }

    public function test_member_reports_an_assistant_answer(): void
    {
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->postJson('/api/v1/chatbot/reports', [
            'question' => 'Where is the next event?',
            'answer' => 'Some unhelpful answer.',
            'reason' => 'inaccurate',
            'details' => 'It named the wrong church.',
        ])->assertCreated();

        $this->assertDatabaseHas('ai_answer_reports', [
            'user_id' => $member->id,
            'reason' => 'inaccurate',
            'status' => 'open',
        ]);
    }

    public function test_reports_need_a_known_reason_and_a_signed_in_member(): void
    {
        $this->postJson('/api/v1/chatbot/reports', ['question' => 'Q', 'answer' => 'A', 'reason' => 'inaccurate'])
            ->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/chatbot/reports', ['question' => 'Q', 'answer' => 'A', 'reason' => 'spam'])
            ->assertJsonValidationErrors('reason');
    }

    public function test_admin_sees_and_reviews_reports(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        $report = AiAnswerReport::query()->create([
            'question' => 'Tell me about prayer',
            'answer' => 'A reported answer',
            'reason' => 'offensive',
            'status' => 'open',
        ]);

        $this->actingAs($admin)->get(route('admin.ai.index'))->assertOk()
            ->assertSee('id="ai-reports"', false)
            ->assertSee('A reported answer')
            ->assertSee('Offensive or hurtful');

        $this->actingAs($admin)->post(route('admin.ai.reports.review', $report))->assertRedirect();

        $this->assertSame('reviewed', $report->fresh()->status);
        $this->assertSame($admin->id, $report->fresh()->reviewed_by);
    }

    public function test_admin_deletes_selected_reports(): void
    {
        $admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $admin->id, 'role' => 'super_admin', 'is_active' => true]);
        $make = fn (string $answer) => AiAnswerReport::query()->create(['question' => 'Q', 'answer' => $answer, 'reason' => 'inaccurate', 'status' => 'open']);
        [$first, $second, $kept] = [$make('One'), $make('Two'), $make('Three')];

        $this->actingAs($admin)->get(route('admin.ai.index'))->assertOk()
            ->assertSee('id="bulkReportsForm"', false)
            ->assertSee('data-check-item="reports"', false);

        $this->actingAs($admin)->delete(route('admin.ai.reports.bulk-destroy'), ['ids' => [$first->id, $second->id]])
            ->assertRedirect(route('admin.ai.index').'#ai-reports')
            ->assertSessionHas('success', '2 reported answer(s) deleted.');

        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
        $this->assertModelExists($kept);
    }
}
