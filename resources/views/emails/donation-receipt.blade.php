@php
    $primary = $brand['primary_color'] ?? '#4B2E83';
    $secondary = $brand['secondary_color'] ?? '#204F78';
    $name = $brand['name'] ?? 'Church of Uganda Youth Platform';
    $tagline = $brand['tagline'] ?? 'Connecting Young People. Growing Disciples. Transforming Nations.';
    $supportEmail = $brand['support_email'] ?? null;
    $logoUrl = $brand['logo_url'] ?? null;
    $greetingName = $donation->is_anonymous ? null : ($donation->donor_name ?: $donation->user?->name);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6fb;padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e5e7eb;box-shadow:0 10px 30px rgba(31,41,55,.08);">
                <tr>
                    <td style="padding:22px 28px;background:{{ $primary }};background:linear-gradient(135deg,{{ $primary }},{{ $secondary }});color:#ffffff;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                            <tr>
                                @if($logoUrl)
                                <td style="vertical-align:middle;width:74px;">
                                    <img src="{{ $logoUrl }}" alt="{{ $name }} logo" style="display:block;max-width:64px;max-height:64px;width:auto;height:auto;background:#ffffff;border-radius:12px;padding:5px;">
                                </td>
                                @endif
                                <td style="vertical-align:middle;padding-left:12px;">
                                    <div style="font-size:20px;font-weight:800;line-height:1.2;">{{ $name }}</div>
                                    <div style="margin-top:5px;font-size:12px;line-height:1.5;color:rgba(255,255,255,.88);">{{ $tagline }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:30px 28px 8px;text-align:center;">
                        <div style="display:inline-block;width:56px;height:56px;line-height:56px;border-radius:50%;background:#ecfdf3;color:#039855;font-size:30px;font-weight:700;">&#10003;</div>
                        <div style="margin-top:12px;font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:{{ $primary }};">{{ $title }}</div>
                        <div style="margin-top:6px;font-size:34px;font-weight:800;color:#111827;">{{ $amount }}</div>
                        @if($isTest)
                            <div style="margin-top:10px;display:inline-block;padding:6px 12px;border-radius:999px;background:#fffaeb;color:#b54708;font-size:12px;font-weight:700;">Test payment: no money was taken</div>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:14px 28px 6px;">
                        @if($greetingName)<p style="margin:0 0 10px;font-size:15px;">Dear {{ $greetingName }},</p>@endif
                        <p style="margin:0 0 18px;font-size:15px;line-height:1.7;color:#374151;">{{ $thanks }} Your payment has been received and confirmed. Please keep this receipt for your records; a PDF copy is attached.</p>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e5e7eb;border-radius:12px;border-collapse:separate;overflow:hidden;">
                            @foreach($rows as $label => $value)
                                <tr>
                                    <td style="padding:11px 14px;font-size:13px;color:#667085;width:42%;{{ $loop->last ? '' : 'border-bottom:1px solid #eef0f4;' }}background:#fafbfc;">{{ $label }}</td>
                                    <td style="padding:11px 14px;font-size:14px;font-weight:700;color:#111827;word-break:break-word;{{ $loop->last ? '' : 'border-bottom:1px solid #eef0f4;' }}">{{ $value }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td style="padding:12px 14px;font-size:13px;color:#ffffff;background:{{ $primary }};font-weight:700;">Amount paid</td>
                                <td style="padding:12px 14px;font-size:16px;font-weight:800;color:#ffffff;background:{{ $primary }};">{{ $amount }}</td>
                            </tr>
                        </table>
                        @if(!empty($receiptUrl))
                            <p style="margin:24px 0 4px;text-align:center;">
                                <a href="{{ $receiptUrl }}" style="display:inline-block;padding:12px 20px;border-radius:10px;background:{{ $primary }};color:#ffffff;text-decoration:none;font-weight:700;">View or print receipt</a>
                            </p>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 28px 26px;font-size:13px;line-height:1.6;color:#667085;">
                        Did not make this payment, or see something wrong? @if($supportEmail)Reply to this email or write to <a href="mailto:{{ $supportEmail }}" style="color:{{ $primary }};">{{ $supportEmail }}</a>, quoting the reference above.@else Reply to this email, quoting the reference above.@endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 28px;background:#f8fafc;border-top:1px solid #e5e7eb;color:#667085;font-size:12px;line-height:1.6;">
                        <strong style="color:#374151;">{{ $name }}</strong><br>
                        {{ $tagline }}
                        <br><span style="color:#98a2b3;">This is an official receipt from the Church of Uganda Youth Platform.</span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
