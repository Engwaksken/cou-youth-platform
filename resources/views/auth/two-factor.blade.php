@extends('public.layout')

@section('title', 'Confirm it is you | COU Youth')

@section('content')
@include('auth.partials.verify-styles')

@php($query = $confirming ? ['confirm' => 1] : [])

<section class="verify-page" aria-label="Confirm it is you">
    <div class="verify-card">
        <div class="verify-icon" aria-hidden="true"><i class="fas fa-shield-halved"></i></div>
        <h1>Confirm it's you</h1>
        <p class="verify-lead">
            @if($confirming)
                This action needs a quick security check.
            @else
                Leader and administrator accounts use two-step sign-in to protect young people's information.
            @endif
        </p>

        @if(session('status'))
            <div class="verify-alert info" role="status"><i class="fas fa-circle-info" aria-hidden="true"></i><span>{{ session('status') }}</span></div>
        @endif
        @if($errors->any())
            <div class="verify-alert error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
        @endif

        @if($hasPasskeys)
            <button type="button" class="btn btn-primary verify-btn" data-passkey="confirm" data-passkey-status="passkeyStatus">
                <i class="fas fa-fingerprint" aria-hidden="true"></i> Use fingerprint, face or screen lock
            </button>
            <p class="verify-status" id="passkeyStatus" role="alert"></p>
            <div class="verify-divider" aria-hidden="true"><span>or use a code</span></div>
        @endif

        @if($codeSent)
            <form method="post" action="{{ route('two-factor.verify', $query) }}" class="verify-form">
                @csrf
                <label for="code">Code sent by {{ $channel === 'sms' ? 'SMS to +' : 'email to ' }}{{ $destination }}</label>
                <input placeholder="6-digit code" id="code" class="verify-code" type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
                <button type="submit" class="btn {{ $hasPasskeys ? 'btn-light' : 'btn-primary' }} verify-btn"><i class="fas fa-check" aria-hidden="true"></i> Confirm</button>
            </form>
            <form method="post" action="{{ route('two-factor.send', $query) }}" class="verify-row" style="margin-top:14px;justify-content:center">
                @csrf
                <button type="submit" class="verify-link">Send a new code</button>
            </form>
        @else
            <form method="post" action="{{ route('two-factor.send', $query) }}" class="verify-form">
                @csrf
                <button type="submit" class="btn {{ $hasPasskeys ? 'btn-light' : 'btn-primary' }} verify-btn">
                    <i class="fas {{ $channel === 'sms' ? 'fa-comment-sms' : 'fa-envelope' }}" aria-hidden="true"></i>
                    {{ $channel === 'sms' ? 'Text a code to +'.$destination : 'Email a code to '.$destination }}
                </button>
            </form>
        @endif

        <p class="verify-note">
            @if(! $hasPasskeys)
                Tip: after signing in, add a passkey in Security settings to confirm with your fingerprint or face next time.
            @endif
        </p>

        <form method="post" action="{{ route('logout') }}" style="text-align:center;margin-top:6px">
            @csrf
            <button type="submit" class="verify-link">Sign out</button>
        </form>
    </div>
</section>

@if($hasPasskeys)
    @include('partials.passkeys-js')
@endif
@endsection
