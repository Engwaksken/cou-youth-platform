@extends('public.layout')
@section('title', 'Register: '.$event->title.' | COU Youth')
@section('content')
@php $state = $state ?? $event->registrationState(); $existingRegistration = $existingRegistration ?? null; @endphp
<nav class="detail-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('public.events.show', $event) }}"><i class="fas fa-arrow-left"></i> Event details</a></nav>

<section class="card register-card">
    <div class="register-head">
        @if($event->isMission())<span class="badge badge-mission"><i class="fas fa-hands-praying" aria-hidden="true"></i> Mission opportunity</span>@endif
        <span class="badge reg-state reg-{{ $state }}">{{ $event->registrationStateLabel() }}</span>
        <h1>{{ $event->title }}</h1>
        <p class="muted"><i class="fas fa-calendar"></i> {{ optional($event->starts_at)->format('D, d M Y, H:i') ?: 'Date to be confirmed' }}
            &middot; <i class="fas fa-location-dot"></i> {{ $event->venue ?: 'Venue to be confirmed' }}</p>
        @if($event->registration_deadline)<p class="muted"><i class="fas fa-hourglass-half"></i> Registration closes {{ $event->registration_deadline->format('D, d M Y, H:i') }}</p>@endif
    </div>

    @if($errors->any())
        <div class="reg-alert" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if($existingRegistration)
        <p class="reg-done" role="status"><i class="fas fa-circle-check" aria-hidden="true"></i> You're registered for this event.</p>
        <a class="btn" href="{{ route('youth.events') }}">View my events</a>
    @elseif($state === 'open')
        @if((float) $event->fee > 0)<p class="muted">Fee: {{ $event->currency }} {{ number_format((float) $event->fee, 0) }}. The organisers will share payment details after you register.</p>@endif
        @if($event->spotsLeft() !== null)<p class="muted">{{ $event->spotsLeft() }} {{ \Illuminate\Support\Str::plural('place', $event->spotsLeft()) }} left.</p>@endif

        @auth
            {{-- Members register through their account, which applies phone verification and guardian consent. --}}
            <form method="POST" action="{{ route('youth.events.register', $event) }}">
                @csrf
                <p>You're signed in as <strong>{{ auth()->user()->name }}</strong>.</p>
                <button class="btn btn-primary" type="submit"><i class="fas fa-user-check"></i> Register</button>
            </form>
        @else
            <form method="POST" action="{{ route('public.event.register.store', $event->qr_token) }}" class="register-form">
                @csrf
                <label>Full name<input name="name" required maxlength="160" autocomplete="name" placeholder="Your full name" value="{{ old('name') }}"></label>
                <label>Phone<input name="phone" maxlength="40" autocomplete="tel" inputmode="tel" placeholder="e.g. 0770000000" value="{{ old('phone') }}"></label>
                <label>Email<input name="email" type="email" maxlength="200" autocomplete="email" placeholder="you@example.com" value="{{ old('email') }}"></label>
                <button class="btn btn-primary" type="submit"><i class="fas fa-user-check"></i> Register</button>
                <p class="muted small-note">Have an account? <a href="{{ route('login') }}">Sign in</a> to register with it instead.</p>
            </form>
        @endauth
    @else
        <p class="reg-closed-note" role="status"><i class="fas fa-circle-xmark" aria-hidden="true"></i> {{ match($state) {
            'closed' => 'Registration for this event has closed.',
            'full' => 'This event has reached capacity. No more places are available.',
            'ended' => 'This event has already taken place.',
            default => 'Registration is not available for this event.',
        } }}</p>
        <a class="btn" href="{{ route('public.events') }}">Find another event</a>
    @endif
</section>

<style>
.detail-breadcrumb{margin-bottom:20px}.detail-breadcrumb a{display:inline-flex;gap:8px;align-items:center;color:var(--primary);font-weight:800}
.register-card{max-width:600px;margin:0 auto;padding:24px}.register-head h1{font-size:clamp(1.4rem,3vw,2rem);margin:10px 0 6px}.register-head p{margin:4px 0}
.register-form{display:grid;gap:12px;margin-top:16px}.register-form label{display:grid;gap:6px;font-weight:700}.register-form input{width:100%}
.badge-mission{background:#fff4e5;color:#9a3412}.reg-state{background:#eef2f6;color:#344054}.reg-open{background:#dcfce7;color:#166534}.reg-closed,.reg-full,.reg-ended,.reg-cancelled{background:#fee2e2;color:#991b1b}
.reg-alert,.reg-closed-note{background:#fef2f2;color:#991b1b;border:1px solid #fecaca;border-radius:10px;padding:10px 12px;margin:14px 0}.reg-alert ul{margin:0;padding-left:18px}
.reg-done{background:#ecfdf3;color:#166534;border:1px solid #bbf7d0;border-radius:10px;padding:10px 12px;margin:14px 0;font-weight:700}.small-note{font-size:.85rem}
</style>
@endsection
