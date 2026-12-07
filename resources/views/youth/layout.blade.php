@php
    try {
        $brand = app(\App\Services\Branding\BrandingService::class)->data();
        $sysName = \App\Models\SiteSetting::get('system_name', $brand['short_name'] ?? 'COU Youth Platform');
        $sysLogoUrl = $brand['logo_url'] ?? null;
        $primary = $brand['primary_color'] ?? '#4B2E83';
        $secondary = $brand['secondary_color'] ?? '#204F78';
    } catch (\Throwable $e) {
        $brand = ['short_name' => 'COU Youth Platform', 'tagline' => 'Connect, Grow, Serve'];
        $sysName = 'COU Youth Platform';
        $sysLogoUrl = null;
        $primary = '#4B2E83';
        $secondary = '#204F78';
    }

    $me = auth()->user();
    $firstName = \Illuminate\Support\Str::of($me->name)->trim()->explode(' ')->first() ?: $me->name;
    $initials = \Illuminate\Support\Str::of($me->name)->trim()->explode(' ')->filter()->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    try {
        $unreadCount = \App\Models\PlatformNotificationReceipt::query()->where('user_id', $me->id)->whereNull('read_at')->count();
    } catch (\Throwable $e) {
        $unreadCount = 0;
    }
    try {
        $unreadMessages = \App\Models\MemberMessage::query()->inboxOf($me)->whereNull('read_at')->count();
    } catch (\Throwable $e) {
        $unreadMessages = 0;
    }

    // Youth menu. Each item: route, query params, route pattern(s) for highlighting, icon, label.
    // Pages that filter themselves (calendar levels, talent areas, media types) get one link;
    // their filters live on the page. Personal pages live in the account menu under the avatar.
    // Items marked 'soon' are planned features: shown greyed out, never as links.
    $link = fn (string $route, string $icon, string $label, array $params = [], string|array|null $pattern = null) => compact('route', 'icon', 'label', 'params') + ['pattern' => $pattern ?? $route];
    $soon = fn (string $icon, string $label) => ['soon' => true, 'icon' => $icon, 'label' => $label];

    $nav = [
        '' => [
            $link('youth.dashboard', 'fa-house', 'Home'),
        ],
        'Grow' => [
            $link('public.news', 'fa-book-bible', 'Bible', ['type' => 'bible_study']),
            $link('public.news', 'fa-sun', 'Devotions', ['type' => 'devotion']),
            $link('public.prayer', 'fa-hands-praying', 'Prayer', [], 'public.prayer*'),
            $link('youth.learning', 'fa-book-open', 'Courses', [], ['youth.learning', 'youth.courses.*']),
            $link('youth.academy', 'fa-graduation-cap', 'Leadership', [], 'youth.academy*'),
            $link('youth.mentoring', 'fa-handshake', 'Mentoring', [], 'youth.mentoring*'),
            $link('youth.skills', 'fa-briefcase', 'Skills & Careers', [], ['youth.skills', 'youth.entrepreneurship', 'youth.careers', 'youth.scholarships']),
        ],
        'Connect' => [
            $link('youth.life-groups', 'fa-people-group', 'Life Groups', [], 'youth.life-groups*'),
            $link('public.churches', 'fa-people-roof', 'Fellowships', ['type' => 'fellowship']),
            $link('public.churches', 'fa-church', 'Church Locator'),
            $link('youth.directory', 'fa-address-book', 'Youth Directory'),
        ],
        'Events & Missions' => [
            $link('youth.calendar', 'fa-calendar-days', 'Calendar'),
            $link('youth.events', 'fa-ticket', 'My Events', [], 'youth.events*'),
            $link('youth.missions', 'fa-hands-praying', 'Mission Teams', [], 'youth.missions*'),
            $link('public.missions', 'fa-earth-africa', 'Outreach', [], 'public.missions*'),
        ],
        'Serve' => [
            $link('youth.volunteering', 'fa-hand-holding-heart', 'Volunteer & Serve', [], ['youth.volunteering', 'youth.community', 'youth.advocacy']),
            $link('youth.donations', 'fa-hand-holding-dollar', 'Give', [], 'youth.donations*'),
        ],
        'Media & Talent' => [
            $link('youth.media', 'fa-photo-film', 'Media Library'),
            $link('youth.podcasts', 'fa-podcast', 'Podcasts'),
            $link('youth.talent', 'fa-star', 'Talent'),
        ],
        'News' => [
            $link('public.news', 'fa-newspaper', 'News & Announcements'),
            $link('youth.pastoral-messages', 'fa-envelope-open-text', 'Pastoral Messages'),
            $link('youth.annual-theme', 'fa-star', "This Year's Theme"),
        ],
    ];

    // Personal pages, opened from the avatar in the top bar.
    $accountMenu = [
        $link('youth.profile', 'fa-user', 'My Profile', [], 'youth.profile*'),
        $link('youth.progress', 'fa-chart-line', 'My Progress'),
        $link('youth.certificates', 'fa-award', 'My Certificates', [], 'youth.certificates*'),
        $link('youth.notifications', 'fa-bell', 'Updates'),
        $link('youth.surveys', 'fa-square-poll-vertical', 'Surveys', [], 'youth.surveys*'),
        $link('youth.feedback', 'fa-comment-dots', 'Send Feedback', [], 'youth.feedback*'),
        $link('youth.notification-preferences', 'fa-sliders', 'Settings', [], 'youth.notification-preferences*'),
        $link('account.security', 'fa-shield-halved', 'Security'),
        $link('safeguarding.concerns.create', 'fa-hand', 'Report a Concern', [], 'safeguarding.concerns.*'),
    ];

    // Query keys each route is filtered by in the menu, so "All events" isn't highlighted on "Training".
    $filterKeys = [];
    foreach ($nav as $groupLinks) {
        foreach ($groupLinks as $item) {
            if (empty($item['soon'])) {
                $filterKeys[$item['route']] = array_unique(array_merge($filterKeys[$item['route']] ?? [], array_keys($item['params'])));
            }
        }
    }

    // Highlight only the first matching item (some pages appear under two headings).
    $currentGroup = '';
    $activeItem = null;
    foreach ($nav as $groupName => $groupLinks) {
        foreach ($groupLinks as $index => $item) {
            if ($activeItem !== null || ! empty($item['soon']) || ! request()->routeIs(...(array) $item['pattern'])) {
                continue;
            }
            $matches = true;
            foreach ($filterKeys[$item['route']] ?? [] as $key) {
                if ((string) request()->query($key, '') !== (string) ($item['params'][$key] ?? '')) {
                    $matches = false;
                }
            }
            if ($matches) {
                $activeItem = $groupName.'#'.$index;
                $currentGroup = $groupName !== '' ? \Illuminate\Support\Str::slug($groupName) : '';
            }
        }
    }
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ app(\App\Services\Branding\AppearanceService::class)->data()['background_color'] }}">
    <title>@yield('title', 'COU Youth')</title>
    <script>try{if(localStorage.getItem('cou.sidebar')==='collapsed')document.documentElement.classList.add('side-collapsed');var saved=localStorage.getItem('cou.navgroups');var g=(saved===null?{{ \Illuminate\Support\Js::from(collect(array_keys($nav))->filter()->map(fn ($k) => \Illuminate\Support\Str::slug($k))->implode(' ')) }}:saved).split(' ').filter(function(k){return k&&k!=={{ \Illuminate\Support\Js::from($currentGroup) }}});document.documentElement.setAttribute('data-nav-folded',g.join(' '))}catch(e){}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        :root{--primary:{{ $primary }};--secondary:{{ $secondary }};--shadow-sm:none;--shadow-md:none}
        *{box-sizing:border-box}html,body{margin:0;min-height:100%}a{text-decoration:none;color:inherit}button,input,select,textarea{font:inherit}
        .top{height:var(--top-h);background:color-mix(in srgb,var(--paper) 92%,transparent);backdrop-filter:blur(12px);border-bottom:1.5px solid var(--line);display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:100}
        .top-left{display:flex;align-items:center;gap:10px;min-width:0}
        .brand{display:flex;align-items:center;gap:10px;font-family:var(--font-display);font-weight:800;font-size:1.05rem;letter-spacing:-.02em;color:var(--ink);min-width:0;max-width:min(26rem,45vw)}
        .brand-logo-shell{width:42px;height:42px;min-width:42px;border:var(--bw) solid var(--edge);border-radius:13px;background:#fff;display:grid;place-items:center;overflow:hidden;color:var(--primary)}
        .brand-logo{width:100%;height:100%;object-fit:contain;padding:3px}.brand-text{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .top-actions{display:flex;align-items:center;gap:8px}
        .bell{position:relative;display:grid;place-items:center;width:44px;height:44px;border-radius:50%;border:1.5px solid var(--line);background:#fff;color:var(--ink);transition:.15s ease}
        .bell:hover{border-color:var(--edge-strong)}
        .bell .dot{position:absolute;top:-4px;right:-4px;min-width:21px;height:21px;padding:0 5px;border-radius:999px;background:var(--coral);color:#fff;font-size:.7rem;font-weight:800;display:grid;place-items:center;border:2px solid var(--paper)}
        .me-chip{display:inline-flex;align-items:center;gap:9px;padding:4px 14px 4px 4px;border-radius:999px;border:1.5px solid var(--line);background:#fff;font-weight:700;color:var(--ink);transition:.15s ease}
        .me-chip:hover{border-color:var(--edge-strong)}
        .avatar{width:34px;height:34px;border-radius:50%;display:grid;place-items:center;background:var(--sun);color:var(--ink);font-family:var(--font-display);font-weight:800;font-size:.85rem;border:var(--bw) solid var(--edge)}
        .me-menu{position:relative}
        .me-menu>summary{list-style:none;cursor:pointer}
        .me-menu>summary::-webkit-details-marker{display:none}
        .me-menu[open]>summary{border-color:var(--edge-strong)}
        .me-caret{font-size:.65rem;color:var(--muted);transition:transform .15s ease}
        .me-menu[open] .me-caret{transform:rotate(180deg)}
        .me-pop{position:absolute;right:0;top:calc(100% + 8px);width:min(17rem,calc(100vw - 24px));background:#fff;border:1.5px solid var(--line);border-radius:16px;box-shadow:0 18px 40px rgba(29,21,48,.16);padding:6px;z-index:120}
        .me-head{display:flex;flex-direction:column;padding:10px 12px 8px;border-bottom:1px solid var(--line);margin-bottom:4px;min-width:0}
        .me-head strong{font-size:.92rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .me-links a,.me-logout button{display:flex;align-items:center;gap:10px;width:100%;padding:9px 12px;border-radius:10px;font-size:.9rem;font-weight:650;color:var(--ink);background:none;border:0;cursor:pointer;text-align:left;font-family:inherit}
        .me-links a i,.me-logout i{width:16px;text-align:center;color:var(--muted)}
        .me-links a:hover,.me-logout button:hover{background:var(--surface-soft)}
        .me-links a.active{background:var(--primary-soft);color:var(--primary)}
        .me-links a.active i{color:var(--primary)}
        .me-links .count{margin-left:auto;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:var(--coral);color:#fff;font-size:.7rem;font-weight:800;display:grid;place-items:center}
        .me-links .me-concern{color:#b42318}.me-links .me-concern i{color:#b42318}
        .me-logout{margin:4px 0 0;padding-top:4px;border-top:1px solid var(--line)}
        .mobile-menu-btn{display:none}

        .wrap{display:grid}
        .side{background:var(--side-bg);color:var(--side-ink);border-right:1.5px solid color-mix(in srgb,var(--side-ink) 12%,transparent);padding:14px 14px 28px;position:sticky;overflow:auto;overflow-x:hidden;scrollbar-width:thin;transition:padding .2s ease}
        .side-brand{display:none}
        .nav-label{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;margin:10px 0 2px;padding:8px 12px;border:0;border-radius:10px;background:none;font:inherit;font-size:.78rem;font-weight:700;color:color-mix(in srgb,var(--side-ink) 62%,transparent);white-space:nowrap;cursor:pointer;text-align:left}
        .nav-label:hover{color:var(--side-ink);background:color-mix(in srgb,var(--side-ink) 6%,transparent)}
        .nav-label i{font-size:.7rem;transition:transform .2s ease}
        .nav-label[aria-expanded=false] i{transform:rotate(-90deg)}
        .nav-label:focus-visible{outline:3px solid var(--sun);outline-offset:1px}
        .nav-items[hidden]{display:none}
@foreach(array_filter(array_keys($nav)) as $groupName)
        html[data-nav-folded~="{{ \Illuminate\Support\Str::slug($groupName) }}"] #nav-{{ \Illuminate\Support\Str::slug($groupName) }}{display:none}
@endforeach
        .side a{position:relative;display:flex;align-items:center;gap:12px;width:100%;padding:10px 12px;margin:2px 0;border:1.5px solid transparent;border-radius:14px;color:color-mix(in srgb,var(--side-ink) 82%,transparent);font-weight:600;font-size:.95rem;white-space:nowrap;transition:background .15s ease,color .15s ease,border-color .15s ease}
        .side a i{width:20px;flex:0 0 20px;text-align:center;color:color-mix(in srgb,var(--side-ink) 60%,transparent);transition:color .15s ease}
        .side a:hover{background:color-mix(in srgb,var(--side-ink) 9%,transparent);color:var(--side-ink)}
        .side a:hover i{color:var(--side-ink)}
        .side a.active{background:#fff;border-color:var(--edge-strong);color:var(--ink);font-weight:750;box-shadow:var(--pop)}
        .side a.active i{color:var(--primary)}
        .nav-soon{display:flex;align-items:center;gap:12px;width:100%;padding:8px 12px;margin:1px 0;border-radius:14px;color:color-mix(in srgb,var(--side-ink) 45%,transparent);font-weight:600;font-size:.9rem;white-space:nowrap;cursor:default}
        .nav-soon i{width:20px;flex:0 0 20px;text-align:center}
        .soon-pill{margin-left:auto;padding:1px 8px;border-radius:999px;border:1px solid color-mix(in srgb,var(--side-ink) 25%,transparent);font-size:.66rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase}
        .side .count{margin-left:auto;min-width:22px;height:22px;padding:0 6px;border-radius:999px;background:var(--coral);color:#fff;font-size:.72rem;font-weight:800;display:grid;place-items:center}
        .side-foot{margin:22px 4px 0;padding:14px;border-radius:16px;background:#fff;border:1.5px dashed var(--line);font-size:.86rem;color:var(--ink-soft)}
        .side-foot a{display:inline-flex;width:auto;padding:0;margin:6px 0 0;border:0;color:var(--primary);font-weight:700;background:none!important;box-shadow:none!important}
        .side-foot a i{color:var(--primary)}
        .side-foot-link{display:inline-flex;align-items:center;margin:6px 0 0;padding:0;border:0;background:none;color:var(--primary);font-weight:700;cursor:pointer}
        /* Standard portal modal: <dialog class="y-dialog"> opened by [data-dialog-open="id"].
           The head stays put, the body scrolls and .y-dialog-actions stays visible at the bottom.
           Forms inside get one consistent field style; on phones the dialog becomes a bottom sheet. */
        .y-dialog{width:min(40rem,calc(100% - 32px));max-width:none;max-height:calc(100dvh - 32px);padding:0;border:0;border-radius:18px;background:#fff;color:var(--text);box-shadow:0 24px 80px rgba(15,23,42,.3);overflow:hidden}
        .y-dialog[open]{display:flex;flex-direction:column}
        /* Pin modals to the middle of the screen ourselves rather than relying on the browser's default dialog margins, which page styles or older browsers can override (the dialog then sits on the left). */
        .y-dialog:modal,.y-dialog[open]{position:fixed;inset:0;margin:auto;height:fit-content}
        .y-dialog [hidden]{display:none!important}
        .y-dialog.large{width:min(48rem,calc(100% - 32px))}
        .y-dialog::backdrop{background:rgba(15,23,42,.5)}
        html:has(dialog.y-dialog[open]){overflow:hidden}
        .y-dialog-head{flex:none;display:flex;justify-content:space-between;gap:12px;align-items:flex-start;padding:20px 24px 14px;border-bottom:1px solid var(--line,#eaecf0)}
        .y-dialog-head h2{margin:0;font-size:1.25rem}.y-dialog-head p{margin:4px 0 0;font-size:.9rem}
        .y-dialog-head .section-head{margin:0}
        .y-dialog-body{flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:16px 24px 0}
        .y-dialog-body>:last-child:not(form){margin-bottom:22px}
        .y-dialog-close{flex:none;border:0;background:transparent;width:40px;height:40px;min-width:40px;border-radius:10px;font-size:1.1rem;color:var(--muted);cursor:pointer}
        .y-dialog-close:hover{background:var(--primary-soft);color:var(--primary)}
        .y-dialog-actions{position:sticky;bottom:0;z-index:2;display:flex;justify-content:flex-end;flex-wrap:wrap;gap:10px;margin:18px -24px 0;padding:14px 24px 18px;background:#fff;border-top:1px solid var(--line,#eaecf0)}
        .y-dialog-actions .btn{margin:0}
        .y-dialog-body form{display:grid;gap:14px}
        .y-dialog-body label:not(.y-check):not(.anonymous-option){display:flex;flex-direction:column;gap:6px;margin:0;font-weight:700;color:var(--ink)}
        .y-dialog-body label small{font-weight:500;font-size:.82rem;color:var(--muted)}
        .y-dialog-body :is(input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=file]),select,textarea){box-sizing:border-box;width:100%;min-height:44px;padding:10px 12px;border:1.5px solid var(--line,#d0d5dd);border-radius:12px;background:#fff;color:var(--ink);font:inherit;font-weight:500}
        .y-dialog-body textarea{min-height:7.5rem;resize:vertical;line-height:1.5}
        .y-dialog-body :is(input,select,textarea):focus{outline:0;border-color:var(--primary);box-shadow:0 0 0 4px var(--primary-soft)}
        .y-dialog-body :is(input,select,textarea)[aria-invalid=true]{border-color:#d92d20}
        .y-dialog-body .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
        .y-dialog-body .form-errors{margin:0 0 14px;padding:12px 14px;border-radius:12px;background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;font-size:.9rem}
        .y-dialog-body .form-errors ul{margin:6px 0 0;padding-left:18px}
        .y-check{display:flex;gap:10px;align-items:flex-start;font-weight:500;line-height:1.45;cursor:pointer}
        .y-check input{flex:none;width:18px;height:18px;margin:2px 0 0;accent-color:var(--primary)}
        @media(max-width:640px){
            .y-dialog,.y-dialog.large,.y-dialog:modal,.y-dialog[open]{width:100%;max-height:94dvh;margin:auto 0 0;border-radius:18px 18px 0 0}
            .y-dialog-head{padding:16px 16px 12px}.y-dialog-body{padding:14px 16px 0}
            .y-dialog-actions{margin-inline:-16px;padding:12px 16px calc(14px + env(safe-area-inset-bottom))}.y-dialog-actions .btn{flex:1}
            .y-dialog-body .form-grid{grid-template-columns:1fr}
        }
        .side-toggle{display:flex;align-items:center;gap:12px;width:100%;margin:0 0 6px;padding:9px 12px;border:1.5px dashed color-mix(in srgb,var(--side-ink) 22%,transparent);border-radius:14px;background:transparent;color:color-mix(in srgb,var(--side-ink) 70%,transparent);font-weight:650;font-size:.85rem;cursor:pointer;white-space:nowrap}
        .side-toggle i{width:20px;flex:0 0 20px;text-align:center;transition:transform .2s ease}
        .side-toggle:hover{color:var(--side-ink);border-style:solid}
        /* Collapsed: an icon rail on larger screens. Labels stay readable to screen readers. */
        @media(min-width:801px){
            html.side-collapsed{--side-w:4.75rem}
            .side-collapsed .side{padding-inline:10px}
            .side-collapsed .side .label{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
            .side-collapsed .side a,.side-collapsed .side-toggle{justify-content:center;padding-inline:0;gap:0}
            .side-collapsed .side-toggle i{transform:rotate(180deg)}
            .side-collapsed .nav-label{height:1px;padding:0;margin:12px 8px;overflow:hidden;color:transparent;background:color-mix(in srgb,var(--side-ink) 15%,transparent);pointer-events:none}
            .side-collapsed .nav-items{display:block!important}
            .side-collapsed .side-foot{display:none}
            .side-collapsed .nav-soon,.side-collapsed .side a .soon-pill{display:none}
            .side-collapsed .side .count{position:absolute;top:4px;right:6px;min-width:18px;height:18px;font-size:.62rem;padding:0 4px}
        }
        @media(max-width:800px){.side-toggle{display:none}}

        .main{padding-block:28px 48px;min-width:0}
        .flash{padding:13px 16px;margin-bottom:20px}
        /* Defaults older pages (giving, prayer) still rely on. */
        .card{padding:18px}.btn-wide{width:100%}.pagination{margin-top:20px}
        body .btn.btn-light{border-color:var(--line);color:var(--ink)}

        .tabbar{display:none}
        @media(max-width:800px){
            .wrap{grid-template-columns:1fr}.side{display:none}
            .side.open{display:block;position:fixed;top:var(--top-h);left:0;bottom:0;width:min(var(--side-w),calc(100vw - 32px));height:calc(100dvh - var(--top-h));z-index:90}
            .mobile-menu-btn{display:inline-flex;align-items:center;justify-content:center}
            .main{padding-block:18px calc(96px + env(safe-area-inset-bottom))}
            .me-name,.me-caret{display:none}.me-chip{padding:4px}.brand{max-width:52vw}
            .branded-menu-toggle{border:1.5px solid var(--line)!important;border-radius:14px!important;color:var(--ink)!important}
            .tabbar{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;left:10px;right:10px;bottom:calc(10px + env(safe-area-inset-bottom));z-index:95;background:var(--ink);border-radius:22px;padding:6px;box-shadow:0 10px 30px rgba(29,21,48,.25)}
            .tabbar a{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;min-height:52px;border-radius:16px;color:rgba(255,255,255,.7);font-size:.7rem;font-weight:700}
            .tabbar a i{font-size:1.1rem}
            .tabbar a.active{background:var(--sun);color:var(--ink)}
            body.mobile-nav-open .tabbar{display:none}
        }
    </style>
    @include('partials.platform-layout-styles')
    @include('partials.form-control-styles')
    @include('partials.youth-theme')
    @if(request()->routeIs('public.*'))@include('partials.public-in-portal-styles')@endif
@stack('head')
</head>
<body>
<div class="top">
    <div class="top-left">
        <x-mobile-menu-button :title="$sysName" :logo="$sysLogoUrl" controls="portalSidebar" />
        <a class="brand" href="{{ route('youth.dashboard') }}">
            @if(!empty($sysLogoUrl))<span class="brand-logo-shell"><img class="brand-logo" src="{{ $sysLogoUrl }}" alt="{{ $sysName }} logo"></span>@else<span class="brand-logo-shell"><i class="fas fa-church"></i></span>@endif
            <span class="brand-text">{{ $sysName }}</span>
        </a>
    </div>
    <div class="top-actions">
        @include('partials.header-search')
        <a class="bell" href="{{ route('youth.messages') }}" aria-label="Messages{{ $unreadMessages ? ', '.$unreadMessages.' unread' : '' }}" title="Messages">
            <i class="fas fa-envelope" aria-hidden="true"></i>
            @if($unreadMessages)<span class="dot" aria-hidden="true">{{ $unreadMessages > 9 ? '9+' : $unreadMessages }}</span>@endif
        </a>
        <a class="bell" href="{{ route('youth.notifications') }}" aria-label="Updates{{ $unreadCount ? ', '.$unreadCount.' new' : '' }}">
            <i class="fas fa-bell" aria-hidden="true"></i>
            @if($unreadCount)<span class="dot" aria-hidden="true">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>@endif
        </a>
        <details class="me-menu" data-me-menu>
            <summary class="me-chip" aria-label="Your account menu" title="Your account">
                <span class="avatar" aria-hidden="true">@if($initials){{ $initials }}@else<i class="fas fa-user"></i>@endif</span>
                <span class="me-name">{{ $firstName }}</span>
                <i class="fas fa-chevron-down me-caret" aria-hidden="true"></i>
            </summary>
            <div class="me-pop">
                <div class="me-head"><strong>{{ $me->name }}</strong></div>
                <nav class="me-links" aria-label="Your account">
                    @foreach($accountMenu as $item)
                        @php($isActive = request()->routeIs(...(array) $item['pattern']))
                        <a href="{{ route($item['route'], $item['params']) }}" class="{{ $isActive ? 'active' : '' }} {{ $item['route'] === 'safeguarding.concerns.create' ? 'me-concern' : '' }}" @if($isActive) aria-current="page" @endif>
                            <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i> <span class="label">{{ $item['label'] }}</span>
                            @if($item['route'] === 'youth.notifications' && $unreadCount)<span class="count">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>@endif
                        </a>
                    @endforeach
                </nav>
                <form method="POST" action="{{ route('logout') }}" class="me-logout">@csrf<button type="submit"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Log out</button></form>
            </div>
        </details>
    </div>
</div>
<div class="wrap">
    <aside class="side" id="portalSidebar" aria-label="Youth portal navigation">
        <button class="side-toggle" type="button" data-side-toggle aria-expanded="true" aria-controls="portalSidebar"><i class="fas fa-angles-left" aria-hidden="true"></i><span class="label">Collapse menu</span></button>
        @foreach($nav as $group => $links)
            @php($groupKey = \Illuminate\Support\Str::slug($group))
            @if($group)
            <div class="nav-group" data-nav-group="{{ $groupKey }}">
            <button class="nav-label" type="button" data-nav-toggle="{{ $groupKey }}" aria-expanded="true" aria-controls="nav-{{ $groupKey }}"><span class="label">{{ $group }}</span><i class="fas fa-chevron-down" aria-hidden="true"></i></button>
            <div class="nav-items" id="nav-{{ $groupKey }}">
            @endif
            @foreach($links as $index => $item)
                @if(! empty($item['soon']))
                    <span class="nav-soon" aria-disabled="true" title="{{ $item['label'] }} is coming soon">
                        <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i> <span class="label">{{ $item['label'] }}</span><span class="soon-pill">Soon</span>
                    </span>
                @else
                    @php($isActive = $activeItem === $group.'#'.$index)
                    <a href="{{ route($item['route'], $item['params']) }}" class="{{ $isActive ? 'active' : '' }}" data-tip="{{ $item['label'] }}" @if($isActive) aria-current="page" @endif>
                        <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i> <span class="label">{{ $item['label'] }}</span>
                        @if(! empty($item['badge']))<span class="soon-pill">{{ $item['badge'] }}</span>@endif
                        @if($item['route'] === 'youth.messages' && $unreadMessages)<span class="count">{{ $unreadMessages > 9 ? '9+' : $unreadMessages }}</span>@endif
                        @if($item['route'] === 'youth.notifications' && $unreadCount)<span class="count">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>@endif
                    </a>
                @endif
            @endforeach
            @if($group)
            </div>
            </div>
            @endif
        @endforeach
        <div class="side-foot">
            Looking for something else?
            <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-arrow-up-right-from-square"></i>&nbsp;Main website</a>
            <br><a class="side-foot-link" href="{{ route('safeguarding.concerns.create') }}"><i class="fas fa-hand" aria-hidden="true"></i>&nbsp;Report a concern</a>
            @if(!empty($brand['support_email']))<br><a class="side-foot-link" href="{{ route('youth.messages.compose', ['to' => 'team']) }}"><i class="fas fa-envelope" aria-hidden="true"></i>&nbsp;Message the team</a>@endif
        </div>
    </aside>
    <div class="mobile-nav-backdrop" data-mobile-nav-backdrop aria-hidden="true"></div>
    <div class="portal-content">
        <main class="main" id="main-content">@if(session('success'))<div class="flash" role="status">{{ session('success') }}</div>@endif @if(session('error'))<div class="flash" role="alert" style="background:#fef2f2;color:#991b1b">{{ session('error') }}</div>@endif @if(config('cou_auth.require_guardian_consent') && auth()->user()?->needsGuardianConsent())<div class="flash" role="status" style="background:#fffaeb;color:#7a2e0e"><strong>Waiting for your parent or guardian.</strong> Groups, events, prayer posts and giving open once they confirm consent by SMS. <a href="{{ route('account.security') }}">Check or resend</a></div>@endif @yield('youth_content')</main>
    </div>
</div>
<nav class="tabbar" aria-label="Quick navigation">
    @foreach([['youth.dashboard','youth.dashboard','fa-house','Home'],['youth.learning','youth.learning','fa-book-open','Learn'],['youth.events','youth.events*','fa-ticket','Events'],['youth.life-groups','youth.life-groups*','fa-people-group','Groups'],['youth.profile','youth.profile*','fa-user','Me']] as [$route, $pattern, $icon, $label])
        <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'active' : '' }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><i class="fas {{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>
    @endforeach
</nav>
@include('partials.mobile-navigation')
<script>
(function () {
    document.querySelectorAll('dialog.y-dialog').forEach(function (dialog) {
        if (typeof dialog.showModal !== 'function') return;
        dialog.querySelectorAll('[data-dialog-close]').forEach(function (b) { b.addEventListener('click', function () { dialog.close(); }); });
        dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
        // Reopen with what the member entered when the form comes back with errors.
        if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
    });
    document.querySelectorAll('[data-dialog-open]').forEach(function (b) {
        b.addEventListener('click', function () { var d = document.getElementById(b.dataset.dialogOpen); if (d && d.showModal) d.showModal(); });
    });
})();
</script>
<script>
(function () {
    var menu = document.querySelector('[data-me-menu]');
    if (!menu) return;
    document.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) menu.open = false; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-side-toggle]');
    if (!toggle) return;
    const root = document.documentElement;
    const apply = collapsed => {
        root.classList.toggle('side-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.querySelector('.label').textContent = collapsed ? 'Expand menu' : 'Collapse menu';
        toggle.title = collapsed ? 'Expand menu' : 'Collapse menu';
        // Tooltips only matter when the labels are hidden.
        document.querySelectorAll('#portalSidebar a[data-tip]').forEach(link => {
            if (collapsed) link.title = link.dataset.tip; else link.removeAttribute('title');
        });
    };
    apply(root.classList.contains('side-collapsed'));

    // Fold and unfold the groups (Grow, Together, ...).
    const folded = new Set((root.getAttribute('data-nav-folded') || '').split(' ').filter(Boolean));
    document.querySelectorAll('[data-nav-toggle]').forEach(btn => {
        const key = btn.dataset.navToggle;
        const items = document.getElementById(btn.getAttribute('aria-controls'));
        const set = open => {
            btn.setAttribute('aria-expanded', String(open));
            items.hidden = !open;
        };
        set(!folded.has(key));
        btn.addEventListener('click', () => {
            const open = btn.getAttribute('aria-expanded') !== 'true';
            set(open);
            open ? folded.delete(key) : folded.add(key);
            root.setAttribute('data-nav-folded', [...folded].join(' '));
            try { localStorage.setItem('cou.navgroups', [...folded].join(' ')); } catch (e) {}
        });
    });
    toggle.addEventListener('click', () => {
        const collapsed = !root.classList.contains('side-collapsed');
        apply(collapsed);
        try { localStorage.setItem('cou.sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) {}
    });
});
</script>
@include('partials.responsive-tables')
@include('partials.image-compress')
@include('partials.auto-filter')
@include('partials.password-toggle')
</body>
</html>
