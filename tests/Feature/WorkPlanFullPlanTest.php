<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserOrganisationRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A work plan is built out in full after it is added: outcomes, milestones, activities and risks. */
final class WorkPlanFullPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->admin = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $this->admin->id, 'role' => 'super_admin', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_adding_a_plan_opens_the_full_plan(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.work-plans.store'), [
            'year' => 2027, 'title' => 'Youth leadership 2027', 'status' => 'planned', 'budget' => 5000000,
        ]);

        $id = (int) DB::table('annual_work_plans')->value('id');
        $response->assertRedirect(route('admin.work-plans.show', $id));

        $this->get(route('admin.work-plans.show', $id))->assertOk()
            ->assertSee('Youth leadership 2027')
            ->assertSee('Build out this plan')
            ->assertSee('id="plan-outcomes"', false)
            ->assertSee('id="plan-milestones"', false)
            ->assertSee('id="plan-activities"', false)
            ->assertSee('id="plan-risks"', false)
            ->assertSee('Add the first outcome');
    }

    public function test_full_plan_with_outcomes_milestones_activities_and_risks(): void
    {
        $id = $this->plan();
        $as = $this->actingAs($this->admin);

        $as->post(route('admin.work-plans.items.store', [$id, 'outcomes']), [
            'title' => 'More youth leading in church', 'indicator' => 'Youth on church committees', 'baseline' => '40', 'target' => '120', 'achieved' => '65',
        ])->assertRedirect(route('admin.work-plans.show', $id).'#plan-outcomes');
        $outcome = (int) DB::table('work_plan_outcomes')->value('id');

        $as->post(route('admin.work-plans.items.store', [$id, 'milestones']), [
            'title' => 'Leaders trained', 'outcome_id' => $outcome, 'due_date' => '2026-11-30', 'status' => 'pending',
        ])->assertSessionHasNoErrors();
        $milestone = (int) DB::table('work_plan_milestones')->value('id');

        $as->post(route('admin.work-plans.items.store', [$id, 'activities']), [
            'title' => 'Leadership training', 'outcome_id' => $outcome, 'milestone_id' => $milestone, 'responsible_person' => 'Youth coordinator',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-03', 'budget' => 800000, 'spent' => 750000, 'status' => 'completed', 'progress_percent' => 40,
        ])->assertSessionHasNoErrors();
        $as->post(route('admin.work-plans.items.store', [$id, 'activities']), [
            'title' => 'Mentoring visits', 'outcome_id' => $outcome, 'start_date' => '2026-04-01', 'end_date' => '2026-12-31',
            'budget' => 400000, 'status' => 'in_progress', 'progress_percent' => 50,
        ])->assertSessionHasNoErrors();
        $as->post(route('admin.work-plans.items.store', [$id, 'activities']), [
            'title' => 'Dropped idea', 'status' => 'cancelled', 'budget' => 999999,
        ])->assertSessionHasNoErrors();

        $as->post(route('admin.work-plans.items.store', [$id, 'risks']), [
            'title' => 'Low turnout in rainy season', 'likelihood' => 'high', 'impact' => 'medium', 'mitigation' => 'Schedule in dry months', 'status' => 'open',
        ])->assertSessionHasNoErrors();

        // Completed counts as 100%; cancelled work is left out: (100 + 50) / 2.
        $this->assertSame(100, (int) DB::table('work_plan_activities')->where('title', 'Leadership training')->value('progress_percent'));
        $plan = DB::table('annual_work_plans')->find($id);
        $this->assertSame(75, (int) $plan->progress_percent);
        $this->assertSame('in_progress', $plan->status);

        $this->get(route('admin.work-plans.show', $id))->assertOk()
            ->assertSee('75%')
            ->assertSee('More youth leading in church')->assertSee('Youth on church committees')
            ->assertSee('Leaders trained')->assertSee('Overdue')
            ->assertSee('Leadership training')->assertSee('Youth coordinator')
            ->assertSee('1,200,000')->assertSee('750,000 spent')
            ->assertSee('Low turnout in rainy season')
            ->assertSee('1/2')
            ->assertDontSee('Build out this plan');

        $this->get(route('admin.work-plans.index'))->assertOk()
            ->assertSee('1 outcomes · 1 milestones · 3 activities')
            ->assertSee(route('admin.work-plans.show', $id));
    }

    public function test_milestone_achieved_and_items_edited_and_removed(): void
    {
        $id = $this->plan();
        $as = $this->actingAs($this->admin);
        $as->post(route('admin.work-plans.items.store', [$id, 'milestones']), ['title' => 'Camp held', 'status' => 'pending']);
        $milestone = (int) DB::table('work_plan_milestones')->value('id');

        $as->put(route('admin.work-plans.items.update', [$id, 'milestones', $milestone]), ['title' => 'Camp held', 'status' => 'achieved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-06', (string) DB::table('work_plan_milestones')->value('achieved_on'));

        $as->post(route('admin.work-plans.items.store', [$id, 'activities']), ['title' => 'Book venue', 'milestone_id' => $milestone, 'status' => 'in_progress', 'progress_percent' => 30]);
        $as->delete(route('admin.work-plans.items.destroy', [$id, 'milestones', $milestone]))->assertRedirect();
        $this->assertSame(0, DB::table('work_plan_milestones')->count());
        $this->assertNull(DB::table('work_plan_activities')->value('milestone_id'), 'Activities stay, unlinked.');
    }

    public function test_items_must_belong_to_the_plan(): void
    {
        $id = $this->plan();
        $other = $this->plan('Other plan');
        $this->actingAs($this->admin)->post(route('admin.work-plans.items.store', [$other, 'outcomes']), ['title' => 'Elsewhere']);
        $foreignOutcome = (int) DB::table('work_plan_outcomes')->value('id');

        $this->actingAs($this->admin)->post(route('admin.work-plans.items.store', [$id, 'activities']), [
            'title' => 'Sneaky', 'outcome_id' => $foreignOutcome, 'status' => 'not_started',
        ])->assertSessionHasErrors('outcome_id');

        $this->actingAs($this->admin)->put(route('admin.work-plans.items.update', [$id, 'outcomes', $foreignOutcome]), ['title' => 'Hijack'])
            ->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.work-plans.items.destroy', [$id, 'outcomes', $foreignOutcome]));
        $this->assertSame(1, DB::table('work_plan_outcomes')->count());

        $this->actingAs($this->admin)->get(route('admin.work-plans.show', 999))->assertNotFound();
    }

    public function test_deleting_a_plan_removes_its_sections(): void
    {
        $id = $this->plan();
        $this->actingAs($this->admin)->post(route('admin.work-plans.items.store', [$id, 'activities']), ['title' => 'Something', 'status' => 'not_started']);

        $this->actingAs($this->admin)->delete(route('admin.work-plans.destroy', $id))->assertRedirect(route('admin.work-plans.index'));
        $this->assertSame(0, DB::table('work_plan_activities')->count());
    }

    private function plan(string $title = 'Youth plan 2026'): int
    {
        return (int) DB::table('annual_work_plans')->insertGetId([
            'year' => 2026, 'title' => $title, 'status' => 'planned', 'budget' => 3000000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
