{{-- One certificate, drawn from the admins' template. Works on screen, in print and in DomPDF (tables, no flex). --}}
@php
    $t = $template;
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $t['accent_color']) ? $t['accent_color'] : '#4b2e83';
    $border = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $t['border_color']) ? $t['border_color'] : '#c9a227';
    $values = ['name' => $recipient, 'title' => $title, 'date' => $date?->format('j F Y'), 'number' => $number];
    $message = trim($templates->fill((string) $t['message'], $values));
    $footer = trim($templates->fill((string) $t['footer'], $values));
    $signers = $templates->signatories($t, $fallbackSigner ?? null, $signatureOverrides ?? []);
    // An uploaded design replaces the standard frame; the details are printed over it.
    $design = $design ?? null;
    $ink = $design['text_color'] ?? null;
    $showHeading = ! $design || $design['show_heading'];
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $t['heading'] }} {{ $number }}</title>
<style>
@page{size:A4 landscape;margin:0}
html,body{margin:0;padding:0}
body{font-family:DejaVu Serif,Georgia,'Times New Roman',serif;color:#1f2937;background:{{ ($forPdf ?? false) ? '#fff' : '#eef0f3' }}}
.page{width:279mm;height:191mm;margin:{{ ($forPdf ?? false) ? '0' : '18px auto' }};background:#fff;padding:9mm;{{ ($forPdf ?? false) ? '' : 'box-shadow:0 10px 40px rgba(16,24,40,.15);' }}}
.frame{height:183mm;border:1.3mm solid {{ $accent }};padding:3mm}
.inner{position:relative;height:163mm;border:.4mm solid {{ $border }};text-align:center;padding:12mm 16mm 7mm}
.bottom{position:absolute;left:16mm;right:16mm;bottom:8mm}
.logo{position:absolute;top:7mm;height:24mm;max-width:42mm}
.logo-left{left:9mm}
.logo-right{right:9mm}
.has-logos .org,.has-logos h1{margin-left:44mm;margin-right:44mm}
.org{font-family:DejaVu Sans,Arial,sans-serif;letter-spacing:3px;text-transform:uppercase;font-size:11px;font-weight:bold;color:{{ $accent }}}
h1{font-size:40px;font-weight:normal;margin:5mm 0 1mm;color:{{ $accent }};letter-spacing:1px}
.rule{width:60mm;height:0;border-top:1.5px solid {{ $border }};margin:3mm auto}
.intro{font-size:15px;color:#6b7280;margin:6mm 0 3mm;font-style:italic}
.name{font-size:36px;font-weight:bold;color:#111827;margin:1mm 0 3mm}
.achievement{font-size:15px;color:#6b7280;margin:2mm 0 1mm;font-style:italic}
.title{font-size:23px;font-weight:bold;color:#1f2937;margin:1mm 0}
.details{font-family:DejaVu Sans,Arial,sans-serif;font-size:11.5px;color:#4b5563;margin:1.5mm auto 0;max-width:210mm;line-height:1.5}
.message{font-size:14px;color:#374151;margin:4mm auto 0;max-width:200mm;line-height:1.5}
table.foot{width:100%;margin:0;border-collapse:collapse;font-family:DejaVu Sans,Arial,sans-serif}
table.foot td{vertical-align:bottom;text-align:center;padding:0 6mm;font-size:12px;color:#374151}
.sig{border-top:1px solid #9ca3af;padding-top:2mm;display:inline-block;min-width:58mm}
.sig strong{display:block;font-size:12.5px;color:#111827}
.sig small{color:#6b7280;font-size:10.5px}
.seal{display:block;margin:0 auto;width:24mm;height:15mm;padding-top:9mm;border-radius:50%;border:.6mm solid {{ $border }};color:{{ $accent }};font-family:DejaVu Sans,Arial,sans-serif;font-size:10px;font-weight:bold;letter-spacing:1px;line-height:1}
.number{font-family:DejaVu Sans Mono,monospace;font-size:11px;color:#6b7280;margin-top:4mm}
.footer{font-family:DejaVu Sans,Arial,sans-serif;font-size:10.5px;color:#6b7280;margin-top:1.5mm}
.actions{text-align:center;margin:18px auto 0;font-family:system-ui,-apple-system,'Segoe UI',sans-serif}
.actions a,.actions button{display:inline-block;margin:0 5px 6px;padding:10px 16px;border-radius:10px;border:1px solid {{ $accent }};background:{{ $accent }};color:#fff;font-weight:700;text-decoration:none;cursor:pointer;font-size:14px}
.actions a.secondary{background:#fff;color:{{ $accent }}}
.preview-note{text-align:center;font-family:system-ui,sans-serif;font-size:13px;color:#92400e;background:#fffaeb;border:1px solid #fde68a;border-radius:10px;max-width:520px;margin:14px auto 0;padding:8px 12px}
@unless($forPdf ?? false)
/* On screen the A4 sheet is shrunk to fit the window (zoom keeps it centred and
   takes the space it shows at); the script below sets the exact size. */
body.screen{min-height:100vh;box-sizing:border-box;padding:12px 12px 24px;display:flex;flex-direction:column;align-items:center;justify-content:center;background:radial-gradient(circle at 50% 0,#fff 0,#eef0f3 70%)}
body.screen .page{flex:none;margin:12px auto 0;border-radius:2px}
body.screen .actions{margin:0 auto 4px}
@media screen and (max-width:1150px){body.screen .page{zoom:.85}}
@media screen and (max-width:960px){body.screen .page{zoom:.7}}
@media screen and (max-width:800px){body.screen .page{zoom:.55}}
@media screen and (max-width:620px){body.screen .page{zoom:.42}}
@media screen and (max-width:480px){body.screen .page{zoom:.32}}
@media screen and (max-width:380px){body.screen .page{zoom:.28}}
@endunless
@media print{body,body.screen{background:#fff;padding:0;display:block;min-height:0}.actions,.preview-note{display:none}.page{margin:0 !important;box-shadow:none;transform:none;zoom:1 !important}}
.sig-img{display:block;height:15mm;max-width:58mm;margin:0 auto -1mm}
.sig-img-space{display:block;height:15mm}
@if($design)
.page{position:relative;overflow:hidden}
.design-bg{position:absolute;top:0;left:0;width:297mm;height:209mm;z-index:0}
.frame{position:relative;z-index:1;border:0}
.inner{border:0;padding-top:{{ $design['content_top'] }}mm}
.org,h1,.name,.title,.details,.message,.intro,.achievement,.number,.footer,table.foot td,.sig strong,.sig small{color:{{ $ink }}}
.seal{display:none}
@endif
</style>
</head>
<body @unless($forPdf ?? false) class="screen" @endunless>
@unless($forPdf ?? false)
    @if(! empty($preview))<div class="preview-note">Preview with sample details. Save the template to use it on real certificates.</div>@endif
    @if(! empty($actions))
    <div class="actions">
        <button type="button" onclick="window.print()">Print</button>
        @foreach($actions as $action)
            <a href="{{ $action['url'] }}" @class(['secondary' => $action['secondary'] ?? false])>{{ $action['label'] }}</a>
        @endforeach
    </div>
    @endif
@endunless
@php($couLogo = $couLogo ?? null)
@php($youthLogo = $youthLogo ?? null)
@php($logos = $showHeading && $t['show_logo'] && ($couLogo || $youthLogo))
<div class="page">@if($design)<img class="design-bg" src="{{ $design['image'] }}" alt="">@endif<div class="frame"><div @class(['inner', 'has-logos' => $logos])>
    @if($showHeading)
    @if($logos)
        @if($couLogo)<img class="logo logo-left" src="{{ $couLogo }}" alt="Church of Uganda logo">@endif
        @if($youthLogo)<img class="logo logo-right" src="{{ $youthLogo }}" alt="COU Youth logo">@endif
    @endif
    <div class="org">{{ $t['organisation'] }}</div>
    <h1>{{ $t['heading'] }}</h1>
    <div class="rule"></div>
    @endif
    <div class="intro">{{ $t['intro'] }}</div>
    <div class="name">{{ $recipient }}</div>
    <div class="achievement">{{ $t['achievement'] }}</div>
    <div class="title">{{ $title }}</div>
    @foreach(($details ?? []) as $line)
        @if(filled($line))<div class="details">{{ $line }}</div>@endif
    @endforeach
    @if($message !== '')<div class="message">{{ $message }}</div>@endif

    <div class="bottom">
    <table class="foot"><tr>
        @php($anySignature = collect($signers)->contains(fn ($s) => filled($s['signature'])))
        <td style="width:36%">@if(isset($signers[0]))@if($signers[0]['signature'])<img class="sig-img" src="{{ $signers[0]['signature'] }}" alt="Signature">@elseif($anySignature)<span class="sig-img-space"></span>@endif<span class="sig"><strong>{{ $signers[0]['name'] ?: ' ' }}</strong><small>{{ $signers[0]['title'] }}</small></span>@endif</td>
        <td style="width:28%"><span class="seal">{{ $date?->format('Y') }}</span></td>
        <td style="width:36%">@if(isset($signers[1]))@if($signers[1]['signature'])<img class="sig-img" src="{{ $signers[1]['signature'] }}" alt="Signature">@elseif($anySignature)<span class="sig-img-space"></span>@endif<span class="sig"><strong>{{ $signers[1]['name'] ?: ' ' }}</strong><small>{{ $signers[1]['title'] }}</small></span>@else @if($anySignature)<span class="sig-img-space"></span>@endif<span class="sig"><strong>{{ $date?->format('j F Y') }}</strong><small>Date issued</small></span>@endif</td>
    </tr></table>
    <div class="number">Certificate No. {{ $number }}@if(isset($signers[1])) · Issued {{ $date?->format('j F Y') }}@endif</div>
    @if($footer !== '')<div class="footer">{{ $footer }}</div>@endif
    </div>
</div></div></div>
@unless($forPdf ?? false)
<script>
// Fit the whole certificate in the window, centred, on phones and desktops alike.
(function () {
    var page = document.querySelector('.page');
    if (!page || !('zoom' in page.style)) return;
    function fit() {
        page.style.zoom = 1;
        var w = page.offsetWidth, h = page.offsetHeight;
        var bar = document.querySelector('.actions');
        var note = document.querySelector('.preview-note');
        var availW = document.documentElement.clientWidth - 24;
        var availH = window.innerHeight - 48 - (bar ? bar.offsetHeight : 0) - (note ? note.offsetHeight + 14 : 0);
        var scale = Math.min(1, availW / w);
        // Landscape screens: also fit the height so nothing needs scrolling.
        if (window.innerWidth > window.innerHeight) scale = Math.min(scale, availH / h);
        page.style.zoom = Math.max(0.2, scale).toFixed(3);
    }
    fit();
    window.addEventListener('resize', fit);
    window.addEventListener('load', fit);
})();
</script>
@endunless
</body>
</html>
