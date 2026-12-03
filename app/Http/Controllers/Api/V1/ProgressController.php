<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Progress\MemberProgress;
use App\Services\Progress\YouthProgressScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Progress for the mobile app: a member's own report, and the leader view of youth in their churches. */
final class ProgressController extends Controller
{
    public function __construct(
        private readonly MemberProgress $progress,
        private readonly YouthProgressScope $scope,
    ) {}

    /** GET /v1/me/progress */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('youthProfile');

        return response()->json(['data' => $this->present($this->progress->report($user))]);
    }

    /** GET /v1/admin/youth-progress?q=&diocese_id=&age=&learning=&page= */
    public function index(Request $request): JsonResponse
    {
        $filters = $this->scope->filters($request);
        $youth = $this->scope->query($request->user(), $filters);
        $users = (clone $youth)->with('youthProfile.organisationUnit', 'youthProfile.diocese')->orderBy('name')->paginate(25)->withQueryString();
        $summaries = $this->progress->summaries($users->getCollection());

        return response()->json([
            'data' => $users->getCollection()->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'photo_url' => $user->photoUrl(),
                'age_group' => $user->youthProfile?->age_category,
                'church' => $user->youthProfile?->organisationUnit?->name,
                'diocese' => $user->youthProfile?->diocese?->name,
                'profile_percent' => $summaries[$user->id]['profile']['percent'],
                'profile_missing' => $summaries[$user->id]['profile']['missing'],
                'courses_enrolled' => $summaries[$user->id]['enrolled'],
                'courses_completed' => $summaries[$user->id]['completed'],
                'average_progress' => $summaries[$user->id]['average'],
                'lessons_done' => $summaries[$user->id]['lessons_done'],
                'certificates' => $summaries[$user->id]['certificates'],
                'last_checkin' => $summaries[$user->id]['last_checkin'],
                'last_activity' => $summaries[$user->id]['last_activity']?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
            'stats' => $this->scope->stats($youth),
            'filters' => [
                'dioceses' => $this->scope->dioceses($request->user())->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->values(),
                'age_groups' => YouthProgressScope::AGE_GROUPS,
                'learning' => YouthProgressScope::LEARNING_FILTERS,
            ],
        ]);
    }

    /** GET /v1/admin/youth-progress/{user} */
    public function show(Request $request, User $user): JsonResponse
    {
        abort_unless($this->scope->canView($request->user(), $user), 404);
        $user->loadMissing('youthProfile.organisationUnit', 'youthProfile.diocese');

        return response()->json([
            'data' => [
                'member' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'photo_url' => $user->photoUrl(),
                    'age_group' => $user->youthProfile?->age_category,
                    'church' => $user->youthProfile?->organisationUnit?->name,
                    'diocese' => $user->youthProfile?->diocese?->name,
                    'joined_at' => $user->created_at?->toIso8601String(),
                ],
            ] + $this->present($this->progress->report($user), forLeader: true),
        ]);
    }

    /** Plain arrays for JSON: no models, dates as ISO strings. */
    private function present(array $report, bool $forLeader = false): array
    {
        $date = static fn ($value): ?string => $value === null ? null : Carbon::parse($value)->toIso8601String();

        return [
            'profile' => [
                'percent' => $report['profile']['percent'],
                'checks' => collect($report['profile']['checks'])->map(fn (bool $done, string $label) => ['label' => $label, 'done' => $done])->values(),
                'missing' => $report['profile']['missing'],
            ],
            'totals' => $report['totals'],
            'courses' => $report['courses']->map(fn (array $row): array => [
                'course_id' => $row['course']?->id,
                'title' => $row['course']?->title ?? 'Course no longer available',
                'status' => $row['status'],
                'percent' => $row['percent'],
                'lessons_done' => $row['lessons_done'],
                'lessons_total' => $row['lessons_total'],
                'quizzes_passed' => $row['quizzes_passed'],
                'quizzes_total' => $row['quizzes_total'],
                'best_score' => $row['best_score'],
                'attempts' => $row['attempts'],
                'certificate_number' => $row['certificate']?->certificate_number,
                'enrolled_at' => $date($row['enrolment']->created_at),
                'completed_at' => $date($row['enrolment']->completed_at),
                'last_activity' => $date($row['last_activity']),
            ])->values(),
            'academy' => $report['academy']->map(fn (array $row): array => [
                'track_id' => $row['track']->id,
                'title' => $row['track']->title,
                'level' => $row['track']->levelLabel(),
                'done' => $row['done'],
                'total' => $row['total'],
                'complete' => $row['complete'],
                'certification_status' => $row['certification']?->status,
                'certificate_number' => $row['certification']?->certificate_number,
            ])->values(),
            'engagement' => [
                'streak_current' => $report['engagement']['streak']['current'],
                'streak_best' => $report['engagement']['streak']['best'],
                'checked_in_today' => $report['engagement']['streak']['checked_in_today'],
                'checkins_30' => $report['engagement']['checkins_30'],
                'last_checkin' => $report['engagement']['last_checkin'],
                'events_registered' => $report['engagement']['events_registered'],
                'events_attended' => $report['engagement']['events_attended'],
                'groups' => $report['engagement']['groups'],
                'group_meetings' => $report['engagement']['group_meetings'],
                'mentorships' => $report['engagement']['mentorships'],
                'mentor_checkins' => $report['engagement']['mentor_checkins'],
                'missions' => $report['engagement']['missions'],
                'surveys' => $report['engagement']['surveys'],
            ],
            // Next steps speak to the member, so the leader view leaves them out.
            'next_steps' => $forLeader ? [] : array_map(fn (array $step): array => [
                'icon' => $step['icon'],
                'text' => $step['text'],
                'target' => $this->stepTarget($step),
            ], $report['next_steps']),
        ];
    }

    /** Where a next step leads in the app: a screen key, plus a course id when relevant. */
    private function stepTarget(array $step): array
    {
        return match ($step['route']) {
            'youth.profile' => ['screen' => 'profile'],
            'public.courses.show' => ['screen' => 'course', 'id' => $step['params'][0]->id ?? null],
            'public.courses' => ['screen' => 'courses'],
            'youth.academy' => ['screen' => 'certificates'],
            'youth.life-groups' => ['screen' => 'life_groups'],
            default => ['screen' => 'home'],
        };
    }
}
