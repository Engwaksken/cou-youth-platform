<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SafeguardingConcern;
use App\Models\User;
use App\Services\Access\HierarchyScopeService;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Safeguarding officers' case list. Only super admins and safeguarding
 * officers see it; a provincial officer (no unit) sees every case, a diocesan
 * officer sees cases from their units. Opening a case needs a fresh step-up.
 */
final class SafeguardingConcernController extends Controller
{
    public function __construct(
        private readonly HierarchyScopeService $scope,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $base = $this->scoped($request->user());
        $status = (string) $request->query('status', 'open');

        $concerns = (clone $base)
            ->with('organisationUnit')
            ->when($status === 'open', fn ($q) => $q->where('status', '!=', 'closed'))
            ->when(in_array($status, SafeguardingConcern::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('urgent')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.safeguarding.concerns', [
            'concerns' => $concerns,
            'status' => $status,
            'stats' => [
                'new' => (clone $base)->where('status', 'new')->count(),
                'urgent_open' => (clone $base)->where('urgent', true)->where('status', '!=', 'closed')->count(),
                'in_review' => (clone $base)->where('status', 'in_review')->count(),
            ],
        ]);
    }

    public function show(Request $request, SafeguardingConcern $concern): View
    {
        $this->authoriseCase($request->user(), $concern);
        $this->audit->log('safeguarding_concern.opened', 'safeguarding', $concern, null, ['reference' => $concern->reference]);

        if ($concern->status === 'new') {
            $concern->update(['status' => 'in_review', 'handled_by' => $request->user()->id]);
        }

        return view('admin.safeguarding.concern', ['concern' => $concern->load('reporter', 'organisationUnit', 'handler')]);
    }

    public function update(Request $request, SafeguardingConcern $concern): RedirectResponse
    {
        $this->authoriseCase($request->user(), $concern);
        $data = $request->validate([
            'status' => ['required', Rule::in(SafeguardingConcern::STATUSES)],
            'officer_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $before = ['status' => $concern->status];
        $concern->update([
            'status' => $data['status'],
            'officer_notes' => $data['officer_notes'] ?? $concern->officer_notes,
            'handled_by' => $request->user()->id,
            'closed_at' => $data['status'] === 'closed' ? now() : null,
        ]);
        $this->audit->log('safeguarding_concern.updated', 'safeguarding', $concern, $before, ['status' => $concern->status]);

        return back()->with('success', 'Case updated.');
    }

    private function isOfficer(User $user): bool
    {
        return $user->organisationRoles()->where('is_active', true)->whereIn('role', ['super_admin', 'safeguarding_officer'])->exists();
    }

    private function seesAll(User $user): bool
    {
        return $this->scope->isSuperAdmin($user)
            || $user->organisationRoles()->where('is_active', true)->where('role', 'safeguarding_officer')->whereNull('organisation_unit_id')->exists();
    }

    private function scoped(User $user): Builder
    {
        abort_unless($this->isOfficer($user), 403, 'Only safeguarding officers can view safeguarding concerns.');
        $query = SafeguardingConcern::query();

        return $this->seesAll($user) ? $query : $query->whereIn('organisation_unit_id', $this->scope->allowedUnitIds($user));
    }

    private function authoriseCase(User $user, SafeguardingConcern $concern): void
    {
        abort_unless($this->scoped($user)->whereKey($concern->id)->exists(), 403);
    }
}
