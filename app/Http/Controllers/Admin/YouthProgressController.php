<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Progress\MemberProgress;
use App\Services\Progress\YouthProgressScope;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lets leaders follow how the young people in their churches are getting on:
 * profile completeness, course progress, certificates and recent activity.
 * Leaders see youth whose local church or diocese is within their own units.
 */
final class YouthProgressController extends Controller
{
    public function __construct(
        private readonly YouthProgressScope $scope,
        private readonly MemberProgress $progress,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->scope->filters($request);
        $youth = $this->scope->query($request->user(), $filters);
        $users = (clone $youth)->with('youthProfile.organisationUnit', 'youthProfile.diocese')->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.youth-progress.index', [
            'users' => $users,
            'summaries' => $this->progress->summaries($users->getCollection()),
            'stats' => $this->scope->stats($youth),
            'filters' => $filters,
            'dioceses' => $this->scope->dioceses($request->user()),
            'learningFilters' => YouthProgressScope::LEARNING_FILTERS,
        ]);
    }

    public function show(Request $request, User $user): View
    {
        abort_unless($this->scope->canView($request->user(), $user), 404);
        $user->loadMissing('youthProfile.organisationUnit', 'youthProfile.diocese');

        return view('admin.youth-progress.show', [
            'member' => $user,
            'report' => $this->progress->report($user),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $query = $this->scope->query($request->user(), $this->scope->filters($request))
            ->with('youthProfile.organisationUnit', 'youthProfile.diocese')
            ->orderBy('name');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Name', 'Local church', 'Diocese', 'Age group', 'Profile %', 'Missing from profile', 'Courses', 'Finished', 'Average progress %', 'Lessons done', 'Certificates', 'Last check-in', 'Last activity']);
            $query->chunk(200, function ($users) use ($out): void {
                foreach ($this->progress->summaries($users) as $id => $row) {
                    $user = $users->firstWhere('id', $id);
                    fputcsv($out, array_map([self::class, 'csvSafe'], [
                        (string) $user->name,
                        (string) $user->youthProfile?->organisationUnit?->name,
                        (string) $user->youthProfile?->diocese?->name,
                        (string) $user->youthProfile?->age_category,
                        (string) $row['profile']['percent'],
                        implode('; ', $row['profile']['missing']),
                        (string) $row['enrolled'],
                        (string) $row['completed'],
                        (string) $row['average'],
                        (string) $row['lessons_done'],
                        (string) $row['certificates'],
                        (string) $row['last_checkin'],
                        (string) $row['last_activity']?->format('Y-m-d'),
                    ]));
                }
            });
            fclose($out);
        }, 'youth-progress-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop spreadsheet apps from running cell values as formulas. */
    private static function csvSafe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
