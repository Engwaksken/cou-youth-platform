@extends('youth.layout')
@section('title', $survey->title.' | COU Youth')
@section('youth_content')
@php
    $requiredCount = $survey->questions->where('is_required', true)->count();
    $total = $survey->questions->count();
@endphp
<div class="sv">
    <nav class="sv-back"><a href="{{ route('youth.surveys') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> All surveys</a></nav>

    <header class="sv-card sv-header">
        <h1>{{ $survey->title }}</h1>
        @if($survey->description)<p class="sv-intro">{!! nl2br(e($survey->description)) !!}</p>@endif
        <p class="sv-privacy"><i class="fas {{ $survey->is_anonymous ? 'fa-user-secret' : 'fa-id-badge' }}" aria-hidden="true"></i>
            {{ $survey->is_anonymous ? 'Anonymous: your answers are not linked to your name.' : 'Your name is recorded with your answers.' }}</p>
        <div class="sv-meta">
            <span>{{ $total }} {{ \Illuminate\Support\Str::plural('question', $total) }}</span>
            @if($survey->closes_at)<span>Closes {{ $survey->closes_at->format('j M, g:i A') }}</span>@endif
            @if($requiredCount)<span class="sv-req-note"><span class="sv-req">*</span> Required</span>@endif
        </div>
    </header>

    @if($errors->any())
        <div class="sv-card sv-alert" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> {{ $errors->count() === 1 ? 'One answer needs' : $errors->count().' answers need' }} your attention below.</div>
    @endif
    @error('survey')<div class="sv-card sv-alert" role="alert">{{ $message }}</div>@enderror

    <form method="POST" action="{{ route('youth.surveys.submit', $survey) }}" class="sv-form" data-survey-form novalidate>
        @csrf
        @foreach($survey->questions as $q)
            @php
                $name = 'answers['.$q->id.']';
                $old = old('answers.'.$q->id);
                $error = $errors->first('answers.'.$q->id);
                $fid = 'q'.$q->id;
            @endphp
            <fieldset class="sv-card sv-q @if($error) has-error @endif" data-question @if($q->is_required) data-required @endif aria-describedby="{{ $fid }}-help {{ $fid }}-err">
                <legend class="sv-title"><span class="sr-only">Question {{ $loop->iteration }}: </span>{{ $q->prompt }}@if($q->is_required) <span class="sv-req" aria-label="required">*</span>@endif</legend>
                @if($q->help_text)<p class="sv-help" id="{{ $fid }}-help">{{ $q->help_text }}</p>@endif

                @switch($q->type)
                    @case('single_choice')
                        <div class="sv-choices">
                        @foreach($q->options ?? [] as $option)
                            <label class="sv-choice"><input type="radio" name="{{ $name }}" value="{{ $option }}" @checked($old === $option)><span class="sv-dot" aria-hidden="true"></span> {{ $option }}</label>
                        @endforeach
                        </div>
                        @break
                    @case('multiple_choice')
                        <div class="sv-choices">
                        @foreach($q->options ?? [] as $option)
                            <label class="sv-choice"><input type="checkbox" name="{{ $name }}[]" value="{{ $option }}" @checked(in_array($option, (array) $old, true))><span class="sv-box" aria-hidden="true"></span> {{ $option }}</label>
                        @endforeach
                        </div>
                        @break
                    @case('dropdown')
                        <select name="{{ $name }}" class="sv-select" aria-label="{{ $q->prompt }}">
                            <option value="">Choose</option>
                            @foreach($q->options ?? [] as $option)<option value="{{ $option }}" @selected($old === $option)>{{ $option }}</option>@endforeach
                        </select>
                        @break
                    @case('rating')
                        <div class="sv-scale" role="radiogroup" aria-label="{{ $q->prompt }}, 1 is not at all and 5 is very much">
                            <span class="sv-scale-end">Not at all</span>
                            @foreach(range(1, 5) as $n)
                                <label><span>{{ $n }}</span><input type="radio" name="{{ $name }}" value="{{ $n }}" @checked((string) $old === (string) $n)><i aria-hidden="true"></i></label>
                            @endforeach
                            <span class="sv-scale-end">Very much</span>
                        </div>
                        @break
                    @case('date')
                        <input type="date" name="{{ $name }}" class="sv-line sv-date" value="{{ is_string($old) ? $old : '' }}" aria-label="{{ $q->prompt }}">
                        @break
                    @case('short_text')
                        <input type="text" name="{{ $name }}" class="sv-line" maxlength="300" placeholder="Your answer" value="{{ is_string($old) ? $old : '' }}" aria-label="{{ $q->prompt }}">
                        @break
                    @default
                        <textarea name="{{ $name }}" class="sv-line sv-area" rows="2" maxlength="2000" placeholder="Your answer" aria-label="{{ $q->prompt }}" data-autogrow>{{ is_string($old) ? $old : '' }}</textarea>
                @endswitch

                <p class="sv-err" id="{{ $fid }}-err" role="alert" @if(!$error) hidden @endif><i class="fas fa-circle-exclamation" aria-hidden="true"></i> <span>{{ $error ?: 'This question is required.' }}</span></p>
                @if(in_array($q->type, ['single_choice', 'rating'], true))
                    <button type="button" class="sv-clear" data-clear @if(blank($old)) hidden @endif>Clear selection</button>
                @endif
            </fieldset>
        @endforeach

        <div class="sv-submit">
            <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane" aria-hidden="true"></i> Submit</button>
            <div class="sv-progress" aria-hidden="true"><span data-progress-bar></span></div>
            <small class="muted" data-progress-text aria-live="polite"></small>
        </div>
    </form>
</div>

<style>
.sv .sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.sv{max-width:770px;margin:0 auto;display:grid;gap:12px}
.sv-back{margin-bottom:2px}
.sv-card{background:#fff;border:1px solid var(--line,#e4e7ec);border-radius:14px;padding:22px 24px;box-shadow:0 1px 2px rgba(16,24,40,.05)}
.sv-header{border-top:10px solid var(--primary);padding-top:20px}
.sv-header h1{margin:0 0 10px;font-size:clamp(1.5rem,3vw,2rem);line-height:1.2}
.sv-intro{margin:0 0 12px;color:#344054;line-height:1.6}
.sv-privacy{margin:0;font-weight:700;font-size:.92rem}
.sv-meta{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:14px;padding-top:12px;border-top:1px solid var(--line,#e4e7ec);color:var(--muted);font-size:.85rem}
.sv-req{color:#d93025}.sv-req-note{margin-left:auto}
.sv-alert{border-color:#fda29b;background:#fef3f2;color:#912018;font-weight:600;padding:14px 20px}
.sv-form{display:grid;gap:12px}
.sv-q{margin:0;min-width:0;transition:border-color .15s,box-shadow .15s}
.sv-q:focus-within{border-left:6px solid var(--primary);padding-left:19px}
.sv-q.has-error{border-color:#d93025;border-left:6px solid #d93025;padding-left:19px}
.sv-title{float:left;width:100%;padding:0;margin:0 0 6px;font-size:1.05rem;font-weight:700;line-height:1.45}
.sv-title+*{clear:both}
.sv-help{margin:0 0 6px;color:#475467;font-size:.9rem;clear:both}
.sv-choices{display:grid;gap:2px;margin-top:10px;clear:both}
.sv-choice{position:relative;display:flex;align-items:center;gap:14px;padding:9px 8px;margin:0 -8px;border-radius:10px;cursor:pointer;line-height:1.4}
.sv-choice:hover{background:var(--primary-soft,#f4f1fa)}
.sv-choice input{position:absolute;opacity:0;pointer-events:none}
.sv-dot,.sv-box{flex:0 0 20px;width:20px;height:20px;border:2px solid #667085;border-radius:50%;display:grid;place-items:center;transition:border-color .12s}
.sv-box{border-radius:4px}
.sv-choice input:checked+.sv-dot{border-color:var(--primary)}
.sv-choice input:checked+.sv-dot::after{content:"";width:10px;height:10px;border-radius:50%;background:var(--primary)}
.sv-choice input:checked+.sv-box{border-color:var(--primary);background:var(--primary)}
.sv-choice input:checked+.sv-box::after{content:"";width:5px;height:10px;border:solid #fff;border-width:0 2px 2px 0;transform:translateY(-1px) rotate(45deg)}
.sv-choice input:focus-visible+span{outline:3px solid var(--primary);outline-offset:2px}
.sv-select{margin-top:10px;min-width:min(100%,16rem);padding:10px 12px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;font:inherit}
.sv-line{display:block;width:min(100%,32rem);margin-top:12px;padding:8px 0!important;border:0!important;border-bottom:1px solid #d0d5dd!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;font:inherit;transition:border-color .15s}
.sv-line:focus{outline:0;border-bottom:2px solid var(--primary)!important}
.sv-area{width:100%;resize:none;overflow:hidden;min-height:2.6em;line-height:1.5}
.sv-date{width:auto}
.sv-scale{display:flex;align-items:flex-end;justify-content:center;gap:4px;margin-top:14px;flex-wrap:wrap;clear:both}
.sv-scale label{display:flex;flex-direction:column;align-items:center;gap:8px;padding:6px 12px;border-radius:10px;cursor:pointer;font-size:.9rem;font-weight:600}
.sv-scale label:hover{background:var(--primary-soft,#f4f1fa)}
.sv-scale input{position:absolute;opacity:0;pointer-events:none}
.sv-scale i{width:22px;height:22px;border:2px solid #667085;border-radius:50%;display:grid;place-items:center}
.sv-scale input:checked+i{border-color:var(--primary)}
.sv-scale input:checked+i::after{content:"";width:11px;height:11px;border-radius:50%;background:var(--primary)}
.sv-scale input:focus-visible+i{outline:3px solid var(--primary);outline-offset:2px}
.sv-scale-end{padding-bottom:8px;font-size:.82rem;color:var(--muted)}
.sv-err{display:flex;align-items:center;gap:8px;margin:14px 0 0;color:#d93025;font-size:.88rem;clear:both}
.sv-err[hidden]{display:none}
.sv-clear{display:block;margin:8px 0 0 auto;border:0;background:none;color:var(--muted);font-weight:600;font-size:.85rem;cursor:pointer;padding:6px 8px;border-radius:8px}
.sv-clear:hover{background:#f2f4f7;color:var(--ink)}
.sv-clear[hidden]{display:none}
.sv-submit{display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:4px 0 24px}
.sv-progress{flex:1;min-width:120px;max-width:220px;height:8px;border-radius:999px;background:#eaecf0;overflow:hidden}
.sv-progress span{display:block;height:100%;width:0;background:var(--primary);transition:width .25s}
@media(max-width:560px){.sv-card{padding:18px 16px}.sv-q:focus-within,.sv-q.has-error{padding-left:11px}.sv-scale{justify-content:space-between}.sv-scale label{padding:6px 4px}.sv-scale-end{width:100%;padding:0}.sv-req-note{margin-left:0}}
</style>
<script>
(function () {
    var form = document.querySelector('[data-survey-form]');
    if (!form) return;
    var questions = Array.prototype.slice.call(form.querySelectorAll('[data-question]'));
    var bar = form.querySelector('[data-progress-bar]');
    var text = form.querySelector('[data-progress-text]');

    function answered(q) {
        return Array.prototype.some.call(q.querySelectorAll('input, select, textarea'), function (el) {
            if (el.type === 'radio' || el.type === 'checkbox') return el.checked;
            return el.value.trim() !== '';
        });
    }
    function update(q) {
        var clear = q.querySelector('[data-clear]');
        if (clear) clear.hidden = !answered(q);
        if (answered(q) && q.classList.contains('has-error')) {
            q.classList.remove('has-error');
            q.querySelector('.sv-err').hidden = true;
        }
    }
    function progress() {
        var done = questions.filter(answered).length;
        bar.style.width = (questions.length ? done / questions.length * 100 : 0) + '%';
        text.textContent = done + ' of ' + questions.length + ' answered';
    }
    function grow(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; }

    form.addEventListener('input', function (e) {
        var q = e.target.closest('[data-question]');
        if (q) update(q);
        if (e.target.matches('[data-autogrow]')) grow(e.target);
        progress();
    });
    form.addEventListener('change', function (e) { var q = e.target.closest('[data-question]'); if (q) update(q); progress(); });
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-clear]');
        if (!btn) return;
        var q = btn.closest('[data-question]');
        q.querySelectorAll('input[type=radio]').forEach(function (r) { r.checked = false; });
        update(q); progress();
    });

    // Point out every unanswered required question at once, then jump to the first.
    form.addEventListener('submit', function (e) {
        var missing = questions.filter(function (q) { return q.hasAttribute('data-required') && !answered(q); });
        missing.forEach(function (q) {
            q.classList.add('has-error');
            var err = q.querySelector('.sv-err');
            err.querySelector('span').textContent = 'This question is required.';
            err.hidden = false;
        });
        if (missing.length) {
            e.preventDefault();
            missing[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            var first = missing[0].querySelector('input, select, textarea');
            if (first) first.focus({ preventScroll: true });
        }
    });

    form.querySelectorAll('[data-autogrow]').forEach(grow);
    progress();
})();
</script>
@endsection
