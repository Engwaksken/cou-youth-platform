@extends(\App\Support\PortalLayout::layout())
@section('title', 'Your ticket: '.$event->title)
@section(\App\Support\PortalLayout::section())
@php
    $attended = $registration->hasAttended();
    $cancelled = $registration->status === 'cancelled';
@endphp
<div class="tk-wrap">
    <article class="tk {{ $attended ? 'is-used' : '' }} {{ $cancelled ? 'is-cancelled' : '' }}">
        <header class="tk-head">
            <span class="tk-kicker"><i class="fas fa-ticket" aria-hidden="true"></i> Event ticket</span>
            <h1>{{ $event->title }}</h1>
            <p class="tk-when"><i class="far fa-calendar" aria-hidden="true"></i> {{ $event->starts_at?->format('l j F Y, g:i A') ?? 'Date to be confirmed' }}</p>
            @if($event->venue)<p class="tk-where"><i class="fas fa-location-dot" aria-hidden="true"></i> {{ $event->venue }}</p>@endif
        </header>

        <div class="tk-body">
            <div class="tk-qr" aria-label="Ticket QR code">{!! \App\Support\QrCode::svg($registration->checkInUrl(), 260) !!}</div>
            <div class="tk-code" aria-label="Ticket code">{{ $registration->formattedTicketCode() }}</div>
            <p class="tk-name">{{ $registration->name }}</p>

            @if($cancelled)
                <p class="tk-status tk-status-bad"><i class="fas fa-ban" aria-hidden="true"></i> This registration was cancelled</p>
            @elseif($attended)
                <p class="tk-status tk-status-good"><i class="fas fa-circle-check" aria-hidden="true"></i> Checked in {{ $registration->attended_at?->format('j M Y, g:i A') }}</p>
            @else
                <p class="tk-status"><i class="fas fa-circle-info" aria-hidden="true"></i> Show this QR code at the entrance to check in</p>
            @endif

            @if($registration->payment_status === 'pending')
                <p class="tk-fee"><i class="fas fa-wallet" aria-hidden="true"></i> Event fee: {{ $event->currency ?: 'UGX' }} {{ number_format((float) $event->fee) }} (not yet paid)</p>
            @endif
        </div>

        <footer class="tk-foot">
            @if($hasMedia)
                <a class="btn btn-primary" href="{{ $galleryUrl }}"><i class="fas fa-images" aria-hidden="true"></i> Event photos &amp; videos</a>
            @endif
            <a class="btn" href="{{ route('public.events.show', $event) }}"><i class="fas fa-circle-info" aria-hidden="true"></i> Event details</a>
            <button type="button" class="btn" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> Print</button>
        </footer>
    </article>
    <p class="tk-tip muted">Tip: take a screenshot of this ticket so you have it even without internet.</p>
</div>
<style>
.tk-wrap{max-width:440px;margin:8px auto 24px}
.tk{background:var(--surface,#fff);border:1px solid var(--border);border-radius:22px;overflow:hidden;box-shadow:0 24px 60px rgba(29,21,48,.12)}
.tk-head{padding:22px 24px 20px;background:linear-gradient(135deg,var(--primary),var(--primary-2,var(--primary)));color:#fff}
.tk-kicker{display:inline-flex;gap:8px;align-items:center;font-size:.75rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;opacity:.85}
.tk-head h1{color:#fff;margin:8px 0 10px;font-size:1.5rem;line-height:1.2}
.tk-head p{margin:4px 0 0;display:flex;gap:8px;align-items:baseline;color:rgba(255,255,255,.9);font-size:.95rem}
.tk-body{position:relative;padding:26px 24px 20px;text-align:center;border-top:2px dashed var(--border)}
.tk-body::before,.tk-body::after{content:'';position:absolute;top:-13px;width:24px;height:24px;border-radius:50%;background:var(--bg,#f7f5fb)}
.tk-body::before{left:-12px}.tk-body::after{right:-12px}
.tk-qr{display:inline-block;padding:10px;background:#fff;border:1px solid var(--border);border-radius:16px}
.tk-qr svg{display:block;width:220px;height:220px}
.tk-code{margin-top:12px;font:800 1.5rem/1 ui-monospace,'SFMono-Regular',Menlo,Consolas,monospace;letter-spacing:.18em}
.tk-name{margin:10px 0 0;font-weight:800;font-size:1.1rem}
.tk-status{display:inline-flex;gap:8px;align-items:center;margin:14px 0 0;padding:8px 14px;border-radius:999px;background:#f2f4f7;color:#344054;font-size:.88rem;font-weight:700}
.tk-status-good{background:#dcfce7;color:#166534}
.tk-status-bad{background:#fee4e2;color:#b42318}
.tk-fee{margin:12px 0 0;color:#b54708;font-weight:700;font-size:.9rem}
.tk.is-used .tk-qr,.tk.is-cancelled .tk-qr{opacity:.35}
.tk-foot{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;padding:0 24px 24px}
.tk-tip{text-align:center;font-size:.85rem;margin-top:14px}
@media print{.tk-foot,.tk-tip{display:none}.tk{box-shadow:none}}
</style>
@endsection
