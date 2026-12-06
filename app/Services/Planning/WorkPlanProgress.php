<?php

declare(strict_types=1);

namespace App\Services\Planning;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A work plan's progress comes from its activities: the average progress of the
 * activities that are not cancelled. A plan without activities keeps the figure
 * typed in by hand.
 */
final class WorkPlanProgress
{
    /** Average progress of the activities that are not cancelled, 0–100. */
    public static function average(Collection $activities): int
    {
        $live = $activities->where('status', '!=', 'cancelled');

        return $live->isEmpty() ? 0 : (int) round($live->avg(fn ($activity) => (int) $activity->progress_percent));
    }

    /** Store the plan's rolled-up progress, so the list of plans shows it too. */
    public function refresh(int $planId): void
    {
        $activities = DB::table('work_plan_activities')->where('work_plan_id', $planId)->get(['status', 'progress_percent']);
        if ($activities->isEmpty()) {
            return;
        }

        $progress = self::average($activities);
        $plan = DB::table('annual_work_plans')->where('id', $planId)->first(['status']);
        $changes = ['progress_percent' => $progress, 'updated_at' => now()];

        // Starting work moves a planned plan along; it is never marked complete by itself.
        if ($plan && $plan->status === 'planned' && $activities->contains(fn ($a) => in_array($a->status, ['in_progress', 'completed'], true))) {
            $changes['status'] = 'in_progress';
        }

        DB::table('annual_work_plans')->where('id', $planId)->update($changes);
    }
}
