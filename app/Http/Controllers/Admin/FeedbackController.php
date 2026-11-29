<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeedbackSubmission;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class FeedbackController extends Controller
{
    public function __construct(private readonly HierarchyScopeService $scope) {}

    public function index(Request $request): View
    {
        $base = FeedbackSubmission::query()->tap(fn ($q) => $this->scope->scopeQuery($q, $request->user()));

        $status = (string) $request->query('status', '');
        $category = (string) $request->query('category', '');
        $flagged = $request->boolean('safeguarding');

        $items = (clone $base)
            ->with(['user', 'organisationUnit'])
            ->when(array_key_exists($status, FeedbackSubmission::STATUSES), fn ($q) => $q->where('status', $status))
            ->when(array_key_exists($category, FeedbackSubmission::CATEGORIES), fn ($q) => $q->where('category', $category))
            ->when($flagged, fn ($q) => $q->where('requires_safeguarding_review', true))
            ->orderByDesc('requires_safeguarding_review')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.feedback.index', [
            'items' => $items,
            'stats' => [
                'new' => (clone $base)->where('status', 'new')->count(),
                'flagged' => (clone $base)->where('requires_safeguarding_review', true)->where('status', '!=', 'closed')->count(),
                'total' => (clone $base)->count(),
            ],
            'filters' => ['status' => $status, 'category' => $category, 'safeguarding' => $flagged],
        ]);
    }

    public function update(Request $request, FeedbackSubmission $feedback): RedirectResponse
    {
        abort_unless($this->scope->canManage($request->user(), $feedback->organisation_unit_id), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(FeedbackSubmission::STATUSES))],
            'admin_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $feedback->update($data + ['reviewed_by' => $request->user()->id]);

        return back()->with('success', 'Feedback updated.');
    }
}
