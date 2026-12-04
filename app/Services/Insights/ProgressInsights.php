<?php

declare(strict_types=1);

namespace App\Services\Insights;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Counts over time and course progress for the admin charts. Each bucket is its
 * own small COUNT query, so this works the same on SQLite and MySQL.
 */
final class ProgressInsights
{
    /**
     * @return list<array{label: string, full_label: string, value: float}>
     */
    public function monthly(EloquentBuilder|QueryBuilder $query, string $column = 'created_at', int $months = 6, ?string $sumColumn = null): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);

        return collect(range(0, $months - 1))->map(function (int $offset) use ($query, $column, $start, $sumColumn): array {
            $from = $start->addMonths($offset);
            $bucket = (clone $query)->where($column, '>=', $from)->where($column, '<', $from->addMonth());

            return [
                'label' => $from->format('M'),
                'full_label' => $from->format('F Y'),
                'value' => (float) ($sumColumn ? $bucket->sum($sumColumn) : $bucket->count()),
            ];
        })->all();
    }

    /**
     * @return list<array{label: string, full_label: string, value: float}>
     */
    public function weekly(EloquentBuilder|QueryBuilder $query, string $column, int $weeks = 8): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);

        return collect(range(0, $weeks - 1))->map(function (int $offset) use ($query, $column, $start): array {
            $from = $start->addWeeks($offset);

            return [
                'label' => $from->format('j M'),
                'full_label' => 'Week of '.$from->format('j F Y'),
                'value' => (float) (clone $query)->where($column, '>=', $from)->where($column, '<', $from->addWeek())->count(),
            ];
        })->all();
    }

    /**
     * Not started / in progress / completed learners for the busiest courses.
     *
     * @param  EloquentBuilder|QueryBuilder  $courseIds  a query selecting the course ids in scope
     * @return list<array{label: string, total: int, segments: array{not_started: int, in_progress: int, completed: int}}>
     */
    public function courseProgress(EloquentBuilder|QueryBuilder $courseIds, int $limit = 8): array
    {
        return DB::table('course_enrolments as e')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->whereIn('e.course_id', $courseIds)
            ->groupBy('e.course_id', 'c.title')
            ->selectRaw('c.title as title, COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN e.completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed')
            ->selectRaw('SUM(CASE WHEN e.completed_at IS NULL AND e.progress_percent > 0 THEN 1 ELSE 0 END) as in_progress')
            ->orderByDesc('total')
            ->orderBy('c.title')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'label' => (string) $row->title,
                'total' => (int) $row->total,
                'segments' => [
                    'not_started' => (int) $row->total - (int) $row->completed - (int) $row->in_progress,
                    'in_progress' => (int) $row->in_progress,
                    'completed' => (int) $row->completed,
                ],
            ])
            ->all();
    }
}
