{{--
    The default error page for every HTTP error (400–599). errors/4xx, errors/5xx and the per-code views include it,
    so any status without its own view lands here. It must render even when the database,
    session or branding settings are unavailable, so every lookup is guarded.
--}}
@php
    $status = (int) ($status ?? (isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500));

    // [icon, eyebrow, heading, message]
    $pages = [
        400 => ['fa-triangle-exclamation', 'Bad request', 'We could not understand that request', 'Something in the request was not right. Please check what you entered and try again.'],
        401 => ['fa-right-to-bracket', 'Sign in required', 'Please sign in to continue', 'You need to be signed in to open this page.'],
        402 => ['fa-credit-card', 'Payment required', 'Payment is needed to continue', 'This action needs a completed payment before it can go ahead.'],
        403 => ['fa-lock', 'Access unavailable', 'This page is not available for your account', 'The page you tried to open is restricted to authorised users. You can keep using the areas of the platform available to your account.'],
        404 => ['fa-compass', 'Page not found', 'We could not find that page', 'The page may have been moved, renamed or removed, or the link may be mistyped.'],
        405 => ['fa-hand', 'Not allowed', 'That action cannot be opened directly', 'Please return to the previous page and use the button or form provided.'],
        408 => ['fa-hourglass-end', 'Request timed out', 'That took too long', 'The request took too long to complete. Please try again.'],
        410 => ['fa-box-archive', 'No longer available', 'This page has been removed', 'The content you are looking for is no longer available.'],
        413 => ['fa-file-arrow-up', 'File too large', 'That upload is too large', 'The file or form you sent is bigger than the platform accepts. Please try a smaller file.'],
        419 => ['fa-clock-rotate-left', 'Session expired', 'Your session has expired', 'For your security the page timed out. Go back, refresh the page and try again.'],
        422 => ['fa-pen-to-square', 'Check your details', 'Some details need attention', 'Please go back, check the information you entered and try again.'],
        429 => ['fa-gauge-high', 'Too many requests', 'Please slow down a little', 'You have made too many requests in a short time. Wait a moment, then try again.'],
        500 => ['fa-screwdriver-wrench', 'Something went wrong', 'We hit an unexpected problem', 'The platform could not complete your request. The problem has been recorded. Please try again shortly.'],
        502 => ['fa-plug-circle-xmark', 'Bad gateway', 'A service did not respond properly', 'Part of the platform is not responding as expected. Please try again in a few minutes.'],
        503 => ['fa-person-digging', 'Under maintenance', 'We will be back shortly', 'The platform is temporarily unavailable while we carry out maintenance or recover a service. Please try again soon.'],
        504 => ['fa-hourglass-half', 'Gateway timeout', 'A service took too long to respond', 'Part of the platform did not respond in time. Please try again in a few minutes.'],
    ];
    $isServerError = $status >= 500;
    [$icon, $eyebrow, $heading, $message] = $pages[$status] ?? ($isServerError ? $pages[500] : $pages[400]);

    try {
        $brand = app(\App\Services\Branding\BrandingService::class)->data();
    } catch (\Throwable) {
        $brand = [];
    }
    $brand += ['short_name' => 'COU Youth Platform', 'primary_color' => '#4B2E83', 'secondary_color' => '#204F78', 'logo_url' => null];

    try {
        $signedIn = auth()->check();
    } catch (\Throwable) {
        $signedIn = false;
    }
    try {
        $homeUrl = route('home');
        $dashboardUrl = $signedIn && Route::has('youth.dashboard') ? route('youth.dashboard') : null;
        $loginUrl = Route::has('login') ? route('login') : null;
    } catch (\Throwable) {
        $homeUrl = url('/');
        $dashboardUrl = $loginUrl = null;
    }
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $status }} · {{ $eyebrow }} | {{ $brand['short_name'] }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        :root{
            --primary:{{ $brand['primary_color'] }};
            --secondary:{{ $brand['secondary_color'] }};
            --primary-soft:color-mix(in srgb,var(--primary) 9%,#fff 91%);
            --text:#182230;--muted:#667085;--border:#e7e9f0;
        }
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;background:linear-gradient(180deg,#f8f9fd 0,#f4f6fb 100%);font-family:'DM Sans',Arial,sans-serif;color:var(--text);display:grid;place-items:center;padding:24px}
        .error-shell{width:min(42.5rem,100%)}
        .brand-row{display:flex;align-items:center;justify-content:center;gap:11px;margin-bottom:18px;color:var(--primary);font-weight:800;text-decoration:none}
        .brand-logo{width:48px;height:48px;border-radius:13px;border:1px solid var(--border);background:#fff;display:grid;place-items:center;overflow:hidden;box-shadow:0 6px 20px rgba(16,24,40,.07)}
        .brand-logo img{width:100%;height:100%;object-fit:contain;padding:4px}
        .brand-logo i{font-size:1.3125rem}
        .error-card{background:#fff;border:1px solid var(--border);border-radius:20px;padding:38px;box-shadow:0 20px 60px rgba(15,23,42,.08);text-align:center}
        .error-icon{width:72px;height:72px;border-radius:18px;margin:0 auto 14px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);font-size:1.75rem}
        .code{font-size:clamp(2.6rem,10vw,4.5rem);line-height:1;font-weight:800;letter-spacing:-.04em;color:var(--primary);margin:0 0 6px}
        .eyebrow{display:inline-block;font-size:.75rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--primary);margin-bottom:8px}
        h1{margin:0;font-size:clamp(1.5rem,4.5vw,2.1rem);letter-spacing:-.02em}
        p{max-width:33.125rem;margin:12px auto 0;color:var(--muted);line-height:1.7}
        .help{margin-top:18px;padding:13px 15px;border:1px solid var(--border);border-radius:12px;background:#fafbfc;color:#475467;font-size:.92rem}
        .actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap;margin-top:24px}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:10px 16px;border-radius:10px;text-decoration:none;font-weight:700;border:1px solid var(--border);background:#fff;color:#344054;cursor:pointer;font:inherit;transition:.18s ease}
        .btn:hover{transform:translateY(-1px);border-color:color-mix(in srgb,var(--primary) 30%,var(--border))}
        .btn-primary{background:var(--primary);border-color:var(--primary);color:#fff}
        .btn-primary:hover{background:var(--secondary);border-color:var(--secondary)}
        .ref{margin-top:18px;font-size:.8rem;color:#98a2b3}
        @media(max-width:520px){body{padding:16px}.error-card{padding:28px 18px}.actions{flex-direction:column}.btn{width:100%}}
    </style>
    @include('partials.brand-fonts')
    @include('partials.responsive-scale')
</head>
<body>
<main class="error-shell">
    <a class="brand-row" href="{{ $homeUrl }}">
        <span class="brand-logo">
            @if(!empty($brand['logo_url']))
                <img src="{{ $brand['logo_url'] }}" alt="">
            @else
                <i class="fas fa-church" aria-hidden="true"></i>
            @endif
        </span>
        <span>{{ $brand['short_name'] }}</span>
    </a>

    <section class="error-card" aria-labelledby="error-title">
        <div class="error-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></div>
        <div class="code" aria-hidden="true">{{ $status }}</div>
        <span class="eyebrow">{{ $eyebrow }}</span>
        <h1 id="error-title">{{ $heading }}</h1>
        <p>{{ $message }}</p>

        @if($status === 403)
            <div class="help"><i class="fas fa-circle-info" aria-hidden="true"></i> If you believe you should have access, please contact your platform administrator.</div>
        @elseif($status === 404)
            <div class="help"><i class="fas fa-circle-info" aria-hidden="true"></i> Try the search on the website, or start again from the home page.</div>
        @endif

        <div class="actions">
            @if($isServerError || in_array($status, [408, 419, 429], true))
                <button type="button" class="btn" onclick="location.reload()"><i class="fas fa-rotate-right" aria-hidden="true"></i> Try again</button>
            @else
                <button type="button" class="btn" onclick="history.length > 1 ? history.back() : location.assign('{{ $homeUrl }}')"><i class="fas fa-arrow-left" aria-hidden="true"></i> Go back</button>
            @endif

            @if($status === 401 && $loginUrl)
                <a class="btn btn-primary" href="{{ $loginUrl }}"><i class="fas fa-right-to-bracket" aria-hidden="true"></i> Sign in</a>
            @elseif($dashboardUrl)
                <a class="btn btn-primary" href="{{ $dashboardUrl }}"><i class="fas fa-house" aria-hidden="true"></i> Go to dashboard</a>
            @else
                <a class="btn btn-primary" href="{{ $homeUrl }}"><i class="fas fa-house" aria-hidden="true"></i> Go to website</a>
            @endif
        </div>

        <div class="ref">Error {{ $status }} · {{ now()->format('d M Y H:i') }}</div>
    </section>
</main>
</body>
</html>
