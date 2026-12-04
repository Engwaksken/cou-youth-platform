@extends('admin.layout')
@section('title', $course->title.' Assignments')
@section('content')
@php
    $statusLink = fn (?string $status) => route('admin.courses.assignments.index', array_filter(['course' => $course->id, 'status' => $status, 'lesson' => $filters['lesson']]));
    $total = (int) $counts->sum();
@endphp
<div class="page-head">
    <div><h1><i class="fas fa-inbox"></i> {{ $course->title }} – Assignments</h1><p>Read what youth hand in for each lesson, then approve it or send it back with feedback. Youth are notified either way.</p></div>
    <div class="actions"><a class="btn btn-light" href="{{ route('admin.courses.index') }}#courses-list"><i class="fas fa-arrow-left"></i> Courses</a><a class="btn btn-light" href="{{ route('admin.courses.quizzes.index', $course) }}"><i class="fas fa-circle-question"></i> Quizzes</a></div>
</div>

<nav class="tabs" aria-label="Filter by status">
    <a class="tab {{ $filters['status'] === null ? 'active' : '' }}" href="{{ $statusLink(null) }}">All <span class="tab-count">{{ $total }}</span></a>
    @foreach(\App\Models\LessonAssignmentSubmission::STATUSES as $key => $label)
        <a class="tab {{ $filters['status'] === $key ? 'active' : '' }}" href="{{ $statusLink($key) }}">{{ $label }} <span class="tab-count">{{ (int) ($counts[$key] ?? 0) }}</span></a>
    @endforeach
</nav>

@if($lessons->count() > 1)
<div class="card"><form method="get" class="assign-filter">
    @if($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
    <label>Lesson<select name="lesson" onchange="this.form.submit()"><option value="">All lessons with an assignment</option>@foreach($lessons as $l)<option value="{{ $l->id }}" @selected($filters['lesson'] === $l->id)>{{ $l->position }}. {{ $l->title }}</option>@endforeach</select></label>
    <noscript><button class="btn btn-primary">Filter</button></noscript>
</form></div>
@endif

<div class="card table-card"><div class="table-wrap"><table>
    <thead><tr><th>Youth</th><th>Lesson</th><th>Handed in</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    @forelse($submissions as $s)
        <tr>
            <td><strong>{{ $s->user?->name ?? 'Former member' }}</strong><small>{{ $s->user?->email }}</small></td>
            <td>{{ $s->lesson?->position }}. {{ $s->lesson?->title }}</td>
            <td>{{ $s->submitted_at?->format('j M Y, g:i a') }}<small>{{ $s->file_name ? 'File: '.$s->file_name : 'Written answer' }}</small></td>
            <td><span class="badge {{ $s->statusBadge() }}">{{ $s->statusLabel() }}</span>@if($s->reviewer)<small>by {{ $s->reviewer->name }}</small>@endif</td>
            <td><button class="btn btn-light" data-open-modal="submission-{{ $s->id }}"><i class="fas fa-eye"></i> {{ $s->status === 'submitted' ? 'Review' : 'View' }}</button></td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">No assignments handed in{{ $filters['status'] ? ' with this status' : '' }} yet.</td></tr>
    @endforelse
    </tbody>
</table></div><div class="pagination">{{ $submissions->links() }}</div></div>

@foreach($submissions as $s)
<div id="submission-{{ $s->id }}" class="modal"><div class="modal-card large">
    <div class="modal-head"><h2>{{ $s->user?->name ?? 'Former member' }} · {{ $s->lesson?->title }}</h2><button class="icon-btn" data-close-modal aria-label="Close"><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.courses.assignments.review', [$course, $s]) }}">@csrf @method('PUT')
    <x-admin.form-tabs :prefix="'submission-'.$s->id" :tabs="['answer' => 'Answer', 'review' => 'Review']">
        <x-admin.form-tab name="answer">
            <div class="assign-task"><span>Assignment</span>{!! nl2br(e($s->lesson?->assignment_instructions)) !!}</div>
            @if($s->body)<div class="assign-answer">{!! nl2br(e($s->body)) !!}</div>@endif
            @if($s->file_path)<p><a class="btn btn-light" href="{{ route('admin.courses.assignments.file', [$course, $s]) }}"><i class="fas fa-paperclip"></i> Download {{ $s->file_name ?: 'file' }}</a></p>@endif
            <p class="muted">Handed in {{ $s->submitted_at?->format('l j F Y, g:i a') }}.</p>
        </x-admin.form-tab>
        <x-admin.form-tab name="review">
            <div class="form-grid">
                <label class="span-2">Decision<select name="status" required>
                    <option value="approved" @selected($s->status !== 'needs_changes')>Approve</option>
                    <option value="needs_changes" @selected($s->status === 'needs_changes')>Ask for changes</option>
                </select></label>
                <label class="span-2">Feedback for the youth<textarea name="feedback" rows="5" maxlength="5000" placeholder="e.g. Great reflection! Next time, add a Bible verse that supports your point.">{{ $s->feedback }}</textarea><small>Needed when you ask for changes.</small></label>
            </div>
        </x-admin.form-tab>
    </x-admin.form-tabs>
    <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-check"></i> Save review</button></div>
    </form>
</div></div>
@endforeach
<style>
.assign-filter{display:flex;gap:10px;align-items:end}.assign-filter label{font-size:.8125rem;font-weight:700;color:#475467;display:grid;gap:6px;min-width:260px}.assign-filter select{border:1px solid #d0d5dd;border-radius:10px;padding:9px 11px}
.assign-task{padding:12px 14px;border-radius:12px;background:var(--primary-soft);margin-bottom:12px;line-height:1.55}.assign-task span{display:block;font-size:.6875rem;font-weight:800;text-transform:uppercase;color:var(--primary);margin-bottom:4px}
.assign-answer{padding:14px;border:1px solid var(--border);border-radius:12px;line-height:1.65;white-space:normal;max-height:46vh;overflow:auto}
</style>
@endsection
