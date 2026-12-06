@extends('admin.layout')
@section('title', 'Certificate Templates')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-award"></i> Certificate Templates</h1><p>Set the wording, signatures and colours printed on certificates. Changes apply to new and already issued certificates.</p></div></div>

<div class="tabs ct-tabs" role="tablist">
    <a class="tab @if($showDesigns) active @endif" href="{{ route('admin.certificate-templates.index', ['type' => 'designs']) }}" role="tab" aria-selected="{{ $showDesigns ? 'true' : 'false' }}"><i class="fas fa-image"></i> Uploaded designs <span class="tab-count">{{ number_format($designCount) }}</span></a>
    @foreach($types as $key => $label)
        @php($current = ! $showDesigns && $type === $key)
        <a class="tab @if($current) active @endif" href="{{ route('admin.certificate-templates.index', ['type' => $key]) }}" role="tab" aria-selected="{{ $current ? 'true' : 'false' }}">
            <i class="fas {{ ['course' => 'fa-book-bible', 'event' => 'fa-calendar-check', 'leadership' => 'fa-graduation-cap'][$key] }}"></i> {{ $label }} <span class="tab-count">{{ number_format($counts[$key] ?? 0) }}</span>
        </a>
    @endforeach
</div>

@if(! $showDesigns)
@php($t = $templates[$type])
@foreach($waiting as $wait)
    <div class="alert ct-waiting"><i class="fas fa-hourglass-half"></i> Waiting for {{ $wait['user']->name }} to add their signature for the {{ $wait['slot'] === 1 ? 'first' : 'second' }} signature line. Until then, {{ $t["signatory_{$wait['slot']}_signature"] ? 'the uploaded signature image is used' : 'the line shows their name without a signature' }}.</div>
@endforeach
@php($activeDesign = $designs->firstWhere('is_active', true))
@if($activeDesign)
    <div class="alert ct-design-note"><i class="fas fa-image"></i> These certificates use the uploaded design "{{ $activeDesign->name }}". The wording and signatures below are printed over it. <a href="{{ route('admin.certificate-templates.index', ['type' => 'designs']) }}#designs-{{ $type }}">Manage designs</a></div>
@endif
<div class="ct-grid">
    <form method="post" action="{{ route('admin.certificate-templates.update', $type) }}" class="card ct-form" id="ct-form" enctype="multipart/form-data">
        @csrf @method('PUT')
        <h2>{{ $types[$type] }} certificate</h2>
        <p class="muted ct-where">
            @switch($type)
                @case('course') Issued automatically when a member finishes a course (and passes its final exam, if it has one). @break
                @case('event') Issued from <a href="{{ route('admin.events.index') }}">Events</a>: open an event and choose <em>Issue certificates</em> for everyone marked as attended. @break
                @default Issued when a leader signs off a member in the <a href="{{ route('admin.academy.index') }}">Leadership Academy</a>.
            @endswitch
        </p>

        <x-admin.form-tabs prefix="ct-{{ $type }}" :tabs="['words' => 'Wording', 'sign' => 'Signatures', 'look' => 'Look']">
            <x-admin.form-tab name="words">
                <div class="form-grid">
                    <label class="span-2">Heading<input name="heading" value="{{ old('heading', $t['heading']) }}" maxlength="80" required placeholder="e.g. Certificate of Completion"></label>
                    <label class="span-2">Organisation line<input name="organisation" value="{{ old('organisation', $t['organisation']) }}" maxlength="140" placeholder="e.g. Church of Uganda Youth Ministry"></label>
                    <label>Before the name<input name="intro" value="{{ old('intro', $t['intro']) }}" maxlength="120" placeholder="e.g. This certifies that"></label>
                    <label>After the name<input name="achievement" value="{{ old('achievement', $t['achievement']) }}" maxlength="140" placeholder="e.g. has successfully completed the course"></label>
                    <label class="span-2">Message (optional)<textarea name="message" rows="3" maxlength="400" placeholder="e.g. Well done, {name}. 2 Timothy 2:15">{{ old('message', $t['message']) }}</textarea><small>Shown under the {{ $type === 'event' ? 'event' : ($type === 'leadership' ? 'track' : 'course') }} name.</small></label>
                    <label class="span-2">Footer (optional)<input name="footer" value="{{ old('footer', $t['footer']) }}" maxlength="200" placeholder="e.g. Verify this certificate with the youth office, quoting {number}"></label>
                </div>
                <div class="ct-placeholders"><strong>You can use:</strong> @foreach($placeholders as $code => $label)<code title="{{ $label }}">{{ $code }}</code> {{ $label }}@if(! $loop->last) · @endif @endforeach</div>
            </x-admin.form-tab>
            <x-admin.form-tab name="sign">
                @foreach([1 => 'First', 2 => 'Second'] as $slot => $ordinal)
                    @php($assigned = $signers->firstWhere('id', (int) old("signatory_{$slot}_user_id", $t["signatory_{$slot}_user_id"])))
                    <fieldset class="ct-signer">
                        <legend>{{ $ordinal }} signature</legend>
                        <div class="form-grid">
                            @if($ready)
                                <label class="span-2">Person asked to sign
                                    <select name="signatory_{{ $slot }}_user_id">
                                        <option value="">Nobody: type a name and upload a signature below</option>
                                        @foreach($signers as $signer)
                                            <option value="{{ $signer->id }}" @selected((int) old("signatory_{$slot}_user_id", $t["signatory_{$slot}_user_id"]) === (int) $signer->id)>{{ $signer->name }}{{ $signer->signature_path ? ' · has a signature' : '' }}</option>
                                        @endforeach
                                    </select>
                                    <small>They get an email asking them to add their own signature under My profile. Their name is used if the name below is empty.</small>
                                </label>
                                @if($assigned)
                                    <p class="span-2 ct-signer-status {{ $assigned->signature_path ? 'is-done' : 'is-waiting' }}">
                                        <i class="fas {{ $assigned->signature_path ? 'fa-circle-check' : 'fa-hourglass-half' }}"></i>
                                        {{ $assigned->signature_path ? $assigned->name.' has added their signature, so it is used on this line.' : 'Waiting for '.$assigned->name.' to add their signature.' }}
                                    </p>
                                @endif
                            @endif
                            <label>Name<input name="signatory_{{ $slot }}_name" value="{{ old("signatory_{$slot}_name", $t["signatory_{$slot}_name"]) }}" maxlength="100" placeholder="{{ $slot === 1 ? ($type === 'course' ? 'e.g. Rev. Canon John Mukasa' : 'Left blank: the leader who signed off / issued') : 'e.g. The Most Rev. Archbishop' }}"></label>
                            <label>Title<input name="signatory_{{ $slot }}_title" value="{{ old("signatory_{$slot}_title", $t["signatory_{$slot}_title"]) }}" maxlength="100" placeholder="{{ $slot === 1 ? 'e.g. Provincial Youth Coordinator' : 'e.g. Archbishop of the Church of Uganda' }}"></label>
                            @if($ready)
                                <div class="span-2 ct-sig-upload">
                                    @if($t["signatory_{$slot}_signature"])
                                        <img src="{{ route('admin.certificate-templates.signature', [$type, $slot]) }}?v={{ md5($t["signatory_{$slot}_signature"]) }}" alt="Uploaded signature" class="ct-sig-thumb">
                                    @endif
                                    <label>{{ $t["signatory_{$slot}_signature"] ? 'Replace signature image' : 'Signature image' }}<input type="file" data-no-compress name="signature_{{ $slot }}" accept="image/png,image/jpeg"><small>A PNG with a clear background looks best. Used when nobody is asked to sign, or until they add their own.</small></label>
                                    @if($t["signatory_{$slot}_signature"])
                                        <label class="checkbox"><input type="checkbox" name="remove_signature_{{ $slot }}" value="1"> Remove this signature image</label>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </fieldset>
                @endforeach
                <p class="muted ct-note">Without a second signature, the date issued is shown in its place.</p>
            </x-admin.form-tab>
            <x-admin.form-tab name="look">
                <div class="form-grid">
                    <label>Main colour<span class="ct-color"><input type="color" name="accent_color" value="{{ old('accent_color', $t['accent_color']) }}"><code>{{ old('accent_color', $t['accent_color']) }}</code></span><small>Heading and outer border.</small></label>
                    <label>Border colour<span class="ct-color"><input type="color" name="border_color" value="{{ old('border_color', $t['border_color']) }}"><code>{{ old('border_color', $t['border_color']) }}</code></span><small>Inner line and seal.</small></label>
                    <label class="checkbox span-2"><input type="hidden" name="show_logo" value="0"><input type="checkbox" name="show_logo" value="1" @checked(old('show_logo', $t['show_logo']))> Show the logos: Church of Uganda on the left, COU Youth on the right (set under Settings)</label>
                </div>
            </x-admin.form-tab>
        </x-admin.form-tabs>

        <div class="modal-actions ct-actions">
            <button type="submit" class="btn btn-light" name="reset" value="1" formnovalidate><i class="fas fa-rotate-left"></i> Reset to standard</button>
            <button type="submit" class="btn btn-light" formaction="{{ route('admin.certificate-templates.preview', $type) }}" formmethod="post" formtarget="ct-preview-frame"><i class="fas fa-eye"></i> Preview changes</button>
            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save template</button>
        </div>
    </form>

    <section class="card ct-preview" aria-labelledby="ct-preview-title">
        <div class="ct-preview-head"><h2 id="ct-preview-title">Preview</h2><a class="btn btn-light" href="{{ route('admin.certificate-templates.preview', $type) }}" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> Open full size</a></div>
        <div class="ct-frame-wrap"><iframe name="ct-preview-frame" id="ct-preview-frame" title="Certificate preview" src="{{ route('admin.certificate-templates.preview', $type) }}"></iframe></div>
        <p class="muted ct-note">Sample details are shown. Members see their own name, {{ $type === 'event' ? 'event' : ($type === 'leadership' ? 'track' : 'course') }} and certificate number, and can print it or download a PDF from My Certificates.</p>
    </section>
</div>

@else
@if($ready)
<p class="muted ct-intro">Have a certificate designed (for example in Canva), upload it here and activate it. The member's name, course, event or track, date, number and signatures are printed over the design. Each kind of certificate uses one design at a time.</p>
@foreach($types as $key => $label)
@php($typeDesigns = $designs->where('type', $key))
@php($activeDesign = $typeDesigns->firstWhere('is_active', true))
<section class="card ct-designs" id="designs-{{ $key }}" aria-labelledby="ct-designs-title-{{ $key }}">
    <div class="ct-preview-head">
        <div>
            <h2 id="ct-designs-title-{{ $key }}"><i class="fas {{ ['course' => 'fa-book-bible', 'event' => 'fa-calendar-check', 'leadership' => 'fa-graduation-cap'][$key] }}"></i> {{ $label }}</h2>
            <p class="muted ct-where">In use: <strong>{{ $activeDesign ? $activeDesign->name : 'Standard design' }}</strong> · <a href="{{ route('admin.certificate-templates.index', ['type' => $key]) }}">Edit wording and signatures</a></p>
        </div>
        <button type="button" class="btn btn-primary" data-open-modal="design-upload-{{ $key }}"><i class="fas fa-upload"></i> Upload design</button>
    </div>

    <div class="ct-design-list">
        <article class="ct-design {{ $activeDesign ? '' : 'is-active' }}">
            <div class="ct-design-thumb ct-design-standard"><i class="fas fa-award"></i><span>Standard design</span></div>
            <div class="ct-design-body">
                <strong>Standard design</strong>
                <small>The built-in frame, in the colours set on the {{ strtolower($label) }} tab.</small>
                <div class="actions">
                    @if($activeDesign)
                        <form method="post" action="{{ route('admin.certificate-templates.designs.standard', $key) }}">@csrf<button class="btn btn-light"><i class="fas fa-power-off"></i> Activate</button></form>
                    @else
                        <span class="badge badge-success">Active</span>
                    @endif
                </div>
            </div>
        </article>
        @foreach($typeDesigns as $design)
            <article class="ct-design {{ $design->is_active ? 'is-active' : '' }}">
                <img class="ct-design-thumb" src="{{ route('admin.certificate-templates.designs.image', $design) }}?v={{ $design->updated_at?->timestamp }}" alt="{{ $design->name }}" loading="lazy">
                <div class="ct-design-body">
                    <strong>{{ $design->name }}</strong>
                    <small>Uploaded {{ $design->created_at?->format('j M Y') }}{{ $design->uploader ? ' by '.$design->uploader->name : '' }}</small>
                    <div class="actions">
                        @if($design->is_active)
                            <span class="badge badge-success">Active</span>
                        @else
                            <form method="post" action="{{ route('admin.certificate-templates.designs.activate', $design) }}">@csrf<button class="btn btn-primary"><i class="fas fa-power-off"></i> Activate</button></form>
                        @endif
                        <a class="btn btn-light" href="{{ route('admin.certificate-templates.designs.preview', $design) }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Preview</a>
                        <button type="button" class="icon-btn" data-open-modal="design-edit-{{ $design->id }}" title="Edit"><i class="fas fa-pen"></i></button>
                        <button type="button" class="icon-btn" data-open-modal="design-delete-{{ $design->id }}" title="Delete"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            </article>
        @endforeach
    </div>
</section>

<div id="design-upload-{{ $key }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Upload {{ strtolower($label) }} design</h2><button class="icon-btn" type="button" data-close-modal><i class="fas fa-xmark"></i></button></div>
    <form method="post" action="{{ route('admin.certificate-templates.designs.store', $key) }}" enctype="multipart/form-data">@csrf
        @php($layout = \App\Models\CertificateDesign::DEFAULT_SETTINGS)
        <div class="form-grid">
            <label class="span-2">Name<input name="name" maxlength="120" required placeholder="e.g. 2027 gold border design" value="{{ old('name') }}"></label>
            <label class="span-2">Design image<input type="file" data-no-compress name="design" accept="image/png,image/jpeg" required><small>PNG or JPG, A4 landscape (for example 3508 × 2480 pixels), up to 8 MB. Leave the middle of the design empty for the member's details.</small></label>
            <label>Details start from the top (mm)<input type="number" name="content_top" min="5" max="120" value="{{ old('content_top', $layout['content_top']) }}" required placeholder="e.g. 55"><small>Move the name and details down to clear a heading in the design. A4 is 210 mm tall.</small></label>
            <label>Text colour<span class="ct-color"><input type="color" name="text_color" value="{{ old('text_color', $layout['text_color']) }}"><code>{{ old('text_color', $layout['text_color']) }}</code></span></label>
            <label class="checkbox span-2"><input type="hidden" name="show_heading" value="0"><input type="checkbox" name="show_heading" value="1" @checked(old('show_heading', $layout['show_heading']))> Also print the heading, organisation line and logo (leave off if the design already has them)</label>
            <label class="checkbox span-2"><input type="hidden" name="activate" value="0"><input type="checkbox" name="activate" value="1"> Activate straight away</label>
        </div>
        <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-upload"></i> Upload</button></div>
    </form>
</div></div>
@endforeach
@foreach($designs as $design)
    @php($layout = $design->layout())
    <div id="design-edit-{{ $design->id }}" class="modal"><div class="modal-card large"><div class="modal-head"><h2>Edit design</h2><button class="icon-btn" type="button" data-close-modal><i class="fas fa-xmark"></i></button></div>
        <form method="post" action="{{ route('admin.certificate-templates.designs.update', $design) }}" enctype="multipart/form-data">@csrf @method('PUT')
            <div class="form-grid">
                <label class="span-2">Name<input name="name" maxlength="120" required value="{{ $design->name }}" placeholder="e.g. 2027 gold border design"></label>
                <label class="span-2">Replace design image<input type="file" data-no-compress name="design" accept="image/png,image/jpeg"><small>Leave empty to keep the current image.</small></label>
                <label>Details start from the top (mm)<input type="number" name="content_top" min="5" max="120" value="{{ $layout['content_top'] }}" required placeholder="e.g. 55"></label>
                <label>Text colour<span class="ct-color"><input type="color" name="text_color" value="{{ $layout['text_color'] }}"><code>{{ $layout['text_color'] }}</code></span></label>
                <label class="checkbox span-2"><input type="hidden" name="show_heading" value="0"><input type="checkbox" name="show_heading" value="1" @checked($layout['show_heading'])> Also print the heading, organisation line and logo</label>
            </div>
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save design</button></div>
        </form>
    </div></div>
    <div id="design-delete-{{ $design->id }}" class="modal"><div class="modal-card small"><div class="modal-head"><h2>Delete design?</h2><button class="icon-btn" type="button" data-close-modal><i class="fas fa-xmark"></i></button></div>
        <p>"{{ $design->name }}" will be deleted.@if($design->is_active) Certificates will go back to the standard design, including ones already issued.@endif</p>
        <form method="post" action="{{ route('admin.certificate-templates.designs.destroy', $design) }}">@csrf @method('DELETE')
            <div class="modal-actions"><button type="button" class="btn btn-light" data-close-modal>Cancel</button><button class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button></div>
        </form>
    </div></div>
@endforeach
@else
    <p class="muted ct-note">Uploaded designs appear here once the latest database update has been run (php artisan migrate).</p>
@endif
@endif

<style>
.ct-tabs{margin-bottom:16px}.ct-tabs a.tab{text-decoration:none}
.ct-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.15fr);gap:18px;align-items:start}
.ct-form h2,.ct-preview h2{margin:0 0 4px;font-size:1.1rem}
.ct-where{margin:0 0 14px;font-size:.88rem}
.ct-placeholders{margin-top:12px;font-size:.8rem;color:#475467;line-height:1.8}.ct-placeholders code{background:#f2f4f7;border-radius:6px;padding:2px 6px;font-size:.78rem;color:#344054}
.ct-color{display:flex;gap:10px;align-items:center;margin-top:6px}.ct-color input[type=color]{width:52px;height:38px;padding:2px;border:1px solid #d0d5dd;border-radius:8px;background:#fff;cursor:pointer}.ct-color code{font-size:.82rem;color:#475467}
.ct-note{font-size:.82rem;margin:10px 0 0}
.ct-actions{flex-wrap:wrap}
.ct-preview{position:sticky;top:16px}
.ct-preview-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px}
.ct-frame-wrap{position:relative;width:100%;aspect-ratio:297/235;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#eef0f3}
.ct-frame-wrap iframe{position:absolute;top:0;left:0;width:1200px;max-width:none;height:950px;border:0;transform-origin:0 0}
@media(max-width:1100px){.ct-grid{grid-template-columns:1fr}.ct-preview{position:static}}
.ct-waiting{background:#fffaeb;border-color:#fde68a;color:#92400e}
.ct-design-note{background:#f4f1fa;border-color:#ddd3f0;color:#4b2e83}.ct-design-note a{font-weight:700}
.ct-signer{border:1px solid #e5e7eb;border-radius:12px;padding:10px 14px 14px;margin:0 0 12px}
.ct-signer legend{font-weight:800;color:var(--primary);padding:0 6px}
.ct-signer small{display:block;font-weight:500;color:#667085;margin-top:4px}
.ct-signer-status{margin:0;font-size:.84rem;font-weight:600}.ct-signer-status.is-done{color:#15803d}.ct-signer-status.is-waiting{color:#b45309}
.ct-sig-upload{display:grid;gap:8px}
.ct-sig-thumb{max-height:56px;max-width:220px;object-fit:contain;background:#fff;border:1px dashed #d0d5dd;border-radius:8px;padding:4px}
.ct-intro{margin:0 0 14px;font-size:.9rem}.ct-designs{margin-top:18px}.ct-designs:first-of-type{margin-top:0}.ct-designs h2{margin:0 0 4px;font-size:1.1rem}
.ct-design-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;margin-top:12px}
.ct-design{border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;background:#fff;display:flex;flex-direction:column}
.ct-design.is-active{border-color:#15803d;box-shadow:0 0 0 2px rgba(21,128,61,.18)}
.ct-design-thumb{width:100%;aspect-ratio:297/210;object-fit:cover;background:#f2f4f7;display:block}
.ct-design-standard{display:grid;place-items:center;align-content:center;gap:6px;color:var(--primary);font-weight:700}.ct-design-standard i{font-size:2rem}
.ct-design-body{padding:10px 12px 12px;display:grid;gap:4px}.ct-design-body small{color:#667085}
.ct-design-body .actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:6px}
</style>
<script>
(function () {
    var wrap = document.querySelector('.ct-frame-wrap');
    var frame = document.getElementById('ct-preview-frame');
    function fit() { if (wrap && frame) frame.style.transform = 'scale(' + (wrap.clientWidth / 1200) + ')'; }
    window.addEventListener('resize', fit); fit();
    document.querySelectorAll('.ct-color input[type=color]').forEach(function (input) {
        input.addEventListener('input', function () { input.nextElementSibling.textContent = input.value; });
    });
})();
</script>
@endsection
