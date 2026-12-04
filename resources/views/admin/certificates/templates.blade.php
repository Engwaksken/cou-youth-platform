@extends('admin.layout')
@section('title', 'Certificate Templates')
@section('content')
<div class="page-head"><div><h1><i class="fas fa-award"></i> Certificate Templates</h1><p>Set the wording, signatures and colours printed on certificates. Changes apply to new and already issued certificates.</p></div></div>

<div class="tabs ct-tabs" role="tablist">
    @foreach($types as $key => $label)
        <a class="tab @if($type === $key) active @endif" href="{{ route('admin.certificate-templates.index', ['type' => $key]) }}" role="tab" aria-selected="{{ $type === $key ? 'true' : 'false' }}">
            <i class="fas {{ ['course' => 'fa-book-bible', 'event' => 'fa-calendar-check', 'leadership' => 'fa-graduation-cap'][$key] }}"></i> {{ $label }} <span class="tab-count">{{ number_format($counts[$key] ?? 0) }}</span>
        </a>
    @endforeach
</div>

@php($t = $templates[$type])
<div class="ct-grid">
    <form method="post" action="{{ route('admin.certificate-templates.update', $type) }}" class="card ct-form" id="ct-form">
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
                <div class="form-grid">
                    <label>First signatory name<input name="signatory_1_name" value="{{ old('signatory_1_name', $t['signatory_1_name']) }}" maxlength="100" placeholder="{{ $type === 'course' ? 'e.g. Rev. Canon John Mukasa' : 'Left blank: the leader who signed off / issued' }}"></label>
                    <label>First signatory title<input name="signatory_1_title" value="{{ old('signatory_1_title', $t['signatory_1_title']) }}" maxlength="100" placeholder="e.g. Provincial Youth Coordinator"></label>
                    <label>Second signatory name<input name="signatory_2_name" value="{{ old('signatory_2_name', $t['signatory_2_name']) }}" maxlength="100" placeholder="e.g. The Most Rev. Archbishop"></label>
                    <label>Second signatory title<input name="signatory_2_title" value="{{ old('signatory_2_title', $t['signatory_2_title']) }}" maxlength="100" placeholder="e.g. Archbishop of the Church of Uganda"></label>
                </div>
                <p class="muted ct-note">Without a second signatory, the date issued is shown in its place.</p>
            </x-admin.form-tab>
            <x-admin.form-tab name="look">
                <div class="form-grid">
                    <label>Main colour<span class="ct-color"><input type="color" name="accent_color" value="{{ old('accent_color', $t['accent_color']) }}"><code>{{ old('accent_color', $t['accent_color']) }}</code></span><small>Heading and outer border.</small></label>
                    <label>Border colour<span class="ct-color"><input type="color" name="border_color" value="{{ old('border_color', $t['border_color']) }}"><code>{{ old('border_color', $t['border_color']) }}</code></span><small>Inner line and seal.</small></label>
                    <label class="checkbox span-2"><input type="hidden" name="show_logo" value="0"><input type="checkbox" name="show_logo" value="1" @checked(old('show_logo', $t['show_logo']))> Show the site logo (set under Settings)</label>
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
