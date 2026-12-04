@extends('youth.layout')
@section('title', $quiz->title.' | '.$course->title)
@section('youth_content')
@php
    $best = $attempts->max('percentage');
    $last = $attempts->first();
    $canSubmit = $lockReason === null;
    $noun = $quiz->isExam() ? 'exam' : 'quiz';
    $back = $quiz->lesson ? route('youth.courses.show', ['course' => $course, 'lesson' => $quiz->lesson_id]) : route('youth.courses.show', $course);
@endphp

<nav class="yc-crumb" aria-label="Breadcrumb"><a href="{{ $back }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to {{ $quiz->lesson ? 'the lesson' : $course->title }}</a></nav>

<section class="card yq-head">
    <div>
        <p class="yq-kicker">{{ $quiz->isExam() ? 'Final exam' : ($quiz->lesson ? 'Lesson quiz · '.$quiz->lesson->title : 'Course quiz') }}</p>
        <h1>{{ $quiz->title }}</h1>
        <ul class="yq-facts">
            <li><i class="fas fa-list-ol" aria-hidden="true"></i> {{ $quiz->questions->count() }} {{ \Illuminate\Support\Str::plural('question', $quiz->questions->count()) }}</li>
            <li><i class="fas fa-award" aria-hidden="true"></i> Pass mark {{ $passMark }}%</li>
            @if($best !== null)<li class="{{ $best >= $passMark ? 'is-good' : 'is-off' }}"><i class="fas fa-star" aria-hidden="true"></i> Best score {{ $best }}%</li>@endif
            @if($quiz->time_limit_minutes)<li><i class="fas fa-stopwatch" aria-hidden="true"></i> {{ \App\Models\Lesson::durationLabelFor($quiz->time_limit_minutes) }} time limit</li>@endif
            @if($attemptsLeft !== null)<li><i class="fas fa-rotate" aria-hidden="true"></i> {{ $attemptsLeft }} {{ \Illuminate\Support\Str::plural('attempt', $attemptsLeft) }} left</li>@endif
        </ul>
    </div>
</section>

@if($lockReason)
    <div class="yc-banner"><i class="fas fa-lock" aria-hidden="true"></i><div><strong>{{ ucfirst($noun) }} not available</strong><p>{{ $lockReason }}</p></div></div>
@elseif($quiz->isExam())
    <div class="yc-banner yq-exam-intro"><i class="fas fa-graduation-cap" aria-hidden="true"></i><div><strong>Final exam</strong><p>Pass with {{ $passMark }}% or more to earn your certificate.@if($secondsLeft !== null) The clock is running: your answers are handed in automatically when time runs out.@endif</p></div></div>
@endif

@if($secondsLeft !== null)
    <div class="yq-timer" data-exam-timer data-seconds="{{ $secondsLeft }}" role="timer" aria-live="off"><i class="fas fa-stopwatch" aria-hidden="true"></i> Time left <strong data-timer-text>{{ intdiv($secondsLeft, 60) }}:{{ str_pad((string) ($secondsLeft % 60), 2, '0', STR_PAD_LEFT) }}</strong></div>
@endif

@if($quiz->questions->isEmpty() || ($quiz->isExam() && $lockReason))
    @if($quiz->questions->isEmpty())
    <div class="card yc-empty"><i class="fas fa-hourglass-half" aria-hidden="true"></i><h2>No questions yet</h2></div>
    @endif
@else
<form method="POST" action="{{ route('youth.courses.quiz.submit', [$course, $quiz]) }}" class="yq-form" data-quiz-form>
    @csrf
    @foreach($quiz->questions as $index => $question)
        @php($options = $question->type === 'true_false' ? ['True', 'False'] : array_values(array_filter((array) $question->options, fn ($o) => trim((string) $o) !== '')))
        <fieldset class="card yq-question">
            <legend><span class="yq-num">{{ $index + 1 }}</span>{{ $question->question }}</legend>
            @if($question->type === 'text')
                <label class="yq-text">Your answer<input name="answers[{{ $question->id }}]" placeholder="Type your answer" @disabled(! $canSubmit)></label>
            @else
                <div class="yq-options">
                    @foreach($options as $option)
                        <label class="yq-option"><input type="radio" name="answers[{{ $question->id }}]" value="{{ $option }}" @disabled(! $canSubmit) @checked(old('answers.'.$question->id) === $option)><span>{{ $option }}</span></label>
                    @endforeach
                </div>
            @endif
        </fieldset>
    @endforeach
    @if($canSubmit)
        <div class="yq-submit"><button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit {{ $quiz->isExam() ? 'exam' : 'answers' }}</button></div>
    @endif
</form>
@endif

@if($attempts->isNotEmpty())
    <section class="card yq-history">
        <h2>Your attempts</h2>
        <ol>@foreach($attempts as $attempt)<li><strong class="{{ $attempt->percentage >= $passMark ? 'is-good' : 'is-off' }}">{{ $attempt->percentage }}%</strong> <span class="muted">{{ $attempt->submitted_at?->format('j M Y, g:i a') }}</span></li>@endforeach</ol>
    </section>
@endif

<style>
.yc-crumb{margin-bottom:14px}.yc-crumb a{display:inline-flex;gap:8px;align-items:center;font-weight:800;color:var(--primary)}
.yq-head{padding:18px;margin-bottom:16px}.yq-head h1{margin:2px 0 8px;font-size:clamp(1.25rem,3vw,1.7rem)}
.yq-kicker{margin:0;font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--primary)}
.yq-facts{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:6px 18px;font-size:.85rem}.yq-facts li{display:flex;gap:6px;align-items:center}.yq-facts i{color:var(--primary)}
.is-good{color:#15803d}.is-off{color:#b45309}
.yc-banner{display:flex;gap:14px;align-items:flex-start;padding:14px 16px;margin-bottom:16px;border-radius:14px;background:#fffbeb;border:1px solid #fde68a}.yc-banner>i{font-size:1.3rem;color:#b45309;margin-top:2px}.yc-banner p{margin:3px 0 0}
.yq-form{display:grid;gap:14px}
.yq-question{margin:0;padding:16px;border:1px solid var(--line,#eee)}
.yq-question legend{display:flex;gap:10px;align-items:flex-start;font-weight:800;line-height:1.4;padding:0;float:left;width:100%;margin-bottom:12px}
.yq-num{width:28px;height:28px;min-width:28px;border-radius:50%;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:.8rem}
.yq-options{clear:both;display:grid;gap:8px}
.yq-option{display:flex;gap:10px;align-items:center;padding:10px 12px;border:1px solid var(--line,#e5e7eb);border-radius:12px;cursor:pointer}
.yq-option:has(input:checked){border-color:var(--primary);background:var(--primary-soft)}
.yq-option input{accent-color:var(--primary);width:18px;height:18px}
.yq-text{clear:both;display:grid;gap:6px;font-weight:700}.yq-text input{padding:10px 12px;border:1px solid var(--line,#e5e7eb);border-radius:10px}
.yq-submit{display:flex;justify-content:flex-end}
.yq-history{padding:16px;margin-top:16px}.yq-history h2{margin:0 0 8px;font-size:1rem}.yq-history ol{margin:0;padding-left:20px;display:grid;gap:4px}
.yc-empty{text-align:center;padding:30px}
.yq-timer{position:sticky;top:76px;z-index:5;display:flex;gap:8px;align-items:center;justify-content:center;margin-bottom:14px;padding:10px 14px;border-radius:999px;background:var(--primary);color:#fff;font-weight:700;box-shadow:0 8px 20px rgba(0,0,0,.12)}
.yq-timer strong{font-variant-numeric:tabular-nums;font-size:1.1rem}.yq-timer.is-low{background:#b42318}
.yq-exam-intro{background:var(--primary-soft);border-color:transparent}.yq-exam-intro>i{color:var(--primary)}
@media(max-width:600px){.yq-submit .btn{width:100%}}
</style>
@if($secondsLeft !== null)
<script>
(()=>{const box=document.querySelector('[data-exam-timer]');const form=document.querySelector('[data-quiz-form]');if(!box||!form)return;let left=+box.dataset.seconds;const text=box.querySelector('[data-timer-text]');let sent=false;
const tick=()=>{left=Math.max(0,left-1);text.textContent=Math.floor(left/60)+':'+String(left%60).padStart(2,'0');box.classList.toggle('is-low',left<=60);if(left===0&&!sent){sent=true;form.submit();}};
form.addEventListener('submit',()=>{sent=true;});setInterval(tick,1000);})();
</script>
@endif
@endsection
