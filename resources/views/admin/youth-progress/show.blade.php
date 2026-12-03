@extends('admin.layout')
@section('title', $member->name.' · Progress')
@section('content')
@php
    $profile = $report['profile'];
    $totals = $report['totals'];
    $engagement = $report['engagement'];
    $streak = $engagement['streak'];
    $ageLabels = ['teen' => 'Teens', 'youth' => 'Youth', 'young_adult' => 'Young adults'];
    $statusBadge = ['completed' => ['badge-success', 'Finished'], 'in_progress' => ['badge-warning', 'In progress'], 'not_started' => ['', 'Not started']];
    $certLabels = ['awaiting_signoff' => ['badge-warning', 'Awaiting sign-off'], 'certified' => ['badge-success', 'Certified'], 'declined' => ['badge-danger', 'Declined']];
    $youthProfile = $member->youthProfile;
@endphp

<div class="page-head">
    <div>
        <h1><i class="fas fa-chart-line" aria-hidden="true"></i> {{ $member->name }}</h1>
        <p>
            {{ $ageLabels[$youthProfile?->age_category] ?? 'Member' }}
            @if($youthProfile?->organisationUnit) · {{ $youthProfile->organisationUnit->name }}@endif
            @if($youthProfile?->diocese) · {{ $youthProfile->diocese->name }}@endif
            · joined {{ $member->created_at?->format('d M Y') ?? '—' }}
        </p>
    </div>
    <div class="actions">
        @can('view', $member)<a class="btn btn-light" href="{{ route('admin.users.show', $member) }}"><i class="fas fa-id-badge" aria-hidden="true"></i> Account</a>@endcan
        <a class="btn btn-light" href="{{ route('admin.youth-progress.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> All youth</a>
    </div>
</div>

<div class="grid stats-grid yp-stats">
    @foreach([
        ['Profile complete', $profile['percent'].'%', 'fa-user-check'],
        ['Courses finished', $totals['completed'].'/'.$totals['enrolled'], 'fa-book-open'],
        ['Lessons done', $totals['lessons_done'], 'fa-list-check'],
        ['Quizzes passed', $totals['quizzes_passed'], 'fa-circle-question'],
        ['Certificates', $totals['certificates'] + $totals['academy_certified'], 'fa-award'],
    ] as [$label, $value, $icon])
        <div class="card stat-card"><div class="stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></div><div><strong>{{ $value }}</strong><span>{{ $label }}</span></div></div>
    @endforeach
</div>

<div class="yp-grid">
    <section class="card">
        <h2 class="yp-title">Profile checklist</h2>
        <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $profile['percent'] }}" aria-label="Profile complete"><span style="width:{{ $profile['percent'] }}%"></span></div>
        <ul class="yp-checklist">
            @foreach($profile['checks'] as $label => $done)
                <li class="{{ $done ? 'is-done' : '' }}"><i class="fas {{ $done ? 'fa-circle-check' : 'fa-circle-xmark' }}" aria-hidden="true"></i> {{ $label }}<span class="sr-only">: {{ $done ? 'done' : 'missing' }}</span></li>
            @endforeach
        </ul>
    </section>
    <section class="card">
        <h2 class="yp-title">Involvement</h2>
        <div class="detail-grid">
            <div class="detail-item"><span>Check-in streak</span><strong>{{ $streak['current'] }} {{ \Illuminate\Support\Str::plural('day', $streak['current']) }} (best {{ $streak['best'] }})</strong></div>
            <div class="detail-item"><span>Check-ins, last 30 days</span><strong>{{ $engagement['checkins_30'] }}</strong></div>
            <div class="detail-item"><span>Last check-in</span><strong>{{ $engagement['last_checkin'] ? \Illuminate\Support\Carbon::parse($engagement['last_checkin'])->format('d M Y') : 'Never' }}</strong></div>
            <div class="detail-item"><span>Events attended</span><strong>{{ $engagement['events_attended'] }} of {{ $engagement['events_registered'] }} registered</strong></div>
            <div class="detail-item"><span>Life groups</span><strong>{{ $engagement['groups'] }} active · {{ $engagement['group_meetings'] }} {{ \Illuminate\Support\Str::plural('meeting', $engagement['group_meetings']) }} attended</strong></div>
            <div class="detail-item"><span>Mentoring</span><strong>{{ $engagement['mentorships'] }} active · {{ $engagement['mentor_checkins'] }} {{ \Illuminate\Support\Str::plural('check-in', $engagement['mentor_checkins']) }}</strong></div>
            <div class="detail-item"><span>Mission teams</span><strong>{{ $engagement['missions'] }}</strong></div>
            <div class="detail-item"><span>Surveys answered</span><strong>{{ $engagement['surveys'] }}</strong></div>
        </div>
    </section>
</div>

<h2 class="yp-heading">Courses</h2>
<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Course</th><th>Status</th><th>Progress</th><th>Lessons</th><th>Quizzes</th><th>Certificate</th><th>Last activity</th></tr></thead>
    <tbody>
    @forelse($report['courses'] as $row)
        @php [$badgeClass, $badgeText] = $statusBadge[$row['status']]; @endphp
        <tr>
            <td><strong>{{ $row['course']?->title ?? 'Deleted course' }}</strong><small>Enrolled {{ $row['enrolment']->created_at?->format('d M Y') }}</small></td>
            <td><span class="badge {{ $badgeClass }}">{{ $badgeText }}</span>@if($row['enrolment']->completed_at)<small>{{ $row['enrolment']->completed_at->format('d M Y') }}</small>@endif</td>
            <td><div class="progress yp-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}" aria-label="Course progress"><span style="width:{{ $row['percent'] }}%"></span></div><small>{{ $row['percent'] }}%</small></td>
            <td>{{ $row['lessons_done'] }}/{{ $row['lessons_total'] }}</td>
            <td>
                @if($row['quizzes_total'] === 0)<span class="muted">None</span>
                @else{{ $row['quizzes_passed'] }}/{{ $row['quizzes_total'] }} passed<small>{{ $row['attempts'] }} {{ \Illuminate\Support\Str::plural('attempt', $row['attempts']) }}@if($row['best_score'] !== null) · best {{ $row['best_score'] }}%@endif</small>
                @endif
            </td>
            <td>{{ $row['certificate']?->certificate_number ?? '—' }}</td>
            <td>{{ $row['last_activity']?->format('d M Y') ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Not enrolled in any courses yet.</td></tr>
    @endforelse
    </tbody>
</table></div></div>

<h2 class="yp-heading">Leadership academy</h2>
<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Track</th><th>Level</th><th>Courses done</th><th>Certification</th></tr></thead>
    <tbody>
    @forelse($report['academy'] as $row)
        @php
            [$certClass, $certText] = $row['certification']
                ? ($certLabels[$row['certification']->status] ?? ['', ucfirst($row['certification']->status)])
                : ($row['complete'] ? ['badge-success', 'Ready to request'] : ['', 'Not requested']);
        @endphp
        <tr>
            <td><strong>{{ $row['track']->title }}</strong></td>
            <td>{{ $row['track']->levelLabel() }}</td>
            <td>{{ $row['done'] }}/{{ $row['total'] }}</td>
            <td><span class="badge {{ $certClass }}">{{ $certText }}</span>@if($row['certification']?->certificate_number)<small>No. {{ $row['certification']->certificate_number }}</small>@endif</td>
        </tr>
    @empty
        <tr><td colspan="4" class="empty">Has not started a leadership track.</td></tr>
    @endforelse
    </tbody>
</table></div></div>
@endsection

@push('styles')
<style>
    .yp-stats{grid-template-columns:repeat(5,minmax(0,1fr))}
    .yp-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.6fr);gap:16px;align-items:start}
    .yp-title{font-size:1.0625rem;margin:0 0 12px}.yp-heading{font-size:1.125rem;margin:22px 0 0}
    .yp-checklist{list-style:none;padding:0;margin:14px 0 0;display:grid;gap:8px}
    .yp-checklist li{color:var(--danger)}.yp-checklist li.is-done{color:#166534}
    .yp-progress{margin:0 0 4px;min-width:110px}
    .sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
    @media(max-width:1100px){.yp-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.yp-grid{grid-template-columns:1fr}}
    @media(max-width:800px){.yp-stats{grid-template-columns:1fr}}
</style>
@endpush
