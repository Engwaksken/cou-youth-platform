@extends('admin.layout')
@section('title', 'My signature')
@section('content')
<div class="page-head">
    <div>
        <h1><i class="fas fa-signature" aria-hidden="true"></i> My signature</h1>
        <p>Your signature is printed on the certificates you are asked to sign.</p>
    </div>
    <div class="actions"><a class="btn btn-light" href="{{ route('admin.profile.show') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> My profile</a></div>
</div>

@unless($ready)
    <div class="card"><p class="muted">Signatures are not set up yet. Ask your system administrator to run the latest database update (php artisan migrate).</p></div>
@else
<div class="sig-grid">
    <section class="card">
        <h2 class="sig-title">Where it is used</h2>
        @forelse($assignments as $assignment)
            <p class="sig-assignment"><i class="fas fa-award" aria-hidden="true"></i> {{ $assignment['label'] }} certificates, {{ $assignment['slot'] === 1 ? 'first' : 'second' }} signature line</p>
        @empty
            <p class="muted">You have not been asked to sign any certificates yet. You can still add your signature now, ready for when you are.</p>
        @endforelse

        <h2 class="sig-title">Current signature</h2>
        @if($hasSignature)
            <img class="sig-current" src="{{ route('admin.profile.signature.image') }}?v={{ md5((string) $user->signature_path) }}" alt="Your saved signature">
            <form method="post" action="{{ route('admin.profile.signature.destroy') }}" class="sig-remove">@csrf @method('DELETE')
                <button class="btn btn-light" type="submit"><i class="fas fa-trash" aria-hidden="true"></i> Remove my signature</button>
            </form>
        @else
            <p class="muted">No signature yet. Certificates show your name on the line without a signature.</p>
        @endif
    </section>

    <section class="card">
        <h2 class="sig-title">{{ $hasSignature ? 'Replace your signature' : 'Add your signature' }}</h2>
        <form method="post" action="{{ route('admin.profile.signature.update') }}" enctype="multipart/form-data" data-signature-form>
            @csrf @method('PUT')
            <x-admin.form-tabs prefix="signature" :tabs="['draw' => 'Draw it', 'upload' => 'Upload an image']">
                <x-admin.form-tab name="draw">
                    <p class="muted sig-help">Sign in the box with your mouse, finger or stylus.</p>
                    <div class="sig-pad-wrap"><canvas class="sig-pad" width="900" height="300" data-signature-pad aria-label="Signature drawing area"></canvas><span class="sig-pad-line" aria-hidden="true"></span></div>
                    <button type="button" class="btn btn-light sig-clear" data-signature-clear><i class="fas fa-eraser" aria-hidden="true"></i> Clear</button>
                    <input type="hidden" name="drawn_signature" data-signature-output>
                </x-admin.form-tab>
                <x-admin.form-tab name="upload">
                    <label class="sig-file">Signature image<input type="file" data-no-compress name="signature" accept="image/png,image/jpeg"><small>Sign on white paper, take a clear photo or scan, and crop it close to the signature. A PNG with a clear background looks best.</small></label>
                </x-admin.form-tab>
            </x-admin.form-tabs>
            <label class="checkbox sig-confirm"><input type="checkbox" name="confirm" value="1" required> This is my own signature, and I agree to it being printed on certificates I am asked to sign.</label>
            <div class="modal-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Save signature</button></div>
        </form>
    </section>
</div>
@endunless

<style>
.sig-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.4fr);gap:18px;align-items:start}
.sig-title{margin:0 0 10px;font-size:1.05rem}.sig-title+p{margin-top:0}
.card .sig-title:not(:first-child){margin-top:18px}
.sig-assignment{margin:0 0 6px;font-weight:600}.sig-assignment i{color:var(--primary)}
.sig-current{display:block;max-width:100%;max-height:110px;object-fit:contain;background:#fff;border:1px dashed #d0d5dd;border-radius:10px;padding:8px}
.sig-remove{margin-top:10px}
.sig-help{margin:0 0 8px}
.sig-pad-wrap{position:relative;border:1px solid #d0d5dd;border-radius:12px;background:#fff;overflow:hidden}
.sig-pad{display:block;width:100%;height:auto;aspect-ratio:3/1;touch-action:none;cursor:crosshair}
.sig-pad-line{position:absolute;left:8%;right:8%;bottom:22%;border-top:1px dashed #c5cad3;pointer-events:none}
.sig-clear{margin-top:8px}
.sig-file{display:grid;gap:6px;font-weight:700}.sig-file small{font-weight:500;color:#667085}
.sig-confirm{margin-top:14px;display:flex;gap:8px;align-items:flex-start;font-weight:600}
@media(max-width:900px){.sig-grid{grid-template-columns:1fr}}
</style>
<script>
(function () {
    var form = document.querySelector('[data-signature-form]');
    var canvas = document.querySelector('[data-signature-pad]');
    if (!form || !canvas) return;
    var ctx = canvas.getContext('2d');
    var output = form.querySelector('[data-signature-output]');
    var drawing = false, drawn = false, last = null;
    ctx.lineWidth = 4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111827';

    function point(e) {
        var r = canvas.getBoundingClientRect();
        return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
    }
    canvas.addEventListener('pointerdown', function (e) { drawing = true; last = point(e); canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
    canvas.addEventListener('pointermove', function (e) {
        if (!drawing) return;
        var p = point(e);
        ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
        last = p; drawn = true;
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) { canvas.addEventListener(t, function () { drawing = false; }); });
    form.querySelector('[data-signature-clear]').addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); drawn = false; output.value = ''; });

    form.addEventListener('submit', function () {
        var file = form.querySelector('input[type=file]');
        // An uploaded image wins; otherwise send the drawing, trimmed to the ink with a clear background.
        output.value = (!file || !file.files.length) && drawn ? trimmed() : '';
    });

    function trimmed() {
        var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        var minX = canvas.width, minY = canvas.height, maxX = -1, maxY = -1;
        for (var y = 0; y < canvas.height; y++) for (var x = 0; x < canvas.width; x++) {
            if (data[(y * canvas.width + x) * 4 + 3] > 0) { if (x < minX) minX = x; if (x > maxX) maxX = x; if (y < minY) minY = y; if (y > maxY) maxY = y; }
        }
        if (maxX < 0) return '';
        var pad = 12, w = Math.max(120, maxX - minX + pad * 2), h = Math.max(40, maxY - minY + pad * 2);
        var out = document.createElement('canvas'); out.width = w; out.height = h;
        out.getContext('2d').drawImage(canvas, minX - pad, minY - pad, w, h, 0, 0, w, h);
        return out.toDataURL('image/png');
    }
})();
</script>
@endsection
