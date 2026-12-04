@extends('youth.layout')
@section('title', $course->title.' | My Learning')
@section('youth_content')
@php
    $pct = (int) $enrolment->progress_percent;
    $doneCount = count($completedLessonIds);
    $position = $current ? $lessons->search(fn ($lesson) => $lesson->id === $current->id) : false;
    $previous = $position !== false && $position > 0 ? $lessons[$position - 1] : null;
    $next = $position !== false ? $lessons->get($position + 1) : null;
    $currentDone = $current && in_array((int) $current->id, $completedLessonIds, true);
@endphp

<nav class="yc-crumb" aria-label="Breadcrumb"><a href="{{ route('youth.learning') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> My courses</a></nav>

<section class="card yc-head">
    <span class="yc-icon" aria-hidden="true"><i class="{{ $course->iconClasses('fa-book-open') }}"></i></span>
    <div class="yc-head-copy">
        <h1>{{ $course->title }}</h1>
        <p class="muted">{{ $doneCount }} of {{ $lessons->count() }} {{ \Illuminate\Support\Str::plural('lesson', $lessons->count()) }} done</p>
        <div class="yc-progress">
            <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="Course progress"><span style="width:{{ min(100, max(0, $pct)) }}%"></span></div>
            <strong>{{ $pct }}%</strong>
        </div>
    </div>
    @if($enrolment->completed_at)
        <a class="btn btn-primary" href="{{ route('youth.certificates') }}"><i class="fas fa-award" aria-hidden="true"></i> View certificate</a>
    @endif
</section>

@if($lessons->isEmpty())
    <div class="card yc-empty"><i class="fas fa-hourglass-half" aria-hidden="true"></i><h2>Lessons are coming soon</h2><p class="muted">You're enrolled. We'll let you know when the first lesson is ready.</p></div>
@else
<div class="yc-layout">
    <aside class="card yc-outline" aria-label="Lessons">
        <h2>Lessons</h2>
        <ol>
            @foreach($lessons as $index => $lesson)
                @php($done = in_array((int) $lesson->id, $completedLessonIds, true))
                <li>
                    <a href="{{ route('youth.courses.show', ['course' => $course, 'lesson' => $lesson->id]) }}" class="{{ $current && $current->id === $lesson->id ? 'is-current' : '' }} {{ $done ? 'is-done' : '' }}" @if($current && $current->id === $lesson->id) aria-current="page" @endif>
                        <span class="yc-num">@if($done)<i class="fas fa-check" aria-label="Done"></i>@else{{ $index + 1 }}@endif</span>
                        <span>{{ $lesson->title ?? 'Lesson '.($index + 1) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </aside>

    <article class="card yc-lesson">
        <span class="badge {{ $currentDone ? 'badge-good' : '' }}">Lesson {{ $position + 1 }} of {{ $lessons->count() }}@if($currentDone) · Completed @endif</span>
        <h2>{{ $current->title ?? 'Lesson '.($position + 1) }}</h2>
        @if(!empty($current->body))
            <div class="yc-body">{!! nl2br(e($current->body)) !!}</div>
        @endif
        @if(!empty($current->media_url))
            <a class="btn" href="{{ $current->media_url }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-play" aria-hidden="true"></i> Open lesson media</a>
        @endif

        <div class="yc-actions">
            @if($previous)
                <a class="btn btn-ghost" href="{{ route('youth.courses.show', ['course' => $course, 'lesson' => $previous->id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Previous</a>
            @endif
            <span class="yc-spacer"></span>
            @if(! $currentDone)
                <form method="POST" action="{{ route('youth.lessons.complete', $current) }}">@csrf<button class="btn btn-primary" type="submit"><i class="fas fa-check" aria-hidden="true"></i> Mark complete</button></form>
            @elseif($next)
                <a class="btn btn-primary" href="{{ route('youth.courses.show', ['course' => $course, 'lesson' => $next->id]) }}">Next lesson <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            @endif
        </div>
    </article>
</div>
@endif

<style>
.yc-crumb{margin-bottom:14px}.yc-crumb a{display:inline-flex;gap:8px;align-items:center;font-weight:800;color:var(--primary)}
.yc-head{display:flex;gap:16px;align-items:center;padding:18px;margin-bottom:18px;flex-wrap:wrap}
.yc-head-copy{flex:1;min-width:200px}.yc-head h1{margin:0 0 4px;font-size:clamp(1.3rem,3vw,1.8rem);line-height:1.15}.yc-head p{margin:0 0 8px}
.yc-icon{width:50px;height:50px;min-width:50px;border-radius:14px;display:grid;place-items:center;font-size:1.2rem;background:var(--primary-soft);color:var(--primary)}
.yc-progress{display:flex;align-items:center;gap:10px}.yc-progress .meter{flex:1}
.yc-layout{display:grid;grid-template-columns:minmax(220px,300px) minmax(0,1fr);gap:18px;align-items:start}
.yc-outline{padding:14px;position:sticky;top:90px}.yc-outline h2{margin:0 0 10px;font-size:1rem}
.yc-outline ol{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.yc-outline a{display:flex;gap:10px;align-items:center;padding:8px 10px;border-radius:10px;color:inherit;font-weight:600;line-height:1.3}
.yc-outline a:hover{background:var(--primary-soft)}.yc-outline a.is-current{background:var(--primary-soft);color:var(--primary);font-weight:800}
.yc-num{width:28px;height:28px;min-width:28px;border-radius:8px;display:grid;place-items:center;font-size:.8rem;font-weight:900;background:var(--paper-2,#f1eef6);color:var(--primary)}
.yc-outline a.is-done .yc-num{background:var(--primary);color:#fff}
.yc-lesson{padding:20px;display:flex;flex-direction:column;gap:14px;align-items:flex-start;min-width:0}
.yc-lesson h2{margin:0;font-size:clamp(1.15rem,2.6vw,1.5rem)}
.yc-body{line-height:1.7;overflow-wrap:anywhere;width:100%}
.yc-actions{display:flex;gap:10px;align-items:center;width:100%;flex-wrap:wrap;margin-top:6px;padding-top:14px;border-top:1px solid var(--line,#eee)}
.yc-actions form{margin:0}.yc-spacer{flex:1}
.yc-empty{text-align:center;padding:30px}.yc-empty>i{font-size:1.8rem;color:var(--primary)}
@media(max-width:820px){.yc-layout{grid-template-columns:1fr}.yc-outline{position:static}.yc-actions .btn,.yc-actions form{flex:1 1 100%}.yc-actions form .btn{width:100%}.yc-spacer{display:none}}
</style>
@endsection
