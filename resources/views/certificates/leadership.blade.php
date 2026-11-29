<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Leadership Certificate {{ $certification->certificate_number }}</title>
<style>
@page{size:A4 landscape;margin:0}
body{margin:0;font-family:DejaVu Sans,Georgia,serif;color:#1f2937;background:#fff}
.sheet{box-sizing:border-box;width:100%;min-height:100vh;padding:48px 56px;border:14px solid #4b2e83;outline:3px solid #c9a227;outline-offset:-26px;text-align:center}
.org{letter-spacing:.2em;text-transform:uppercase;font-size:13px;color:#4b2e83;font-weight:bold}
h1{font-size:40px;margin:18px 0 6px;color:#4b2e83}
.sub{font-size:16px;margin:0 0 26px;color:#6b7280}
.name{font-size:34px;font-weight:bold;margin:18px 0;border-bottom:2px solid #c9a227;display:inline-block;padding:0 24px 6px}
.track{font-size:22px;margin:10px 0 4px;font-weight:bold}
.level{font-size:14px;color:#6b7280}
.courses{font-size:13px;color:#4b5563;margin:18px auto 0;max-width:720px;line-height:1.6}
.foot{margin-top:40px;display:table;width:100%;font-size:13px}
.foot div{display:table-cell;width:50%;vertical-align:bottom}
.sig{border-top:1px solid #9ca3af;display:inline-block;padding-top:6px;min-width:220px}
.actions{text-align:center;margin:16px;font-family:system-ui,sans-serif}
.actions a,.actions button{display:inline-block;margin:0 6px;padding:10px 16px;border-radius:10px;border:1px solid #4b2e83;background:#4b2e83;color:#fff;font-weight:700;text-decoration:none;cursor:pointer;font-size:14px}
.actions a.secondary{background:#fff;color:#4b2e83}
@media print{.actions{display:none}.sheet{min-height:auto;height:100vh}}
</style>
</head>
<body>
@unless($forPdf ?? false)
<div class="actions">
    <button type="button" onclick="window.print()">Print</button>
    <a href="{{ route('youth.academy.certificate', [$certification, 'download' => 1]) }}">Download PDF</a>
    <a class="secondary" href="{{ route('youth.academy') }}">Back to the academy</a>
</div>
@endunless
<div class="sheet">
    <div class="org">Church of Uganda Youth · Leadership Academy</div>
    <h1>Certificate of Leadership</h1>
    <p class="sub">This certifies that</p>
    <div class="name">{{ $certification->user->name }}</div>
    <p class="sub" style="margin-top:14px">has completed the leadership track</p>
    <div class="track">{{ $certification->track->title }}</div>
    <div class="level">{{ $certification->track->levelLabel() }} level</div>
    @if($certification->track->courses->isNotEmpty())
        <p class="courses">Courses: {{ $certification->track->courses->pluck('title')->implode(' · ') }}</p>
    @endif
    <div class="foot">
        <div><span class="sig">{{ $certification->signer?->name ?? 'Youth leader' }}<br><small>Signed off {{ $certification->signed_off_at?->format('d M Y') }}</small></span></div>
        <div><span class="sig">Certificate No.<br><strong>{{ $certification->certificate_number }}</strong></span></div>
    </div>
</div>
</body>
</html>
