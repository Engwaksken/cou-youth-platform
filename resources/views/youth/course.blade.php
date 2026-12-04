@extends('youth.layout')
@section('title', $course->title.' | My Learning')
@section('youth_content')
@php
    $pct = (int) $summary['progress_percent'];
    $doneCount = count($completedLessonIds);
    $position = $current ? $lessons->search(fn ($lesson) => $lesson->id === $current->id) : false;
    $previous = $position !== false && $position > 0 ? $lessons[$position - 1] : null;
    $next = $position !== false ? $lessons->get($position + 1) : null;
    $currentDone = $current && in_array((int) $current->id, $completedLessonIds, true);
    $courseState = $course->availability();
    $canWork = $courseState === 'open';
    $mediaSrc = $current && $current->hasFile() && $courseState !== 'upcoming' ? route('youth.lessons.media', [$course, $current]) : null;
    $sections = $current ? collect($current->filledSections())->keyBy('key') : collect();
    $lessonQuiz = $current?->quiz && $current->quiz->questions()->exists() ? $current->quiz : null;
@endphp

<nav class="yc-crumb" aria-label="Breadcrumb"><a href="{{ route('youth.learning') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> My courses</a></nav>

<section class="card yc-head">
    <span class="yc-icon" aria-hidden="true"><i class="{{ $course->iconClasses('fa-book-open') }}"></i></span>
    <div class="yc-head-copy">
        <h1>{{ $course->title }}</h1>
        <p class="muted">{{ $doneCount }} of {{ $lessons->count() }} {{ \Illuminate\Support\Str::plural('lesson', $lessons->count()) }} done @if($course->periodLabel()) · <i class="fas fa-calendar-days" aria-hidden="true"></i> {{ $course->periodLabel() }} @endif</p>
        <div class="yc-progress">
            <div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-label="Course progress"><span style="width:{{ min(100, max(0, $pct)) }}%"></span></div>
            <strong>{{ $pct }}%</strong>
        </div>
        <ul class="yc-facts">
            <li><i class="fas fa-award" aria-hidden="true"></i> Pass mark <strong>{{ $summary['pass_mark'] }}%</strong></li>
            @if($summary['quizzes_total'] > 0)
                <li class="{{ $summary['passed'] ? 'is-good' : '' }}"><i class="fas fa-circle-question" aria-hidden="true"></i> Your quiz score <strong>{{ $summary['score'] }}%</strong> <span class="muted">({{ $summary['quizzes_passed'] }}/{{ $summary['quizzes_total'] }} quizzes passed)</span></li>
            @endif
        </ul>
    </div>
    @if($enrolment->completed_at)
        <a class="btn btn-primary" href="{{ route('youth.certificates') }}"><i class="fas fa-award" aria-hidden="true"></i> View certificate</a>
    @endif
</section>

@if($courseState === 'upcoming')
    <div class="yc-banner"><i class="fas fa-lock" aria-hidden="true"></i><div><strong>This course has not opened yet</strong><p>You're enrolled. Lessons open on {{ $course->available_from->format('l j F Y, g:i a') }}.</p></div></div>
@elseif($courseState === 'closed')
    <div class="yc-banner"><i class="fas fa-calendar-xmark" aria-hidden="true"></i><div><strong>This course has closed</strong><p>It closed on {{ $course->available_until->format('l j F Y, g:i a') }}. You can still read the lessons, but you can no longer mark them complete or take quizzes.</p></div></div>
@elseif($summary['lessons_total'] > 0 && $summary['lessons_done'] >= $summary['lessons_total'] && ! $summary['passed'])
    <div class="yc-banner"><i class="fas fa-circle-question" aria-hidden="true"></i><div><strong>Almost there</strong><p>You've finished every lesson. Reach an average of {{ $summary['pass_mark'] }}% in the quizzes to get your certificate.</p></div></div>
@endif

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
                        <span class="yc-num">@if($done)<i class="fas fa-check" aria-label="Done"></i>@elseif($courseState === 'upcoming')<i class="fas fa-lock" aria-label="Not open yet"></i>@else{{ $index + 1 }}@endif</span>
                        <span class="yc-outline-copy"><span>{{ $lesson->title ?? 'Lesson '.($index + 1) }}</span>@if($lesson->durationLabel())<small><i class="far fa-clock" aria-hidden="true"></i> {{ $lesson->durationLabel() }}</small>@endif</span>
                    </a>
                </li>
            @endforeach
        </ol>
        @if($finalQuizzes->isNotEmpty())
            <h2 class="yc-outline-sub">Course quiz</h2>
            <ul class="yc-quiz-links">
                @foreach($finalQuizzes as $quiz)
                    <li><a href="{{ route('youth.courses.quiz', [$course, $quiz]) }}"><i class="fas fa-circle-question" aria-hidden="true"></i><span>{{ $quiz->title }}</span>@isset($bestScores[$quiz->id])<em class="{{ $bestScores[$quiz->id] >= $summary['pass_mark'] ? 'is-good' : '' }}">{{ $bestScores[$quiz->id] }}%</em>@endisset</a></li>
                @endforeach
            </ul>
        @endif
    </aside>

    <article class="card yc-lesson">
        <div class="yc-lesson-meta">
            <span class="badge {{ $currentDone ? 'badge-good' : '' }}">Lesson {{ $position + 1 }} of {{ $lessons->count() }}@if($currentDone) · Completed @endif</span>
            @if($current->durationLabel())<span class="yc-duration"><i class="far fa-clock" aria-hidden="true"></i> {{ $current->durationLabel() }}</span>@endif
        </div>
        <h2>{{ $current->title ?? 'Lesson '.($position + 1) }}</h2>

        @if($courseState === 'upcoming')
            <div class="yc-locked"><i class="fas fa-lock" aria-hidden="true"></i><div><strong>This lesson is not open yet</strong><p class="muted">The course opens on {{ $course->available_from->format('l j F Y, g:i a') }}. Come back then.</p></div></div>
        @else
            @if($s = $sections->get('introduction'))<div class="yc-intro">{!! nl2br(e($s['text'])) !!}</div>@endif

            @if($s = $sections->get('objectives'))
                <section class="yc-section"><h3><i class="fas fa-bullseye" aria-hidden="true"></i> By the end of this lesson you will</h3><ul class="yc-checks">@foreach($s['items'] as $item)<li>{{ $item }}</li>@endforeach</ul></section>
            @endif

            @if($s = $sections->get('body'))<section class="yc-section"><h3><i class="fas fa-book-open" aria-hidden="true"></i> Lesson</h3><div class="yc-body">{!! nl2br(e($s['text'])) !!}</div></section>@endif

            @if($mediaSrc || ! empty($current->media_url))
                <section class="yc-section"><h3><i class="fas fa-circle-play" aria-hidden="true"></i> {{ in_array($current->media_type, ['video', 'url'], true) || ! $current->media_type ? 'Video teaching' : 'Lesson resource' }}</h3>
                    <div class="yc-media">
                        @if($mediaSrc)
                            @switch($current->media_type)
                                @case('video')<video controls preload="metadata" playsinline src="{{ $mediaSrc }}"></video>@break
                                @case('audio')<audio controls preload="metadata" src="{{ $mediaSrc }}"></audio>@break
                                @case('pdf')<iframe src="{{ $mediaSrc }}" title="{{ $current->title }} (PDF)" loading="lazy"></iframe>@break
                                @case('image')<img src="{{ $mediaSrc }}" alt="{{ $current->title }}" loading="lazy">@break
                            @endswitch
                            <a class="btn btn-ghost" href="{{ $mediaSrc }}" target="_blank" rel="noopener"><i class="fas {{ \App\Models\Lesson::MEDIA_TYPES[$current->media_type]['icon'] ?? 'fa-file' }}" aria-hidden="true"></i> {{ $current->media_type === 'document' ? 'Download' : 'Open' }} {{ $current->media_name ?: 'lesson file' }}</a>
                        @else
                            @if($current->embedUrl())
                                <div class="yc-embed"><iframe src="{{ $current->embedUrl() }}" title="{{ $current->title }} video" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
                            @endif
                            <a class="btn btn-ghost" href="{{ $current->media_url }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> Open lesson link</a>
                        @endif
                    </div>
                </section>
            @endif

            @if($s = $sections->get('bible_references'))
                <section class="yc-section"><h3><i class="fas fa-bible" aria-hidden="true"></i> Bible references</h3><ul class="yc-refs">@foreach($s['items'] as $item)<li>{{ $item }}</li>@endforeach</ul></section>
            @endif

            @if($s = $sections->get('practical_activity'))<section class="yc-section yc-activity"><h3><i class="fas fa-people-group" aria-hidden="true"></i> Practical activity</h3><div class="yc-body">{!! nl2br(e($s['text'])) !!}</div></section>@endif

            @if($s = $sections->get('reflection_questions'))
                <section class="yc-section"><h3><i class="fas fa-lightbulb" aria-hidden="true"></i> Reflection questions</h3><ol class="yc-questions">@foreach($s['items'] as $item)<li>{{ $item }}</li>@endforeach</ol></section>
            @endif

            @if($s = $sections->get('memory_verse'))<blockquote class="yc-verse"><span><i class="fas fa-quote-left" aria-hidden="true"></i> Memory verse</span>{!! nl2br(e($s['text'])) !!}</blockquote>@endif

            @if($s = $sections->get('closing_prayer'))<section class="yc-section yc-prayer"><h3><i class="fas fa-hands-praying" aria-hidden="true"></i> Closing prayer</h3><div class="yc-body">{!! nl2br(e($s['text'])) !!}</div></section>@endif

            @if($lessonQuiz)
                <div class="yc-quiz-card">
                    <div><strong><i class="fas fa-circle-question" aria-hidden="true"></i> Lesson quiz</strong><p class="muted">{{ $lessonQuiz->title }} · {{ $lessonQuiz->questions()->count() }} questions @isset($bestScores[$lessonQuiz->id]) · Best score {{ $bestScores[$lessonQuiz->id] }}% @endisset</p></div>
                    <a class="btn {{ isset($bestScores[$lessonQuiz->id]) && $bestScores[$lessonQuiz->id] >= $summary['pass_mark'] ? 'btn-ghost' : 'btn-primary' }}" href="{{ route('youth.courses.quiz', [$course, $lessonQuiz]) }}">{{ isset($bestScores[$lessonQuiz->id]) ? 'Retake quiz' : 'Take quiz' }}</a>
                </div>
            @endif
        @endif

        <div class="yc-actions">
            @if($previous)
                <a class="btn btn-ghost" href="{{ route('youth.courses.show', ['course' => $course, 'lesson' => $previous->id]) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Previous</a>
            @endif
            <span class="yc-spacer"></span>
            @if(! $currentDone && $canWork)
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
.yc-facts{list-style:none;margin:10px 0 0;padding:0;display:flex;flex-wrap:wrap;gap:6px 18px;font-size:.85rem}.yc-facts li{display:flex;gap:6px;align-items:center}.yc-facts i{color:var(--primary)}.yc-facts .is-good strong{color:#15803d}
.yc-banner{display:flex;gap:14px;align-items:flex-start;padding:14px 16px;margin-bottom:18px;border-radius:14px;background:#fffbeb;border:1px solid #fde68a}.yc-banner>i{font-size:1.3rem;color:#b45309;margin-top:2px}.yc-banner p{margin:3px 0 0}
.yc-layout{display:grid;grid-template-columns:minmax(220px,300px) minmax(0,1fr);gap:18px;align-items:start}
.yc-outline{padding:14px;position:sticky;top:90px}.yc-outline h2{margin:0 0 10px;font-size:1rem}.yc-outline-sub{margin-top:16px!important}
.yc-outline ol,.yc-quiz-links{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.yc-outline a{display:flex;gap:10px;align-items:center;padding:8px 10px;border-radius:10px;color:inherit;font-weight:600;line-height:1.3}
.yc-outline a:hover{background:var(--primary-soft)}.yc-outline a.is-current{background:var(--primary-soft);color:var(--primary);font-weight:800}
.yc-num{width:28px;height:28px;min-width:28px;border-radius:8px;display:grid;place-items:center;font-size:.8rem;font-weight:900;background:var(--paper-2,#f1eef6);color:var(--primary)}
.yc-outline a.is-done .yc-num{background:var(--primary);color:#fff}
.yc-outline-copy{display:flex;flex-direction:column;min-width:0}.yc-outline-copy small{font-size:.72rem;font-weight:600;color:var(--muted,#6b7280)}
.yc-quiz-links a span{flex:1}.yc-quiz-links em{font-style:normal;font-size:.75rem;font-weight:800;color:#b45309}.yc-quiz-links em.is-good{color:#15803d}
.yc-lesson{padding:20px;display:flex;flex-direction:column;gap:16px;align-items:stretch;min-width:0}
.yc-lesson-meta{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.yc-duration{display:inline-flex;gap:6px;align-items:center;font-size:.85rem;font-weight:700;color:var(--muted,#6b7280)}
.yc-lesson h2{margin:0;font-size:clamp(1.15rem,2.6vw,1.5rem)}
.yc-intro{font-size:1.05rem;line-height:1.7;color:var(--ink,#1f2937);padding-left:14px;border-left:4px solid var(--primary)}
.yc-section h3{margin:0 0 8px;font-size:1rem;display:flex;gap:8px;align-items:center}.yc-section h3 i{color:var(--primary)}
.yc-body{line-height:1.7;overflow-wrap:anywhere;width:100%}
.yc-checks,.yc-refs{margin:0;padding:0;list-style:none;display:grid;gap:6px}.yc-checks li,.yc-refs li{display:flex;gap:8px;line-height:1.5}
.yc-checks li::before{content:"\f00c";font-family:"Font Awesome 6 Free";font-weight:900;color:#15803d}
.yc-refs{grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}.yc-refs li{padding:8px 12px;border-radius:10px;background:var(--primary-soft);color:var(--primary);font-weight:700}
.yc-questions{margin:0;padding-left:20px;display:grid;gap:6px;line-height:1.5}
.yc-activity,.yc-prayer{padding:14px;border-radius:14px;background:#f8f7fc}
.yc-verse{margin:0;padding:16px 18px;border-radius:14px;background:var(--primary);color:#fff;font-size:1.05rem;line-height:1.6;font-style:italic}.yc-verse span{display:block;font-style:normal;font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;opacity:.85;margin-bottom:6px}
.yc-quiz-card{display:flex;gap:14px;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:14px 16px;border-radius:14px;border:2px dashed var(--primary-soft)}.yc-quiz-card p{margin:3px 0 0}.yc-quiz-card strong i{color:var(--primary)}
.yc-locked{display:flex;gap:14px;align-items:flex-start;width:100%;padding:16px;border-radius:12px;background:#fffbeb;border:1px solid #fde68a}.yc-locked>i{font-size:1.4rem;color:#b45309;margin-top:2px}.yc-locked p{margin:4px 0 0}
.yc-media{width:100%;display:flex;flex-direction:column;gap:10px;align-items:flex-start}
.yc-media video,.yc-media img{width:100%;max-height:70vh;border-radius:12px;background:#000;object-fit:contain}.yc-media img{background:transparent}
.yc-media audio{width:100%}.yc-media iframe{width:100%;height:70vh;border:1px solid var(--line,#eee);border-radius:12px}
.yc-embed{position:relative;width:100%;aspect-ratio:16/9}.yc-embed iframe{position:absolute;inset:0;height:100%;border:0}
.yc-actions{display:flex;gap:10px;align-items:center;width:100%;flex-wrap:wrap;margin-top:6px;padding-top:14px;border-top:1px solid var(--line,#eee)}
.yc-actions form{margin:0}.yc-spacer{flex:1}
.yc-empty{text-align:center;padding:30px}.yc-empty>i{font-size:1.8rem;color:var(--primary)}
@media(max-width:820px){.yc-layout{grid-template-columns:1fr}.yc-outline{position:static}.yc-actions .btn,.yc-actions form{flex:1 1 100%}.yc-actions form .btn{width:100%}.yc-spacer{display:none}}
</style>
@endsection
