@extends(\App\Support\PortalLayout::layout())
@section('title', $event->title)
@section(\App\Support\PortalLayout::section())
@php $state = $event->registrationState(); $existingRegistration = $existingRegistration ?? null; @endphp
<nav class="detail-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('public.events') }}"><i class="fas fa-arrow-left"></i> Back to Events</a></nav>

<section class="detail-layout">
    <article class="detail-main">
        @if(!empty($event->poster_path))
            <img class="detail-hero-image" src="{{ asset('storage/'.$event->poster_path) }}" alt="{{ $event->title }}">
        @endif

        <div class="detail-heading">
            <div class="detail-badges">
                @if($event->isMission())<span class="badge badge-mission"><i class="fas fa-hands-praying" aria-hidden="true"></i> Mission opportunity</span>@else<span class="badge">{{ ucwords(str_replace('_',' ',$event->category ?: 'Youth Event')) }}</span>@endif
                <span class="badge reg-state reg-{{ $state }}">{{ $event->registrationStateLabel() }}</span>
            </div>
            <h1>{{ $event->title }}</h1>
            @if(!empty($event->theme))<p class="detail-lead">{{ $event->theme }}</p>@endif
        </div>

        @if(!empty($event->description))
        <section class="card detail-section">
            <h2>About this event</h2>
            <div class="prose">{!! nl2br(e($event->description)) !!}</div>
        </section>
        @endif

        <section class="card detail-section">
            <h2>Event information</h2>
            <div class="info-grid">
                <div class="info-item"><span class="info-icon"><i class="fas fa-calendar-days"></i></span><div><small>Date & time</small><strong>{{ optional($event->starts_at)->format('D, d M Y, H:i') ?: 'To be confirmed' }}</strong>@if($event->ends_at)<span>Until {{ optional($event->ends_at)->format('d M Y, H:i') }}</span>@endif</div></div>
                <div class="info-item"><span class="info-icon"><i class="fas fa-location-dot"></i></span><div><small>Venue</small><strong>{{ $event->venue ?: 'To be confirmed' }}</strong></div></div>
                @if(!empty($event->speaker))<div class="info-item"><span class="info-icon"><i class="fas fa-microphone"></i></span><div><small>Speaker</small><strong>{{ $event->speaker }}</strong></div></div>@endif
                @if(!empty($event->organizer))<div class="info-item"><span class="info-icon"><i class="fas fa-people-group"></i></span><div><small>Organiser</small><strong>{{ $event->organizer }}</strong></div></div>@endif
                @if($event->fee !== null)<div class="info-item"><span class="info-icon"><i class="fas fa-wallet"></i></span><div><small>Fee</small><strong>{{ (float)$event->fee > 0 ? ($event->currency.' '.number_format((float)$event->fee,0)) : 'Free' }}</strong></div></div>@endif
                @if(!empty($event->capacity))<div class="info-item"><span class="info-icon"><i class="fas fa-users"></i></span><div><small>Capacity</small><strong>{{ number_format((int)$event->capacity) }} participants</strong>@if($state === 'open')<span>{{ $event->spotsLeft() }} {{ \Illuminate\Support\Str::plural('place', $event->spotsLeft()) }} left</span>@endif</div></div>@endif
                @if($event->registration_required && $event->registration_deadline)<div class="info-item"><span class="info-icon"><i class="fas fa-hourglass-half"></i></span><div><small>Registration deadline</small><strong>{{ $event->registration_deadline->format('D, d M Y, H:i') }}</strong></div></div>@endif
                @if($event->organisationUnit)<div class="info-item"><span class="info-icon"><i class="fas fa-church"></i></span><div><small>Hosted by</small><strong>{{ $event->organisationUnit->name }}</strong></div></div>@endif
            </div>
        </section>

        @if(!empty($event->directions))
        <section class="card detail-section">
            <h2>Getting there</h2>
            <div class="prose">{!! nl2br(e($event->directions)) !!}</div>
        </section>
        @endif

        @if(!empty($event->contact_name) || !empty($event->contact_phone) || !empty($event->contact_email))
        <section class="card detail-section">
            <h2>Questions? Contact</h2>
            <div class="info-grid">
                @if(!empty($event->contact_name))<div class="info-item"><span class="info-icon"><i class="fas fa-user"></i></span><div><small>Contact person</small><strong>{{ $event->contact_name }}</strong></div></div>@endif
                @if(!empty($event->contact_phone))<div class="info-item"><span class="info-icon"><i class="fas fa-phone"></i></span><div><small>Phone</small><strong><a href="tel:{{ preg_replace('/[^0-9+]/', '', $event->contact_phone) }}">{{ $event->contact_phone }}</a></strong></div></div>@endif
                @if(!empty($event->contact_email))<div class="info-item"><span class="info-icon"><i class="fas fa-envelope"></i></span><div><small>Email</small><strong>@auth<a href="{{ route('youth.messages.compose', ['to' => 'event:'.$event->id, 'subject' => 'Question about '.$event->title]) }}">{{ $event->contact_email }}</a>@else<a href="mailto:{{ $event->contact_email }}">{{ $event->contact_email }}</a>@endauth</strong></div></div>@endif
            </div>
        </section>
        @endif
    </article>

    <aside class="detail-sidebar">
        <div class="card action-card">
            <span class="action-icon"><i class="fas fa-calendar-check"></i></span>
            <h2>Join this event</h2>
            @error('event')<p class="reg-alert" role="alert">{{ $message }}</p>@enderror
            @if($existingRegistration)
                <p class="reg-done"><i class="fas fa-circle-check" aria-hidden="true"></i> You're registered for this event.</p>
                <a class="btn btn-wide" href="{{ route('youth.events') }}">View my events</a>
            @elseif($state === 'open')
                @if($event->registration_deadline)<p class="muted">Register by {{ $event->registration_deadline->format('d M Y, H:i') }}.</p>@endif
                @if((float) $event->fee > 0)<p class="muted">Fee: {{ $event->currency }} {{ number_format((float) $event->fee, 0) }}. Payment details follow after you register.</p>@endif
                @auth
                    <form method="POST" action="{{ route('youth.events.register', $event) }}">@csrf<button class="btn btn-primary btn-wide" type="submit"><i class="fas fa-user-check"></i> Register now</button></form>
                    @if(config('cou_auth.require_guardian_consent') && auth()->user()->needsGuardianConsent())<p class="muted small-note">Your parent or guardian needs to confirm consent before you can register.</p>@endif
                @else
                    <a class="btn btn-primary btn-wide" href="{{ $event->registrationUrl() }}"><i class="fas fa-user-check"></i> Register now</a>
                    <p class="muted small-note">Have an account? <a href="{{ route('login') }}">Sign in</a> to keep this event in your list.</p>
                @endauth
            @elseif($state === 'external')
                <p class="muted">Registration is handled by the organiser.</p>
                <a class="btn btn-primary btn-wide" href="{{ $event->registrationUrl() }}" rel="noopener noreferrer"><i class="fas fa-arrow-up-right-from-square"></i> Register with organiser</a>
            @elseif($state === 'not_required')
                <p class="muted">No need to register. Just come along, you're very welcome.</p>
            @else
                <p class="reg-closed-note" role="status"><i class="fas fa-circle-xmark" aria-hidden="true"></i> {{ match($state) {
                    'closed' => 'Registration closed'.($event->registration_deadline ? ' on '.$event->registration_deadline->format('d M Y') : '').'.',
                    'full' => 'This event is full. No more places are available.',
                    'ended' => 'This event has already taken place.',
                    'cancelled' => 'This event has been cancelled.',
                    default => 'Registration is not available for this event.',
                } }}</p>
                <a class="btn btn-wide" href="{{ route('public.events') }}">Find another event</a>
            @endif
        </div>
    </aside>
</section>

@if($relatedEvents->isNotEmpty())
<section class="related-section"><div class="section-head"><div><h2>You may also like</h2></div></div><div class="grid">@foreach($relatedEvents as $related)<a class="card related-card" href="{{ route('public.events.show',$related) }}"><span class="related-icon"><i class="fas fa-calendar-days"></i></span><h3>{{ $related->title }}</h3><p class="muted">{{ optional($related->starts_at)->format('d M Y, H:i') ?: 'Date to be confirmed' }}</p><span class="detail-link">View details <i class="fas fa-arrow-right"></i></span></a>@endforeach</div></section>
@endif

<style>
.detail-breadcrumb{margin-bottom:20px}.detail-breadcrumb a{display:inline-flex;gap:8px;align-items:center;color:var(--primary);font-weight:800}.detail-layout{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(260px,.65fr);gap:24px;align-items:start}.detail-main{min-width:0}.detail-hero-image{width:100%;max-height:460px;object-fit:cover;border-radius:10px;display:block;margin-bottom:22px}.detail-heading{margin-bottom:16px}.detail-heading h1{font-size:clamp(1.6rem,3.6vw,2.3rem);line-height:1.1;margin:8px 0}.detail-lead{font-size:1.1rem;color:var(--muted)}.detail-badges{display:flex;gap:8px;flex-wrap:wrap}.badge-soft{background:#edf4f8;color:var(--primary-2)}.detail-section{margin-bottom:14px}.detail-section h2{margin:0 0 12px;font-size:1.1rem}.prose{color:var(--text);line-height:1.75}.info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.info-item{display:flex;gap:10px;align-items:center;padding:10px 12px;background:var(--surface-soft);border:1px solid var(--border);border-radius:12px}.info-item>div{min-width:0}.info-icon,.action-icon,.related-icon{width:36px;height:36px;min-width:36px;min-height:36px;border-radius:10px;background:var(--primary-soft);color:var(--primary);display:inline-flex;align-items:center;justify-content:center;line-height:1;flex:0 0 36px}.info-icon i,.action-icon i,.related-icon i{display:block;margin:0;line-height:1;font-size:1rem;text-align:center}.info-item small,.info-item span:not(.info-icon){display:block;color:var(--muted)}.info-item strong{display:block;margin:1px 0;color:var(--text);font-size:.95rem}.detail-sidebar{position:sticky;top:92px}.action-card{text-align:center;padding:18px}.action-icon{margin:0 auto 10px;width:42px;height:42px;min-width:42px;min-height:42px;flex-basis:42px}.action-card h2{margin:0 0 6px;font-size:1.1rem}.btn-wide{width:100%;margin-top:10px}.related-section{margin-top:36px}.badge-mission{background:#fff4e5;color:#9a3412}.reg-state{background:#eef2f6;color:#344054}.reg-open{background:#dcfce7;color:#166534}.reg-closed,.reg-full,.reg-ended,.reg-cancelled{background:#fee2e2;color:#991b1b}.reg-alert,.reg-closed-note{background:#fef2f2;color:#991b1b;border:1px solid #fecaca;border-radius:10px;padding:10px;margin:8px 0}.reg-done{background:#ecfdf3;color:#166534;border:1px solid #bbf7d0;border-radius:10px;padding:10px;margin:8px 0;font-weight:700}.small-note{font-size:.85rem;margin-top:8px}.section-head{margin-bottom:14px}.section-kicker{color:var(--primary);font-size:.72rem;font-weight:900;letter-spacing:.12em}.related-card{display:block;color:inherit}.related-icon{margin-bottom:12px}.detail-link{color:var(--primary);font-weight:800}@media(max-width:850px){.detail-layout{grid-template-columns:1fr}.detail-sidebar{position:static}.info-grid{grid-template-columns:1fr}}
</style>
@endsection