<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Planning\WorkPlanProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * One annual work plan in full: its outcomes (with indicators and targets), milestones,
 * activities and risks. Progress rolls up from the activities to the outcomes and the plan.
 */
class WorkPlanController extends Controller
{
    /** Section in the URL => [table, singular label]. */
    public const SECTIONS = [
        'outcomes' => ['work_plan_outcomes', 'Outcome'],
        'milestones' => ['work_plan_milestones', 'Milestone'],
        'activities' => ['work_plan_activities', 'Activity'],
        'risks' => ['work_plan_risks', 'Risk'],
    ];

    public const ACTIVITY_STATUSES = ['not_started' => 'Not started', 'in_progress' => 'In progress', 'completed' => 'Completed', 'delayed' => 'Delayed', 'cancelled' => 'Cancelled'];

    public const MILESTONE_STATUSES = ['pending' => 'Pending', 'achieved' => 'Achieved', 'missed' => 'Missed'];

    public const LEVELS = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];

    public function __construct(private readonly WorkPlanProgress $progress) {}

    public function show(int $id): View
    {
        $plan = DB::table('annual_work_plans')->where('id', $id)->first();
        abort_unless($plan, 404);

        $outcomes = DB::table('work_plan_outcomes')->where('work_plan_id', $id)->orderBy('sort_order')->orderBy('id')->get();
        $milestones = DB::table('work_plan_milestones')->where('work_plan_id', $id)->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id')->get();
        $activities = DB::table('work_plan_activities')->where('work_plan_id', $id)->orderByRaw('start_date IS NULL')->orderBy('start_date')->orderBy('id')->get();
        $risks = DB::table('work_plan_risks')->where('work_plan_id', $id)->orderByRaw("status = 'closed'")->orderBy('id')->get();

        $today = now()->toDateString();
        foreach ($activities as $activity) {
            $activity->is_overdue = $activity->end_date && $activity->end_date < $today && ! in_array($activity->status, ['completed', 'cancelled'], true);
        }
        foreach ($milestones as $milestone) {
            $milestone->is_overdue = $milestone->due_date && $milestone->due_date < $today && $milestone->status === 'pending';
        }
        foreach ($outcomes as $outcome) {
            $mine = $activities->where('outcome_id', $outcome->id);
            $outcome->activity_count = $mine->count();
            $outcome->progress = WorkPlanProgress::average($mine);
            $outcome->budget = (float) $mine->sum('budget');
        }

        $live = $activities->where('status', '!=', 'cancelled');
        $summary = [
            'progress' => $activities->isEmpty() ? (int) $plan->progress_percent : WorkPlanProgress::average($activities),
            'activities_done' => $live->where('status', 'completed')->count(),
            'activities' => $live->count(),
            'milestones_done' => $milestones->where('status', 'achieved')->count(),
            'milestones' => $milestones->count(),
            'overdue' => $activities->where('is_overdue', true)->count() + $milestones->where('is_overdue', true)->count(),
            'planned' => (float) $live->sum('budget'),
            'spent' => (float) $activities->sum('spent'),
            'open_risks' => $risks->where('status', 'open')->count(),
        ];

        return view('admin.planning.work-plan-show', compact('plan', 'outcomes', 'milestones', 'activities', 'risks', 'summary'));
    }

    public function storeItem(Request $request, int $id, string $section): RedirectResponse
    {
        [$table, $label] = $this->section($id, $section);
        $data = $this->validated($request, $id, $section);
        $data['work_plan_id'] = $id;
        $data['created_at'] = $data['updated_at'] = now();
        if ($section === 'outcomes') {
            $data['sort_order'] = (int) DB::table($table)->where('work_plan_id', $id)->max('sort_order') + 1;
        }
        DB::table($table)->insert($data);
        $this->progress->refresh($id);

        return $this->back($id, $section, $label.' added.');
    }

    public function updateItem(Request $request, int $id, string $section, int $item): RedirectResponse
    {
        [$table, $label] = $this->section($id, $section);
        abort_unless(DB::table($table)->where('work_plan_id', $id)->where('id', $item)->exists(), 404);
        $data = $this->validated($request, $id, $section, $item);
        $data['updated_at'] = now();
        DB::table($table)->where('id', $item)->update($data);
        $this->progress->refresh($id);

        return $this->back($id, $section, $label.' updated.');
    }

    public function destroyItem(int $id, string $section, int $item): RedirectResponse
    {
        [$table, $label] = $this->section($id, $section);
        DB::table($table)->where('work_plan_id', $id)->where('id', $item)->delete();
        $this->progress->refresh($id);

        return $this->back($id, $section, $label.' removed.');
    }

    /** @return array{0: string, 1: string} */
    private function section(int $id, string $section): array
    {
        abort_unless(isset(self::SECTIONS[$section]) && DB::table('annual_work_plans')->where('id', $id)->exists(), 404);

        return self::SECTIONS[$section];
    }

    private function back(int $id, string $section, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.work-plans.show', $id).'#plan-'.$section)->with('success', $message);
    }

    private function validated(Request $request, int $planId, string $section, ?int $itemId = null): array
    {
        $inPlan = fn (string $table) => Rule::exists($table, 'id')->where('work_plan_id', $planId);

        $data = $request->validate(match ($section) {
            'outcomes' => [
                'title' => 'required|string|max:180',
                'description' => 'nullable|string|max:5000',
                'indicator' => 'nullable|string|max:255',
                'baseline' => 'nullable|string|max:255',
                'target' => 'nullable|string|max:255',
                'achieved' => 'nullable|string|max:255',
            ],
            'milestones' => [
                'title' => 'required|string|max:180',
                'outcome_id' => ['nullable', 'integer', $inPlan('work_plan_outcomes')],
                'due_date' => 'nullable|date',
                'status' => ['required', Rule::in(array_keys(self::MILESTONE_STATUSES))],
                'achieved_on' => 'nullable|date',
                'notes' => 'nullable|string|max:5000',
            ],
            'activities' => [
                'title' => 'required|string|max:180',
                'outcome_id' => ['nullable', 'integer', $inPlan('work_plan_outcomes')],
                'milestone_id' => ['nullable', 'integer', $inPlan('work_plan_milestones')],
                'description' => 'nullable|string|max:5000',
                'responsible_person' => 'nullable|string|max:180',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'budget' => 'nullable|numeric|min:0',
                'spent' => 'nullable|numeric|min:0',
                'status' => ['required', Rule::in(array_keys(self::ACTIVITY_STATUSES))],
                'progress_percent' => 'nullable|integer|min:0|max:100',
            ],
            'risks' => [
                'title' => 'required|string|max:180',
                'likelihood' => ['required', Rule::in(array_keys(self::LEVELS))],
                'impact' => ['required', Rule::in(array_keys(self::LEVELS))],
                'mitigation' => 'nullable|string|max:5000',
                'owner' => 'nullable|string|max:180',
                'status' => ['required', Rule::in(['open', 'closed'])],
            ],
        });

        if ($section === 'activities') {
            $data['budget'] = (float) ($data['budget'] ?? 0);
            $data['spent'] = (float) ($data['spent'] ?? 0);
            // A finished activity is 100% done; one not started yet is 0%.
            $data['progress_percent'] = match ($data['status']) {
                'completed' => 100,
                'not_started' => 0,
                default => (int) ($data['progress_percent'] ?? 0),
            };
        }

        if ($section === 'milestones') {
            $data['achieved_on'] = $data['status'] === 'achieved' ? ($data['achieved_on'] ?? now()->toDateString()) : null;
        }

        return $data;
    }
}
