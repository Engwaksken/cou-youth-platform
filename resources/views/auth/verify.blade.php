@extends('public.layout')

@section('title', 'Verify your account | COU Youth')

@section('content')
@include('auth.partials.verify-styles')

@php
    $isEmail = $method === 'email';
    $alreadyVerified = $isEmail ? $user->hasVerifiedEmailAddress() : ($user->hasVerifiedPhone() && ! $changingPhone);
@endphp

<section class="verify-page" aria-label="Verify your account">
    <div class="verify-card">
        <div class="verify-icon" aria-hidden="true"><i class="fas {{ $isEmail ? 'fa-envelope-circle-check' : 'fa-mobile-screen-button' }}"></i></div>

        @if($pending)
            <h1>Enter your code</h1>
            <p class="verify-lead">
                @if($isEmail)
                    We emailed a 6-digit code to <strong>{{ $maskedDestination }}</strong>. It expires in 10 minutes. Check your spam folder if you can't see it.
                @else
                    We sent a 6-digit code by SMS to <strong>{{ $maskedDestination }}</strong>. It expires in {{ (int) config('cou_auth.otp.sms_minutes', 5) }} minutes.
                @endif
            </p>
        @elseif($changingPhone)
            <h1>Change your phone</h1>
            <p class="verify-lead">Enter your new mobile number and we will text it a 6-digit code.</p>
        @else
            <h1>Verify your account</h1>
            <p class="verify-lead">Confirm your email address or mobile number so we know each member is a real person. We'll send you a 6-digit code.</p>
        @endif

        @if(count($channels) > 1 && ! $pending && ! $changingPhone)
            <div class="verify-switch" role="group" aria-label="Choose how to verify">
                @foreach(['email' => ['fa-envelope', 'Email'], 'phone' => ['fa-mobile-screen-button', 'Mobile number']] as $channel => [$icon, $label])
                    @if(in_array($channel, $channels, true))
                        <a href="{{ route('verify.show', ['method' => $channel]) }}" class="verify-switch-option {{ $method === $channel ? 'is-active' : '' }}" @if($method === $channel) aria-current="true" @endif>
                            <i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}
                        </a>
                    @endif
                @endforeach
            </div>
        @endif

        @if(session('status'))
            <div class="verify-alert info" role="status"><i class="fas fa-circle-info" aria-hidden="true"></i><span>{{ session('status') }}</span></div>
        @endif
        @if($errors->any())
            <div class="verify-alert error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
        @endif

        @if($pending)
            <form method="post" action="{{ route($isEmail ? 'verify.email.check' : 'verify.phone.check') }}" class="verify-form">
                @csrf
                <label for="code">6-digit code</label>
                <input placeholder="6-digit code" id="code" class="verify-code" type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
                <button type="submit" class="btn btn-primary verify-btn"><i class="fas fa-check" aria-hidden="true"></i> Verify</button>
            </form>

            <div class="verify-row" style="margin-top:16px">
                <form method="post" action="{{ route($isEmail ? 'verify.email.send' : 'verify.phone.send') }}">
                    @csrf
                    @unless($isEmail)<input type="hidden" name="phone" value="{{ $pending['phone'] }}">@endunless
                    <button type="submit" class="verify-link" data-resend-in="{{ $resendIn }}" @disabled($resendIn > 0)>Resend code</button>
                </form>
                <form method="post" action="{{ route('verify.restart') }}">
                    @csrf
                    <input type="hidden" name="method" value="{{ $method }}">
                    <button type="submit" class="verify-link">{{ $isEmail ? 'Start again' : 'Use a different number' }}</button>
                </form>
                @if(count($channels) > 1)
                    <form method="post" action="{{ route('verify.restart') }}">
                        @csrf
                        <input type="hidden" name="method" value="{{ $isEmail ? 'phone' : 'email' }}">
                        <button type="submit" class="verify-link">{{ $isEmail ? 'Use my mobile number instead' : 'Use my email instead' }}</button>
                    </form>
                @endif
            </div>
        @elseif($alreadyVerified)
            <div class="verify-alert info" role="status"><i class="fas fa-circle-check" aria-hidden="true"></i><span>Your {{ $isEmail ? 'email address' : 'mobile number' }} is already verified.</span></div>
            <a class="btn btn-primary verify-btn" href="{{ $user->hasCmsAccess() ? route('admin.dashboard') : route('youth.dashboard') }}">Continue</a>
        @elseif($isEmail)
            <form method="post" action="{{ route('verify.email.send') }}" class="verify-form">
                @csrf
                <label>Email address</label>
                <p class="verify-destination"><i class="fas fa-envelope" aria-hidden="true"></i> {{ $user->email }}</p>
                <button type="submit" class="btn btn-primary verify-btn"><i class="fas fa-paper-plane" aria-hidden="true"></i> Email me a code</button>
            </form>
        @else
            <form method="post" action="{{ route('verify.phone.send') }}" class="verify-form">
                @csrf
                <label for="phone">Mobile number</label>
                <input id="phone" type="tel" name="phone" value="{{ old('phone', $changingPhone ? '' : $user->phone) }}" placeholder="e.g. 0772 123456" autocomplete="tel" required autofocus>
                <button type="submit" class="btn btn-primary verify-btn"><i class="fas fa-paper-plane" aria-hidden="true"></i> Text me a code</button>
            </form>
        @endif

        <p class="verify-note">
            @if($isEmail)
                We only use your email for your account and updates you choose to receive.
            @else
                Standard SMS rates may apply. We never share your number publicly.
            @endif
        </p>

        <form method="post" action="{{ route('logout') }}" style="text-align:center;margin-top:10px">
            @csrf
            <button type="submit" class="verify-link">Sign out</button>
        </form>
    </div>
</section>

<style>
.verify-switch{display:flex;gap:4px;padding:4px;margin:0 0 16px;border-radius:12px;background:var(--paper-2,#f2f4f7)}
.verify-switch-option{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 12px;border-radius:9px;font-weight:700;color:var(--ink-soft,#475467)}
.verify-switch-option:hover{color:var(--ink,#101828)}
.verify-switch-option.is-active{background:#fff;color:var(--ink,#101828);box-shadow:0 1px 3px rgba(16,24,40,.12)}
.verify-destination{margin:4px 0 0;padding:12px 14px;border-radius:12px;background:var(--paper-2,#f2f4f7);font-weight:700;overflow-wrap:anywhere}
</style>

<script>
    document.querySelectorAll('[data-resend-in]').forEach((button) => {
        let left = parseInt(button.dataset.resendIn, 10) || 0;
        const label = button.textContent;
        const tick = () => {
            if (left <= 0) { button.disabled = false; button.textContent = label; return; }
            button.textContent = label + ' (' + left + 's)';
            left -= 1;
            setTimeout(tick, 1000);
        };
        tick();
    });
</script>
@endsection
