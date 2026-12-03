@extends('youth.layout')
@section('title', 'My Progress | COU Youth')
@section('youth_content')
@php
    $profile = $report['profile'];
    $totals = $report['totals'];
    $engagement = $report['engagement'];
    $streak = $engagement['streak'];
    $statusBadge = [
        'completed' => ['badge-good', 'fa-check', 'Finished'],
        'in_progress' => ['badge-sun', 'fa-person-running', 'In progress'],
        'not_started' => ['', 'fa-hourglass-start', 'Not started'],
    ];
    $certLabels = ['awaiting_signoff' => 'Awaiting sign-off', 'certified' => 'Certified', 'declined' => 'Not yet approved'];
@endphp

<section class="hero">
    <h1>My <span class="scribble">progress</span></h1>
    <p>Your profile, courses and involvement in one place. Leaders in your church can see this too, so they can cheer you on and help where you're stuck.</p>
</section>

<div class="pg-stats">
    <a class="card pg-stat" href="{{ route('youth.profile') }}"><strong>{{ $profile['percent'] }}%</strong><span>Profile complete</span></a>
    <a class="card pg-stat" href="{{ route('youth.learning') }}"><strong>{{ $totals['completed'] }}/{{ $totals['enrolled'] }}</strong><span>Courses finished</span></a>
    <a class="card pg-stat" href="{{ route('youth.learning') }}"><strong>{{ $totals['lessons_done'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Lesson', $totals['lessons_done']) }} done</span></a>
    <a class="card pg-stat" href="{{ route('youth.certificates') }}"><strong>{{ $totals['certificates'] + $totals['academy_certified'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Certificate', $totals['certificates'] + $totals['academy_certified']) }}</span></a>
    <a class="card pg-stat" href="{{ route('youth.dashboard') }}"><strong>{{ $streak['current'] }}</strong><span>Day streak (best {{ $streak['best'] }})</span></a>
</div>

<div class="pg-grid">
    <section class="card pg-section">
        <h2><i class="fas fa-user-check" aria-hidden="true"></i> Profile</h2>
        <div class="progress-wrap">
            <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $profile['percent'] }}" aria-label="Profile complete"><span style="width:{{ $profile['percent'] }}%"></span></div>
            <strong>{{ $profile['percent'] }}%</strong>
        </div>
        <ul class="pg-checklist">
            @foreach($profile['checks'] as $label => $done)
                <li class="{{ $done ? 'is-done' : '' }}"><i class="fas {{ $done ? 'fa-circle-check' : 'fa-circle' }}" aria-hidden="true"></i> {{ $label }}<span class="sr-only">: {{ $done ? 'done' : 'still to add' }}</span></li>
            @endforeach
        </ul>
        @if($profile['missing'] !== [])<a class="btn btn-primary" href="{{ route('youth.profile') }}">Finish my profile <i class="fas fa-arrow-right"></i></a>@endif
    </section>

    <section class="card pg-section">
        <h2><i class="fas fa-shoe-prints" aria-hidden="true"></i> Next steps</h2>
        @if($report['next_steps'] === [])
            <p class="muted">You're all caught up. Brilliant work. Why not try a new course?</p>
        @else
            <ul class="pg-steps">
                @foreach($report['next_steps'] as $step)
                    <li><a href="{{ route($step['route'], $step['params']) }}"><i class="fas {{ $step['icon'] }}" aria-hidden="true"></i> <span>{{ $step['text'] }}</span></a></li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

<section class="pg-block">
    <div class="section-head"><h2>Courses</h2><a class="btn" href="{{ route('public.courses') }}"><i class="fas fa-magnifying-glass"></i> Find more</a></div>
    @if($report['courses']->isEmpty())
        <div class="card empty-card">
            <span class="empty-emoji" aria-hidden="true"><i class="fas fa-book-open"></i></span>
            <h3>No courses yet</h3>
            <p class="muted">When you start a course, your lessons, quiz results and certificates show up here.</p>
            <a class="btn btn-primary" href="{{ route('public.courses') }}">Browse courses</a>
        </div>
    @else
        <div class="card pg-table-card">
            <table class="pg-table">
                <thead><tr><th scope="col">Course</th><th scope="col">Progress</th><th scope="col">Lessons</th><th scope="col">Quizzes</th><th scope="col">Certificate</th></tr></thead>
                <tbody>
                @foreach($report['courses'] as $row)
                    @php([$badgeClass, $badgeIcon, $badgeText] = $statusBadge[$row['status']])
                    <tr>
                        <td data-label="Course">
                            @if($row['course'])<a href="{{ route('public.courses.show', $row['course']) }}"><strong>{{ $row['course']->title }}</strong></a>@else<strong>Course no longer available</strong>@endif
                            <span class="badge {{ $badgeClass }}"><i class="fas {{ $badgeIcon }}" aria-hidden="true"></i> {{ $badgeText }}</span>
                        </td>
                        <td data-label="Progress">
                            <div class="progress-wrap">
                                <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}" aria-label="Course progress"><span style="width:{{ $row['percent'] }}%"></span></div>
                                <strong>{{ $row['percent'] }}%</strong>
                            </div>
                        </td>
                        <td data-label="Lessons">{{ $row['lessons_done'] }}/{{ $row['lessons_total'] }}</td>
                        <td data-label="Quizzes">
                            @if($row['quizzes_total'] === 0)<span class="muted">None</span>
                            @else{{ $row['quizzes_passed'] }}/{{ $row['quizzes_total'] }} passed @if($row['best_score'] !== null)<span class="muted">· best {{ $row['best_score'] }}%</span>@endif
                            @endif
                        </td>
                        <td data-label="Certificate">
                            @if($row['certificate'])<a href="{{ route('youth.certificates') }}"><i class="fas fa-award" aria-hidden="true"></i> {{ $row['certificate']->certificate_number }}</a>@else<span class="muted">Not yet</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@if($report['academy']->isNotEmpty())
<section class="pg-block">
    <div class="section-head"><h2>Leadership academy</h2><a class="btn" href="{{ route('youth.academy') }}">Open the academy <i class="fas fa-arrow-right"></i></a></div>
    <div class="pg-tracks">
        @foreach($report['academy'] as $row)
            @php($pct = $row['total'] > 0 ? (int) round($row['done'] / $row['total'] * 100) : 0)
            <article class="card pg-track">
                <h3>{{ $row['track']->title }}</h3>
                <p class="muted">{{ $row['track']->levelLabel() }} · {{ $row['done'] }} of {{ $row['total'] }} {{ \Illuminate\Support\Str::plural('course', $row['total']) }} done</p>
                <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="Track progress"><span style="width:{{ $pct }}%"></span></div>
                @if($row['certification'])
                    <span class="badge {{ $row['certification']->status === 'certified' ? 'badge-good' : 'badge-sun' }}">{{ $certLabels[$row['certification']->status] ?? ucfirst($row['certification']->status) }}</span>
                @elseif($row['complete'])
                    <span class="badge badge-good">Ready to request certificate</span>
                @endif
            </article>
        @endforeach
    </div>
</section>
@endif

<section class="pg-block">
    <div class="section-head"><h2>Involvement</h2></div>
    <div class="pg-stats">
        <a class="card pg-stat" href="{{ route('youth.dashboard') }}"><strong>{{ $engagement['checkins_30'] }}</strong><span>Check-ins in 30 days</span></a>
        <a class="card pg-stat" href="{{ route('youth.events') }}"><strong>{{ $engagement['events_attended'] }}/{{ $engagement['events_registered'] }}</strong><span>Events attended</span></a>
        <a class="card pg-stat" href="{{ route('youth.life-groups') }}"><strong>{{ $engagement['groups'] }}</strong><span>{{ \Illuminate\Support\Str::plural('Life group', $engagement['groups']) }} · {{ $engagement['group_meetings'] }} {{ \Illuminate\Support\Str::plural('meeting', $engagement['group_meetings']) }}</span></a>
        <a class="card pg-stat" href="{{ route('youth.mentoring') }}"><strong>{{ $engagement['mentor_checkins'] }}</strong><span>Mentoring check-ins</span></a>
        <a class="card pg-stat" href="{{ route('youth.missions') }}"><strong>{{ $engagement['missions'] }}</strong><span>Mission {{ \Illuminate\Support\Str::plural('team', $engagement['missions']) }}</span></a>
    </div>
</section>

<style>
.pg-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin-bottom:24px}
.pg-stat{display:flex;flex-direction:column;gap:2px;padding:14px 16px;text-decoration:none;color:inherit}
.pg-stat strong{font-family:var(--font-display);font-size:1.5rem;line-height:1.1}
.pg-stat span{color:var(--muted);font-size:.85rem;font-weight:700}
.pg-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:30px}
.pg-section{padding:18px;display:flex;flex-direction:column;gap:12px}
.pg-section h2{margin:0;font-size:1.1rem}
.pg-section .btn{align-self:flex-start}
.pg-checklist,.pg-steps{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.pg-checklist{grid-template-columns:1fr 1fr}
.pg-checklist li{color:var(--muted)}.pg-checklist li.is-done{color:inherit}.pg-checklist li.is-done i{color:var(--leaf, #2e7d32)}
.pg-steps a{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:12px;background:var(--primary-soft);color:inherit;text-decoration:none;font-weight:700}
.pg-steps i{color:var(--primary);margin-top:3px}
.pg-block{margin-bottom:32px}
.pg-table-card{padding:0;overflow-x:auto}
.pg-table{width:100%;border-collapse:collapse}
.pg-table th,.pg-table td{padding:12px 14px;text-align:left;vertical-align:middle;border-bottom:1px solid var(--line, #eee)}
.pg-table th{font-size:.78rem;text-transform:uppercase;color:var(--muted)}
.pg-table td .badge{margin-left:6px}
.pg-table .progress-wrap{min-width:140px}
.progress-wrap{display:flex;align-items:center;gap:10px}.progress-wrap .meter{flex:1}
.pg-tracks{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.pg-track{padding:16px;display:flex;flex-direction:column;gap:8px}.pg-track h3,.pg-track p{margin:0}.pg-track .badge{align-self:flex-start}
.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}
@media(max-width:1000px){.pg-stats{grid-template-columns:repeat(3,minmax(0,1fr))}.pg-tracks{grid-template-columns:1fr 1fr}}
@media(max-width:700px){
    .pg-stats{grid-template-columns:1fr 1fr}.pg-grid,.pg-tracks,.pg-checklist{grid-template-columns:1fr}
    .pg-table thead{display:none}.pg-table tr{display:block;padding:10px 0;border-bottom:1px solid var(--line, #eee)}
    .pg-table td{display:flex;justify-content:space-between;gap:10px;border:0;padding:6px 14px}
    .pg-table td::before{content:attr(data-label);font-weight:800;color:var(--muted);font-size:.8rem}
}
</style>
@endsection
