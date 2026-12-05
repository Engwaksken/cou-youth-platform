@extends('admin.layout')
@section('title', 'Check-in: '.$event->title)
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-qrcode"></i> Check-in</h1>
        <p>{{ $event->title }} · {{ $event->starts_at?->format('D j M Y, g:i A') }}@if($event->venue) · {{ $event->venue }}@endif</p>
    </div>
    <a class="btn btn-light" href="{{ route('admin.events.index') }}"><i class="fas fa-arrow-left"></i> Events</a>
</div>

<div class="ci-grid">
    <div class="card ci-scan">
        @include('admin.events._check-in-flash')

        <div class="ci-camera" data-ci-camera hidden>
            <video playsinline muted></video>
            <span class="ci-frame" aria-hidden="true"></span>
        </div>
        <button type="button" class="btn btn-primary ci-scan-btn" data-ci-start><i class="fas fa-camera"></i> Scan ticket QR</button>
        <p class="ci-hint muted" data-ci-hint>Or scan the ticket with your phone's camera app: it opens the check-in page for that ticket.</p>

        <form method="post" action="{{ route('admin.events.check-in.lookup', $event) }}" class="ci-form" data-ci-form>
            @csrf
            <label for="ci-code">Ticket code</label>
            <div class="ci-row">
                <input id="ci-code" name="code" placeholder="e.g. K7QH-9XM2" autocomplete="off" autocapitalize="characters" spellcheck="false" required autofocus>
                <button class="btn btn-primary"><i class="fas fa-user-check"></i> Check in</button>
            </div>
        </form>
    </div>

    <div class="card ci-side">
        <div class="ci-count"><strong>{{ $checkedIn }}</strong><span>of {{ $registered }} checked in</span></div>
        <div class="ci-bar"><i style="width:{{ $registered ? round($checkedIn / $registered * 100) : 0 }}%"></i></div>
        <h3>Recent check-ins</h3>
        <ul class="ci-recent">
            @forelse($recent as $r)
                <li><span>{{ $r->name }}</span><small>{{ $r->attended_at?->format('g:i A') }}</small></li>
            @empty
                <li class="muted">Nobody checked in yet.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
@push('styles')
@include('admin.events._check-in-styles')
@endpush
@push('scripts')
<script>
(function () {
    var start = document.querySelector('[data-ci-start]');
    var box = document.querySelector('[data-ci-camera]');
    var hint = document.querySelector('[data-ci-hint]');
    var form = document.querySelector('[data-ci-form]');
    if (!start || !box || !form) return;
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
        start.hidden = true; // e.g. iPhone Safari: the phone camera app works instead
        return;
    }
    start.addEventListener('click', async function () {
        try {
            var detector = new BarcodeDetector({ formats: ['qr_code'] });
            var stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            var video = box.querySelector('video');
            video.srcObject = stream; await video.play();
            box.hidden = false; start.hidden = true; hint.textContent = 'Point the camera at the ticket QR code.';
            var tick = async function () {
                var codes = await detector.detect(video).catch(function () { return []; });
                if (codes.length) {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    form.querySelector('[name=code]').value = codes[0].rawValue;
                    form.submit();
                    return;
                }
                requestAnimationFrame(tick);
            };
            tick();
        } catch (e) {
            hint.textContent = 'Could not open the camera. Allow camera access, or type the ticket code below.';
        }
    });
})();
</script>
@endpush
