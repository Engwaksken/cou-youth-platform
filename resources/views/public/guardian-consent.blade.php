@extends('public.layout')

@section('title', 'Parent or guardian consent | COU Youth')

@section('content')
@include('auth.partials.verify-styles')

<section class="verify-page" aria-label="Parent or guardian consent">
    <div class="verify-card">
        <div class="verify-icon" aria-hidden="true"><i class="fas fa-shield-heart"></i></div>
        <h1>Parent or guardian consent</h1>

        @if(session('status'))
            <div class="verify-alert info" role="status"><i class="fas fa-circle-info" aria-hidden="true"></i><span>{{ session('status') }}</span></div>
        @endif

        @if($consent->status === 'pending')
            <p class="verify-lead"><strong>{{ $youthFirstName }}</strong> has joined the Church of Uganda Youth Platform and named you as their {{ strtolower($consent->relationship ?: 'parent or guardian') }}.</p>

            <div style="font-size:.92rem;color:#475467;line-height:1.55;margin-bottom:18px">
                <p style="margin:0 0 8px">The platform is run by the Provincial Youth and Students Ministry. With your consent, {{ $youthFirstName }} can:</p>
                <ul style="margin:0 0 8px;padding-left:20px">
                    <li>join a Life Group led by verified adult leaders,</li>
                    <li>register for church youth events,</li>
                    <li>share prayer requests and take part in activities.</li>
                </ul>
                <p style="margin:0">Their contact details and photo are never shown publicly, and there is no open private messaging. Without consent the account stays limited to devotions, Bible study, news and media.</p>
            </div>

            @if($errors->any())
                <div class="verify-alert error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
            @endif

            <form method="post" action="{{ $formAction }}" class="verify-form">
                @csrf
                <label for="code">Code from the SMS sent to +{{ $maskedPhone }}</label>
                <input placeholder="6-digit code" id="code" class="verify-code" type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required>

                <label class="verify-check">
                    <input type="checkbox" name="agree" value="1" @checked(old('agree'))>
                    <span>I am {{ $youthFirstName }}'s parent or guardian and I give consent for them to use the Church of Uganda Youth Platform.</span>
                </label>

                <button type="submit" name="decision" value="approve" class="btn btn-primary verify-btn"><i class="fas fa-check" aria-hidden="true"></i> Give consent</button>
                <button type="submit" name="decision" value="decline" class="btn btn-light verify-btn" formnovalidate>I do not consent</button>
            </form>

            <p class="verify-note">You can withdraw consent at any time by contacting your Diocesan youth office.</p>
        @else
            <p class="verify-lead">
                @if($consent->status === 'approved')
                    Consent has been given. Thank you for supporting {{ $youthFirstName }}'s walk with Christ.
                @else
                    This consent request has been answered. If this is a mistake, please contact your Diocesan youth office.
                @endif
            </p>
        @endif
    </div>
</section>
@endsection
