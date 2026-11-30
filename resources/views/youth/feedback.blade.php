@extends('youth.layout')
@section('title', 'Send Feedback | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Send <span class="scribble">feedback</span></h1>
    <p>Tell the youth team what's working, what isn't, or what you'd love to see.</p>
</section>

<section class="card feedback-card">
    @if($errors->any())
        <div class="flash" role="alert" style="background:#fef2f2;color:#991b1b"><ul style="margin:0;padding-left:18px">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('youth.feedback.store') }}" class="feedback-form">
        @csrf
        <label>What kind of feedback?
            <select name="category" required>@foreach(\App\Models\FeedbackSubmission::CATEGORIES as $value => $label)<option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>@endforeach</select>
        </label>
        <label>Your message<textarea placeholder="Tell us what works, what does not, or an idea" name="message" rows="6" required maxlength="3000">{{ old('message') }}</textarea></label>
        <input type="hidden" name="page_url" value="{{ old('page_url', url()->previous()) }}">
        <p class="muted note"><i class="fas fa-shield-halved" aria-hidden="true"></i> If you or someone else is in danger, please <a href="{{ route('safeguarding.concerns.create') }}">report a concern</a> so the right people see it straight away.</p>
        <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane"></i> Send feedback</button>
    </form>
</section>

<style>
.feedback-card{max-width:680px}.feedback-form{display:grid;gap:14px}.feedback-form label{display:grid;gap:6px;font-weight:700}.note{font-size:.9rem;margin:0}
</style>
@endsection
