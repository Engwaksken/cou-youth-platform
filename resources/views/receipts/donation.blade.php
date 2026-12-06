@php
    $forPdf = $forPdf ?? false;
    $primary = $brand['primary_color'] ?? '#4B2E83';
    $secondary = $brand['secondary_color'] ?? '#204F78';
    $name = $brand['name'] ?? 'Church of Uganda Youth Platform';
    $tagline = $brand['tagline'] ?? '';
    // Not $logo: a global view composer overwrites $logo with a bare storage path.
    $receiptLogo = $receiptLogo ?? ($forPdf ? null : ($brand['logo_url'] ?? null));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} {{ $donation->receipt_number }} | {{ $brand['short_name'] ?? 'COU Youth' }}</title>
    @unless($forPdf)<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;700;800&display=swap" rel="stylesheet">@endunless
    <style>
        @page{margin:12mm}
        *{box-sizing:border-box}
        body{margin:0;font-family:{!! $forPdf ? '"DejaVu Sans",sans-serif' : '"DM Sans",Arial,Helvetica,sans-serif' !!};color:#1f2937;background:{{ $forPdf ? '#fff' : '#f4f6fb' }};font-size:13px}
        .sheet{max-width:640px;margin:{{ $forPdf ? '0 auto' : '28px auto' }};background:#fff;border:1px solid #e5e7eb;border-radius:16px;overflow:hidden}
        .head{background:{{ $primary }};color:#fff;padding:20px 24px}
        .head table{width:100%;border-collapse:collapse}
        .logo{width:58px;height:58px;background:#fff;border-radius:10px;padding:4px;object-fit:contain}
        .org{font-size:17px;font-weight:bold;line-height:1.25}
        .tag{font-size:10.5px;opacity:.9;margin-top:4px}
        .hero{text-align:center;padding:22px 24px 8px}
        .tick{display:inline-block;width:46px;height:46px;line-height:{{ $forPdf ? '36px' : '46px' }};border-radius:50%;background:#ecfdf3;color:#039855;font-size:24px;font-weight:bold}
        .kicker{margin-top:10px;font-size:11px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:{{ $primary }}}
        .amount{font-size:30px;font-weight:bold;margin-top:4px;color:#111827}
        .test{display:inline-block;margin-top:8px;padding:5px 11px;border-radius:999px;background:#fffaeb;color:#b54708;font-size:11px;font-weight:bold}
        .body{padding:12px 24px 22px}
        .thanks{line-height:1.6;color:#374151;margin:6px 0 16px}
        table.rows{width:100%;border-collapse:collapse;border:1px solid #e5e7eb}
        table.rows td{padding:9px 12px;border-bottom:1px solid #eef0f4;vertical-align:top}
        table.rows td.l{color:#667085;width:40%;background:#fafbfc}
        table.rows td.v{font-weight:bold;color:#111827;word-break:break-word}
        table.rows tr.total td{background:{{ $primary }};color:#fff;font-weight:bold;font-size:14px;border-bottom:0}
        .foot{padding:14px 24px;background:#f8fafc;border-top:1px solid #e5e7eb;color:#667085;font-size:10.5px;line-height:1.6}
        .actions{max-width:640px;margin:16px auto 32px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
        .btn{display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:10px;border:1px solid #d0d5dd;background:#fff;color:#344054;text-decoration:none;font-weight:700;font-size:14px;cursor:pointer;font-family:inherit}
        .btn.primary{background:{{ $primary }};border-color:{{ $primary }};color:#fff}
        @media print{body{background:#fff}.sheet{margin:0;border:0}.actions{display:none}}
    </style>
</head>
<body>
<div class="sheet">
    <div class="head">
        <table><tr>
            @if($receiptLogo)<td style="width:70px;vertical-align:middle"><img class="logo" src="{{ $receiptLogo }}" alt=""></td>@endif
            <td style="vertical-align:middle"><div class="org">{{ $name }}</div>@if($tagline)<div class="tag">{{ $tagline }}</div>@endif</td>
        </tr></table>
    </div>
    <div class="hero">
        <div class="tick">&#10003;</div>
        <div class="kicker">{{ $title }}</div>
        <div class="amount">{{ $amount }}</div>
        @if($isTest)<div class="test">Test payment: no money was taken</div>@endif
    </div>
    <div class="body">
        <p class="thanks">{{ $thanks }}</p>
        <table class="rows">
            @foreach($rows as $label => $value)
                <tr><td class="l">{{ $label }}</td><td class="v">{{ $value }}</td></tr>
            @endforeach
            <tr class="total"><td>Amount paid</td><td>{{ $amount }}</td></tr>
        </table>
    </div>
    <div class="foot">
        <strong style="color:#374151">{{ $name }}</strong><br>
        This receipt confirms a payment received through the Church of Uganda Youth Platform.
        @if(!empty($brand['support_email']))<br>Questions: {{ $brand['support_email'] }}@endif
    </div>
</div>
@unless($forPdf)
<div class="actions">
    <a class="btn" href="{{ route('youth.donations') }}">&larr; My contributions</a>
    <button class="btn" type="button" onclick="window.print()">Print</button>
    <a class="btn primary" href="{{ route('youth.donations.receipt', ['donation' => $donation, 'download' => 1]) }}">Download PDF</a>
</div>
@endunless
</body>
</html>
