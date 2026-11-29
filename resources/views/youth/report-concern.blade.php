@extends('youth.layout')
@section('title', 'Report a concern | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Report a <span class="scribble">concern</span></h1>
    <p>If you or someone else is being hurt, threatened or made to feel unsafe, tell us here. Only trained safeguarding officers read these reports. Your leaders and other members never see them.</p>
</section>

<div class="card concern-alert" role="note">
    <strong><i class="fas fa-phone"></i> In danger right now?</strong>
    Call the police on <a href="tel:999">999</a> or the Uganda Child Helpline on <a href="tel:116">116</a> (free).
</div>

@if(session('concern_reference'))
    <div class="card concern-done" role="status">
        <h2><i class="fas fa-circle-check"></i> Thank you. Your report was sent.</h2>
        <p>Your reference is <strong>{{ session('concern_reference') }}</strong>. A safeguarding officer will review it. You did the right thing by speaking up.</p>
    </div>
@else
    @if($errors->any())<div class="form-errors" role="alert">{{ $errors->first() }}</div>@endif

    <form class="card concern-form" method="POST" action="{{ route('safeguarding.concerns.store') }}">
        @csrf
        <label>What is it about?
            <select name="category" required>
                <option value="">Choose one</option>
                @foreach($categories as $value => $label)
                    <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Who is involved? <small>A name, role or description. Write "me" if it is about you.</small>
            <input type="text" name="about" value="{{ old('about') }}" maxlength="300" required>
        </label>
        <label>What happened? <small>Where and when, and anything else that would help.</small>
            <textarea name="description" rows="6" maxlength="5000" required>{{ old('description') }}</textarea>
        </label>
        <label class="concern-check"><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))> This is urgent: someone may be at risk today.</label>
        <label class="concern-check"><input type="checkbox" name="contact_ok" value="1" @checked(old('contact_ok', true))> A safeguarding officer may contact me about this.</label>
        <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i> Send report privately</button>
    </form>
@endif

<style>
.concern-alert{margin-bottom:18px;background:var(--coral-soft)}
.concern-alert a{font-weight:800}
.concern-form{display:grid;gap:14px;max-width:720px}
.concern-form label{display:grid;gap:6px;font-weight:700}
.concern-form small{font-weight:400;color:var(--ink-soft)}
.concern-form input[type=text],.concern-form textarea,.concern-form select{font:inherit;padding:9px 12px;border:1.5px solid var(--line);border-radius:12px;background:#fff}
.concern-check{display:flex!important;gap:10px;align-items:flex-start;font-weight:400!important}
.concern-check input{margin-top:4px;width:18px;height:18px}
.concern-done h2{font-size:1.15rem;margin:0 0 6px}
.form-errors{margin-bottom:18px;padding:13px 16px;border-radius:14px;background:var(--coral-soft);border:1.5px solid var(--coral);font-weight:600}
</style>
@endsection
