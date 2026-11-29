@extends('youth.layout')
@section('title', $survey->title.' | COU Youth')
@section('youth_content')
<nav style="margin-bottom:16px"><a href="{{ route('youth.surveys') }}"><i class="fas fa-arrow-left"></i> All surveys</a></nav>

<section class="card survey">
    <h1>{{ $survey->title }}</h1>
    @if($survey->description)<p class="muted">{!! nl2br(e($survey->description)) !!}</p>@endif
    <p class="privacy"><i class="fas {{ $survey->is_anonymous ? 'fa-user-secret' : 'fa-id-badge' }}" aria-hidden="true"></i>
        {{ $survey->is_anonymous ? 'This survey is anonymous. Your answers are not linked to your name.' : 'Your name is recorded with your answers.' }}</p>

    @if($errors->any())
        <div class="flash" role="alert" style="background:#fef2f2;color:#991b1b"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('youth.surveys.submit', $survey) }}" class="survey-form">
        @csrf
        @foreach($survey->questions as $q)
            @php($name = 'answers['.$q->id.']')
            @php($old = old('answers.'.$q->id))
            <fieldset class="question">
                <legend>{{ $loop->iteration }}. {{ $q->prompt }}@if($q->is_required) <span class="req" aria-label="required">*</span>@endif</legend>
                @switch($q->type)
                    @case('single_choice')
                        @foreach($q->options ?? [] as $option)
                            <label class="choice"><input type="radio" name="{{ $name }}" value="{{ $option }}" @checked($old === $option) @required($q->is_required)> {{ $option }}</label>
                        @endforeach
                        @break
                    @case('multiple_choice')
                        @foreach($q->options ?? [] as $option)
                            <label class="choice"><input type="checkbox" name="{{ $name }}[]" value="{{ $option }}" @checked(in_array($option, (array) $old, true))> {{ $option }}</label>
                        @endforeach
                        @break
                    @case('rating')
                        <div class="rating">
                            @foreach(range(1, 5) as $n)
                                <label><input type="radio" name="{{ $name }}" value="{{ $n }}" @checked((string) $old === (string) $n) @required($q->is_required)><span>{{ $n }}</span></label>
                            @endforeach
                        </div>
                        <small class="muted">1 = not at all, 5 = very much</small>
                        @break
                    @default
                        <textarea name="{{ $name }}" rows="3" maxlength="2000" @required($q->is_required)>{{ is_string($old) ? $old : '' }}</textarea>
                @endswitch
            </fieldset>
        @endforeach
        <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i> Submit answers</button>
    </form>
</section>

<style>
.survey{max-width:760px}.survey h1{margin:0 0 8px}.privacy{font-weight:700;margin:10px 0 18px}
.survey-form{display:grid;gap:18px}.question{border:0;margin:0;padding:0;display:grid;gap:8px}.question legend{font-weight:800;margin-bottom:6px}.req{color:#b91c1c}
.choice{display:flex;gap:10px;align-items:center}.rating{display:flex;gap:8px}.rating label{position:relative}.rating input{position:absolute;opacity:0}
.rating span{display:grid;place-items:center;width:44px;height:44px;border-radius:12px;border:var(--bw,2px) solid var(--edge);font-weight:800;cursor:pointer}
.rating input:checked+span{background:var(--primary);color:#fff;border-color:var(--primary)}.rating input:focus-visible+span{outline:3px solid var(--primary);outline-offset:2px}
.question textarea{width:100%}
</style>
@endsection
