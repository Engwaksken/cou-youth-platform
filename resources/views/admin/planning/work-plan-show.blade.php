@extends('admin.layout')
@section('title', $plan->title.' · Work Plan')
@section('content')
@php
    $WP = \App\Http\Controllers\Admin\WorkPlanController::class;
    $money = fn ($n) => number_format((float) $n);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d M Y') : '—';
    $planStatus = ['planned' => '', 'in_progress' => 'badge-warning', 'completed' => 'badge-success', 'on_hold' => 'badge-warning', 'cancelled' => 'badge-danger'];
    $activityBadge = ['not_started' => '', 'in_progress' => 'badge-warning', 'completed' => 'badge-success', 'delayed' => 'badge-danger', 'cancelled' => 'badge-danger'];
    $milestoneBadge = ['pending' => '', 'achieved' => 'badge-success', 'missed' => 'badge-danger'];
    $levelBadge = ['low' => 'badge-success', 'medium' => 'badge-warning', 'high' => 'badge-danger'];
    $outcomeName = $outcomes->pluck('title', 'id');
    $milestoneName = $milestones->pluck('title', 'id');
    $budgetLeft = (float) $plan->budget - $summary['planned'];
    $bar = fn (int $pct, string $label) => '<div class="progress wp-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$pct.'" aria-label="'.e($label).'"><span style="width:'.$pct.'%"></span></div>';
    // Reopen the form that failed to save.
    $failedForm = $errors->any() ? old('_form') : null;
@endphp

<div class="page-head">
    <div>
        <h1><i class="fas fa-list-check" aria-hidden="true"></i> {{ $plan->title }}</h1>
        <p>
            {{ $plan->year }} work plan
            · <span class="badge {{ $planStatus[$plan->status] ?? '' }}">{{ ucwords(str_replace('_', ' ', $plan->status)) }}</span>
            @if($plan->department) · {{ $plan->department }}@endif
            @if($plan->responsible_person) · {{ $plan->responsible_person }}@endif
            @if($plan->start_date || $plan->end_date) · {{ $date($plan->start_date) }} – {{ $date($plan->end_date) }}@endif
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('admin.work-plans.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> All plans</a>
        <button class="btn btn-light" type="button" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> Print</button>
        <button class="btn btn-light" data-open-modal="wp-edit"><i class="fas fa-pen" aria-hidden="true"></i> Edit plan</button>
        <button class="btn btn-danger" data-open-modal="wp-delete"><i class="fas fa-trash" aria-hidden="true"></i> Delete</button>
    </div>
</div>

<div class="grid stats-grid wp-stats">
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-gauge-high"></i></span><div><strong>{{ $summary['progress'] }}%</strong><span>Overall progress</span>{!! $bar($summary['progress'], 'Overall progress') !!}</div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-flag-checkered"></i></span><div><strong>{{ $summary['milestones_done'] }}/{{ $summary['milestones'] }}</strong><span>Milestones achieved</span></div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-list-check"></i></span><div><strong>{{ $summary['activities_done'] }}/{{ $summary['activities'] }}</strong><span>Activities done</span></div></div>
    <div class="card stat-card"><span class="stat-icon"><i class="fas fa-wallet"></i></span><div><strong>{{ $money($summary['spent']) }}</strong><span>Spent of {{ $money($plan->budget) }} budget</span></div></div>
    <div class="card stat-card {{ $summary['overdue'] ? 'wp-alert' : '' }}"><span class="stat-icon"><i class="fas fa-triangle-exclamation"></i></span><div><strong>{{ $summary['overdue'] }}</strong><span>Overdue</span></div></div>
</div>

<div data-tabs>
<div class="tabs">
    <button class="tab active" type="button" data-tab-target="plan-overview">Overview</button>
    <button class="tab" type="button" data-tab-target="plan-outcomes">Outcomes ({{ $outcomes->count() }})</button>
    <button class="tab" type="button" data-tab-target="plan-milestones">Milestones ({{ $milestones->count() }})</button>
    <button class="tab" type="button" data-tab-target="plan-activities">Activities ({{ $activities->count() }})</button>
    <button class="tab" type="button" data-tab-target="plan-risks">Risks ({{ $risks->count() }})</button>
</div>

{{-- Overview --}}
<section class="tab-panel active" id="plan-overview">
    @if($outcomes->isEmpty() && $activities->isEmpty() && $milestones->isEmpty())
        <div class="card wp-start">
            <h2><i class="fas fa-seedling" aria-hidden="true"></i> Build out this plan</h2>
            <p>A full work plan says what you want to achieve, how you will know, and what you will do to get there.</p>
            <ol>
                <li><strong>Outcomes</strong>: the changes you aim for, each with an indicator, a baseline and a target.</li>
                <li><strong>Milestones</strong>: the key points along the way, with due dates.</li>
                <li><strong>Activities</strong>: the work itself, with who is responsible, dates, budget and progress.</li>
                <li><strong>Risks</strong>: what could get in the way, and how you will deal with it.</li>
            </ol>
            <div class="actions"><button class="btn btn-primary" data-open-modal="add-outcomes"><i class="fas fa-plus"></i> Add the first outcome</button><button class="btn btn-light" data-open-modal="add-activities"><i class="fas fa-plus"></i> Add an activity</button></div>
        </div>
    @endif
    <div class="card">
        <div class="detail-grid">
            <div class="detail-item"><span>Goal</span><strong>{{ $plan->objective ?: '—' }}</strong></div>
            <div class="detail-item"><span>Summary</span><strong>{{ $plan->activity ?: '—' }}</strong></div>
            <div class="detail-item"><span>Budget</span><strong>{{ $money($plan->budget) }} total · {{ $money($summary['planned']) }} planned in activities · {{ $money($summary['spent']) }} spent</strong>@if($budgetLeft < 0)<small class="wp-warn">Activities are planned {{ $money(-$budgetLeft) }} over the total budget.</small>@endif</div>
            <div class="detail-item"><span>Open risks</span><strong>{{ $summary['open_risks'] }}</strong></div>
            @if($plan->notes)<div class="detail-item span-2"><span>Notes</span><strong>{{ $plan->notes }}</strong></div>@endif
        </div>
    </div>
    @if($outcomes->isNotEmpty())
        <div class="card"><h2 class="wp-h2">Progress by outcome</h2>
            @foreach($outcomes as $o)
                <div class="wp-outcome-row"><div><strong>{{ $o->title }}</strong>@if($o->indicator)<small>{{ $o->indicator }}: {{ $o->achieved ?: '—' }} of {{ $o->target ?: '—' }}</small>@endif</div><div class="wp-outcome-bar">{!! $bar($o->progress, $o->title) !!}<small>{{ $o->progress }}% · {{ $o->activity_count }} {{ \Illuminate\Support\Str::plural('activity', $o->activity_count) }}</small></div></div>
            @endforeach
        </div>
    @endif
    @php($upcoming = $milestones->where('status', 'pending')->take(5))
    @if($upcoming->isNotEmpty())
        <div class="card"><h2 class="wp-h2">Next milestones</h2>
            <ul class="wp-timeline">@foreach($upcoming as $m)<li class="{{ $m->is_overdue ? 'is-overdue' : '' }}"><strong>{{ $m->title }}</strong><small>{{ $m->due_date ? 'Due '.$date($m->due_date) : 'No due date' }}@if($m->is_overdue) · overdue @endif</small></li>@endforeach</ul>
        </div>
    @endif
</section>

{{-- Outcomes --}}
<section class="tab-panel" id="plan-outcomes">
    <div class="wp-section-head"><p>The changes this plan aims for, and how you will measure them.</p><button class="btn btn-primary" data-open-modal="add-outcomes"><i class="fas fa-plus"></i> Add outcome</button></div>
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Outcome</th><th>Indicator</th><th>Baseline</th><th>Target</th><th>Achieved</th><th>Progress</th><th>Actions</th></tr></thead>
        <tbody>@forelse($outcomes as $o)<tr>
            <td><strong>{{ $o->title }}</strong>@if($o->description)<small>{{ \Illuminate\Support\Str::limit($o->description, 120) }}</small>@endif</td>
            <td>{{ $o->indicator ?: '—' }}</td><td>{{ $o->baseline ?: '—' }}</td><td>{{ $o->target ?: '—' }}</td><td>{{ $o->achieved ?: '—' }}</td>
            <td>{!! $bar($o->progress, $o->title) !!}<small>{{ $o->progress }}% · {{ $o->activity_count }} {{ \Illuminate\Support\Str::plural('activity', $o->activity_count) }}</small></td>
            <td class="actions"><button class="btn btn-light" data-open-modal="edit-outcomes-{{ $o->id }}">Edit</button><button class="btn btn-danger" data-open-modal="delete-outcomes-{{ $o->id }}">Delete</button></td>
        </tr>@empty<tr><td colspan="7" class="empty">No outcomes yet. Add what this plan should achieve.</td></tr>@endforelse</tbody>
    </table></div></div>
</section>

{{-- Milestones --}}
<section class="tab-panel" id="plan-milestones">
    <div class="wp-section-head"><p>Key points along the way. Mark them achieved as you reach them.</p><button class="btn btn-primary" data-open-modal="add-milestones"><i class="fas fa-plus"></i> Add milestone</button></div>
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Due</th><th>Milestone</th><th>Outcome</th><th>Activities</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>@forelse($milestones as $m)<tr class="{{ $m->is_overdue ? 'wp-overdue' : '' }}">
            <td>{{ $date($m->due_date) }}@if($m->is_overdue)<small class="wp-warn">Overdue</small>@endif</td>
            <td><strong>{{ $m->title }}</strong>@if($m->notes)<small>{{ \Illuminate\Support\Str::limit($m->notes, 120) }}</small>@endif</td>
            <td>{{ $outcomeName[$m->outcome_id] ?? '—' }}</td>
            <td>{{ $activities->where('milestone_id', $m->id)->count() }}</td>
            <td><span class="badge {{ $milestoneBadge[$m->status] ?? '' }}">{{ $WP::MILESTONE_STATUSES[$m->status] ?? $m->status }}</span>@if($m->achieved_on)<small>{{ $date($m->achieved_on) }}</small>@endif</td>
            <td class="actions"><button class="btn btn-light" data-open-modal="edit-milestones-{{ $m->id }}">Edit</button><button class="btn btn-danger" data-open-modal="delete-milestones-{{ $m->id }}">Delete</button></td>
        </tr>@empty<tr><td colspan="6" class="empty">No milestones yet.</td></tr>@endforelse</tbody>
    </table></div></div>
</section>

{{-- Activities --}}
<section class="tab-panel" id="plan-activities">
    <div class="wp-section-head"><p>The work that delivers the plan. Progress here rolls up to the outcomes and the whole plan.</p><button class="btn btn-primary" data-open-modal="add-activities"><i class="fas fa-plus"></i> Add activity</button></div>
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Activity</th><th>Outcome / milestone</th><th>Responsible</th><th>Dates</th><th>Budget</th><th>Progress</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>@forelse($activities as $a)<tr class="{{ $a->is_overdue ? 'wp-overdue' : '' }}">
            <td><strong>{{ $a->title }}</strong>@if($a->description)<small>{{ \Illuminate\Support\Str::limit($a->description, 120) }}</small>@endif</td>
            <td>{{ $outcomeName[$a->outcome_id] ?? '—' }}@if($a->milestone_id)<small><i class="fas fa-flag" aria-hidden="true"></i> {{ $milestoneName[$a->milestone_id] ?? '' }}</small>@endif</td>
            <td>{{ $a->responsible_person ?: '—' }}</td>
            <td>{{ $date($a->start_date) }}<small>to {{ $date($a->end_date) }}@if($a->is_overdue) · <span class="wp-warn">overdue</span>@endif</small></td>
            <td>{{ $money($a->budget) }}<small>{{ $money($a->spent) }} spent</small></td>
            <td>{!! $bar((int) $a->progress_percent, $a->title) !!}<small>{{ $a->progress_percent }}%</small></td>
            <td><span class="badge {{ $activityBadge[$a->status] ?? '' }}">{{ $WP::ACTIVITY_STATUSES[$a->status] ?? $a->status }}</span></td>
            <td class="actions"><button class="btn btn-light" data-open-modal="edit-activities-{{ $a->id }}">Edit</button><button class="btn btn-danger" data-open-modal="delete-activities-{{ $a->id }}">Delete</button></td>
        </tr>@empty<tr><td colspan="8" class="empty">No activities yet.</td></tr>@endforelse</tbody>
        @if($activities->isNotEmpty())<tfoot><tr><td colspan="4"><strong>Total</strong></td><td><strong>{{ $money($summary['planned']) }}</strong><small>{{ $money($summary['spent']) }} spent</small></td><td colspan="3"><strong>{{ $summary['progress'] }}%</strong> overall</td></tr></tfoot>@endif
    </table></div></div>
</section>

{{-- Risks --}}
<section class="tab-panel" id="plan-risks">
    <div class="wp-section-head"><p>What could get in the way, and what you will do about it.</p><button class="btn btn-primary" data-open-modal="add-risks"><i class="fas fa-plus"></i> Add risk</button></div>
    <div class="card table-card"><div class="table-wrap"><table>
        <thead><tr><th>Risk</th><th>Likelihood</th><th>Impact</th><th>Mitigation</th><th>Owner</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>@forelse($risks as $r)<tr>
            <td><strong>{{ $r->title }}</strong></td>
            <td><span class="badge {{ $levelBadge[$r->likelihood] ?? '' }}">{{ $WP::LEVELS[$r->likelihood] ?? $r->likelihood }}</span></td>
            <td><span class="badge {{ $levelBadge[$r->impact] ?? '' }}">{{ $WP::LEVELS[$r->impact] ?? $r->impact }}</span></td>
            <td>{{ $r->mitigation ?: '—' }}</td><td>{{ $r->owner ?: '—' }}</td>
            <td><span class="badge {{ $r->status === 'closed' ? 'badge-success' : '' }}">{{ ucfirst($r->status) }}</span></td>
            <td class="actions"><button class="btn btn-light" data-open-modal="edit-risks-{{ $r->id }}">Edit</button><button class="btn btn-danger" data-open-modal="delete-risks-{{ $r->id }}">Delete</button></td>
        </tr>@empty<tr><td colspan="7" class="empty">No risks recorded.</td></tr>@endforelse</tbody>
    </table></div></div>
</section>
</div>

{{-- Add / edit / delete modals for each section --}}
@foreach(['outcomes' => $outcomes, 'milestones' => $milestones, 'activities' => $activities, 'risks' => $risks] as $section => $items)
    @php($label = $WP::SECTIONS[$section][1])
    <div class="modal" id="add-{{ $section }}"><div class="modal-card large"><div class="modal-head"><h2>Add {{ strtolower($label) }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
        <form method="POST" action="{{ route('admin.work-plans.items.store', [$plan->id, $section]) }}">@csrf
            @include('admin.planning._work-plan-item-fields', ['section' => $section, 'item' => null])
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Add {{ strtolower($label) }}</button></div>
        </form></div></div>
    @foreach($items as $item)
        <div class="modal" id="edit-{{ $section }}-{{ $item->id }}"><div class="modal-card large"><div class="modal-head"><h2>Edit {{ strtolower($label) }}</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
            <form method="POST" action="{{ route('admin.work-plans.items.update', [$plan->id, $section, $item->id]) }}">@csrf @method('PUT')
                @include('admin.planning._work-plan-item-fields', ['section' => $section, 'item' => $item])
                <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Save</button></div>
            </form></div></div>
        <div class="modal" id="delete-{{ $section }}-{{ $item->id }}"><div class="modal-card small"><div class="modal-head"><h2>Delete {{ strtolower($label) }}?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div>
            <p>This removes <strong>{{ $item->title }}</strong>.@if(in_array($section, ['outcomes', 'milestones'], true)) Activities linked to it are kept and become unlinked.@endif</p>
            <form method="POST" action="{{ route('admin.work-plans.items.destroy', [$plan->id, $section, $item->id]) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger">Delete</button></div></form>
        </div></div>
    @endforeach
@endforeach

<div class="modal" id="wp-edit"><div class="modal-card large"><div class="modal-head"><h2>Edit work plan</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><form method="POST" action="{{ route('admin.work-plans.update', $plan->id) }}">@csrf @method('PUT') @include('admin.planning._work-plan-fields', ['plan' => $plan])<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary">Save</button></div></form></div></div>
<div class="modal" id="wp-delete"><div class="modal-card small"><div class="modal-head"><h2>Delete work plan?</h2><button class="icon-btn" data-close-modal><i class="fas fa-xmark"></i></button></div><p>This permanently removes <strong>{{ $plan->title }}</strong> with all its outcomes, milestones, activities and risks.</p><form method="POST" action="{{ route('admin.work-plans.destroy', $plan->id) }}">@csrf @method('DELETE')<div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger">Delete</button></div></form></div></div>

<style>
    .wp-stats{grid-template-columns:repeat(5,minmax(0,1fr))}
    .wp-stats .wp-bar{margin:6px 0 0}
    .wp-alert .stat-icon{background:#fee2e2;color:#991b1b}
    .wp-bar{margin:0 0 4px;min-width:80px}
    .wp-warn{color:#b42318;font-weight:700}
    small.wp-warn{display:block}
    tr.wp-overdue td:first-child{box-shadow:inset 3px 0 0 #f04438}
    .wp-section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 12px}
    .wp-section-head p{margin:0;color:var(--muted)}
    .wp-h2{font-size:1rem;margin:0 0 12px}
    .wp-start ol{margin:8px 0 14px;padding-left:20px;line-height:1.7}
    .wp-start h2{margin-top:0;font-size:1.1rem}
    .wp-outcome-row{display:grid;grid-template-columns:minmax(0,1fr) 240px;gap:16px;align-items:center;padding:10px 0;border-bottom:1px solid var(--border)}
    .wp-outcome-row:last-child{border-bottom:0}
    .wp-outcome-row small{display:block;color:var(--muted)}
    .wp-timeline{list-style:none;margin:0;padding:0}
    .wp-timeline li{position:relative;padding:6px 0 10px 22px;border-left:2px solid var(--primary-light);margin-left:6px}
    .wp-timeline li::before{content:'';position:absolute;left:-7px;top:9px;width:12px;height:12px;border-radius:50%;background:var(--primary)}
    .wp-timeline li.is-overdue::before{background:#f04438}
    .wp-timeline small{display:block;color:var(--muted)}
    @media(max-width:1100px){.wp-stats{grid-template-columns:repeat(3,minmax(0,1fr))}}
    @media(max-width:700px){.wp-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.wp-outcome-row{grid-template-columns:1fr}}
    @media print{.page-head .actions,.tabs,.wp-section-head .btn,td.actions,th:last-child,.modal{display:none!important}.tab-panel{display:block!important}}
</style>
@if($failedForm)
<script>document.addEventListener('DOMContentLoaded',function(){var id={{ \Illuminate\Support\Js::from(str_ends_with((string) $failedForm, '-new') ? 'add-'.substr((string) $failedForm, 0, -4) : 'edit-'.$failedForm) }};if(window.openModal&&document.getElementById(id))window.openModal(id);});</script>
@endif
@endsection
