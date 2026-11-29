@extends('youth.layout')
@section('title', 'Surveys | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Have your <span class="scribble">say</span></h1>
    <p>Short surveys from your church's youth team. Your answers help shape what happens next.</p>
</section>

<div class="survey-list">
@forelse($open as $survey)
    @php($done = in_array($survey->id, $answered, true))
    <article class="card survey-row">
        <div>
            <h2>{{ $survey->title }}</h2>
            <p class="muted">{{ $survey->questions_count }} {{ \Illuminate\Support\Str::plural('question', $survey->questions_count) }}
                · {{ $survey->is_anonymous ? 'Anonymous' : 'Your name is recorded' }}
                @if($survey->closes_at) · Closes {{ $survey->closes_at->format('j M, g:i A') }}@endif</p>
        </div>
        @if($done)
            <span class="badge badge-good"><i class="fas fa-check"></i> Answered</span>
        @else
            <a class="btn btn-primary" href="{{ route('youth.surveys.show', $survey) }}">Take survey</a>
        @endif
    </article>
@empty
    <div class="card empty-card">
        <span class="empty-emoji" aria-hidden="true"><i class="fas fa-square-poll-vertical"></i></span>
        <h3>No surveys right now</h3>
        <p class="muted">You can always <a href="{{ route('youth.feedback') }}">send us feedback</a>.</p>
    </div>
@endforelse
</div>

<style>
.survey-list{display:grid;gap:12px}.survey-row{display:flex;justify-content:space-between;gap:14px;align-items:center}.survey-row h2{margin:0 0 4px;font-size:1.15rem}.survey-row p{margin:0}
.empty-card{text-align:center}
@media(max-width:560px){.survey-row{flex-direction:column;align-items:flex-start}}
</style>
@endsection
