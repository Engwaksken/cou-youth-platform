@extends('public.layout')

@section('title', 'Verify your phone | COU Youth')

@section('content')
@include('auth.partials.verify-styles')

<section class="verify-page" aria-label="Verify your phone">
    <div class="verify-card">
        <div class="verify-icon" aria-hidden="true"><i class="fas fa-mobile-screen-button"></i></div>

        @if($pending)
            <h1>Enter your code</h1>
            <p class="verify-lead">We sent a 6-digit code by SMS to <strong>+{{ $maskedPending }}</strong>. It expires in {{ (int) config('cou_auth.otp.sms_minutes', 5) }} minutes.</p>
        @else
            <h1>{{ $changing ? 'Change your phone' : 'Verify your phone' }}</h1>
            <p class="verify-lead">Every account on the Youth Platform is linked to a mobile number, so we know each member is a real person. We will text you a 6-digit code.</p>
        @endif

        @if(session('status'))
            <div class="verify-alert info" role="status"><i class="fas fa-circle-info" aria-hidden="true"></i><span>{{ session('status') }}</span></div>
        @endif
        @if($errors->any())
            <div class="verify-alert error" role="alert"><i class="fas fa-circle-exclamation" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>
        @endif

        @if($pending)
            <form method="post" action="{{ route('phone.verify.check') }}" class="verify-form">
                @csrf
                <label for="code">6-digit code</label>
                <input id="code" class="verify-code" type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
                <button type="submit" class="btn btn-primary verify-btn"><i class="fas fa-check" aria-hidden="true"></i> Verify</button>
            </form>

            <div class="verify-row" style="margin-top:16px">
                <form method="post" action="{{ route('phone.verify.send') }}">
                    @csrf
                    <input type="hidden" name="phone" value="{{ $pending }}">
                    <button type="submit" class="verify-link" data-resend-in="{{ $resendIn }}" @disabled($resendIn > 0)>Resend code</button>
                </form>
                <form method="post" action="{{ route('phone.verify.restart') }}">
                    @csrf
                    <button type="submit" class="verify-link">Use a different number</button>
                </form>
            </div>
        @else
            <form method="post" action="{{ route('phone.verify.send') }}" class="verify-form">
                @csrf
                <label for="phone">Mobile number</label>
                <input id="phone" type="tel" name="phone" value="{{ old('phone', $changing ? '' : $user->phone) }}" placeholder="e.g. 0772 123456" autocomplete="tel" required autofocus>
                <button type="submit" class="btn btn-primary verify-btn"><i class="fas fa-paper-plane" aria-hidden="true"></i> Send code</button>
            </form>
        @endif

        <p class="verify-note">Standard SMS rates may apply. We never share your number publicly.</p>

        <form method="post" action="{{ route('logout') }}" style="text-align:center;margin-top:10px">
            @csrf
            <button type="submit" class="verify-link">Sign out</button>
        </form>
    </div>
</section>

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
