@extends('admin.layout')
@section('title', $course->title.' Learners')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-user-graduate"></i> {{ $course->title }} – Learners</h1>
        <p>Who is enrolled, how far they have got, their best quiz score and their certificate.
            @if($course->department) Department: <strong>{{ $course->department->name }}</strong>.@endif
            @if($course->tutors->isNotEmpty()) {{ $course->tutors->count() === 1 ? 'Tutor' : 'Tutors' }}: <strong>{{ $course->tutors->pluck('name')->join(', ') }}</strong>.@endif
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-light" href="{{ route('admin.courses.index') }}#courses-list"><i class="fas fa-arrow-left"></i> Courses</a>
        <a class="btn btn-light" href="{{ route('admin.courses.quizzes.index', $course) }}"><i class="fas fa-circle-question"></i> Quizzes</a>
        <a class="btn btn-light" href="{{ route('admin.courses.assignments.index', $course) }}"><i class="fas fa-inbox"></i> Assignments</a>
    </div>
</div>

<div class="grid stats-grid course-stats">@foreach([['Enrolled',$stats['enrolled'],'fa-users','#4b2e83'],['Completed',$stats['completed'],'fa-flag-checkered','#15803d'],['Certificates',$stats['certificates'],'fa-certificate','#b45309'],['Published lessons',$lessonsTotal,'fa-list-check','#2563eb']] as [$label,$value,$icon,$tone])<div class="card stat-card course-stat" style="--tone:{{ $tone }}"><div class="stat-icon"><i class="fas {{ $icon }}"></i></div><div><strong>{{ number_format((int) $value) }}</strong><span>{{ $label }}</span></div></div>@endforeach</div>

<div class="card"><form method="get" class="filters">
    <input type="search" name="q" value="{{ $search }}" placeholder="Search learners by name or email">
    <button class="btn btn-primary"><i class="fas fa-magnifying-glass"></i> Search</button>
    @if($search !== '')<a class="btn btn-light" href="{{ route('admin.courses.learners', $course) }}">Clear</a>@endif
</form></div>

<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Learner</th><th>Progress</th><th>Best score</th><th>Certificate</th>@if($course->requiresTuition())<th>Tuition</th>@endif<th>Enrolled</th></tr></thead>
    <tbody>
    @forelse($enrolments as $e)
        @php
            $done = (int) ($lessonsDone[$e->user_id] ?? 0);
            $best = $bestScores[$e->user_id] ?? null;
            $issued = $certificates[$e->user_id] ?? null;
            $fee = $tuition[$e->user_id] ?? null;
        @endphp
        <tr>
            <td><strong>{{ $e->user?->name ?? 'Former member' }}</strong><small>{{ $e->user?->email }}</small></td>
            <td><strong>{{ (int) $e->progress_percent }}%</strong><small>{{ $done }} of {{ $lessonsTotal }} {{ $lessonsTotal === 1 ? 'lesson' : 'lessons' }}{{ $e->completed_at ? ' · completed '.$e->completed_at->format('j M Y') : '' }}</small></td>
            <td>{{ $best !== null ? (int) $best.'%' : '—' }}@if($best !== null)<small>{{ (int) $best >= $course->passMark() ? 'Passed' : 'Pass mark '.$course->passMark().'%' }}</small>@endif</td>
            <td>@if($issued)<span class="badge badge-success">Issued</span><small>{{ \Illuminate\Support\Carbon::parse($issued)->format('j M Y') }}</small>@else<span class="badge badge-warning">Not yet</span>@endif</td>
            @if($course->requiresTuition())
                <td>@if($fee && $fee['settled'])<span class="badge badge-success">Paid</span>@elseif($fee && $fee['pending'])<span class="badge badge-warning">Pending</span>@else<span class="badge badge-danger">Unpaid</span><small>{{ $fee ? $fee['currency'].' '.number_format((float) $fee['balance']) : '' }} due</small>@endif</td>
            @endif
            <td>{{ $e->created_at?->format('j M Y') }}</td>
        </tr>
    @empty
        <tr><td colspan="{{ $course->requiresTuition() ? 6 : 5 }}" class="empty">{{ $search !== '' ? 'No learner matches your search.' : 'Nobody has enrolled in this course yet.' }}</td></tr>
    @endforelse
    </tbody>
</table></div><div class="pagination">{{ $enrolments->links() }}</div></div>
@endsection
