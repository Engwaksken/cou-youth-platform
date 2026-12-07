@php
    try {
        $brand = app(\App\Services\Branding\BrandingService::class)->data();
        $sysName = \App\Models\SiteSetting::get('system_name', $brand['short_name'] ?? 'COU Youth Platform CMS');
        $sysLogoUrl = $brand['logo_url'] ?? null;
        $primary = $brand['primary_color'] ?? '#4B2E83';
        $secondary = $brand['secondary_color'] ?? '#204F78';
    } catch (\Throwable $e) {
        $brand = ['short_name' => 'COU Youth Platform', 'tagline' => 'Connect • Grow • Serve'];
        $sysName = 'COU Youth Platform CMS';
        $sysLogoUrl = null;
        $primary = '#4B2E83';
        $secondary = '#204F78';
    }
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'COU Youth CMS')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <style>
        :root{--primary:{{ $primary }};--primary-dark:color-mix(in srgb, {{ $primary }} 80%, #000 20%);--primary-light:color-mix(in srgb, {{ $primary }} 16%, #fff 84%);--primary-soft:color-mix(in srgb, {{ $primary }} 9%, #fff 91%);--secondary:{{ $secondary }};--bg:#f6f7fb;--surface:#fff;--border:#e7e9f0;--text:#182230;--muted:#667085;--success:#15803d;--warning:#b45309;--danger:#b91c1c}
        *{box-sizing:border-box}body{font-family:'DM Sans',Arial,sans-serif;margin:0;background:linear-gradient(180deg,#f8f9fd 0,#f4f6fb 100%);color:var(--text)}a{text-decoration:none;color:inherit}button,input,select,textarea{font:inherit}
        .top{height:var(--top-h);background:rgba(255,255,255,.96);backdrop-filter:blur(12px);padding:0 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50}.brand{display:flex;align-items:center;gap:10px;font-weight:800;color:var(--primary);min-width:0;max-width:min(430px,45vw)}.brand i{font-size:1.375rem}.brand-logo-shell{width:42px;height:42px;min-width:42px;border:1px solid var(--border);border-radius:12px;background:#fff;display:grid;place-items:center;overflow:hidden;box-shadow:0 5px 18px rgba(16,24,40,.08)}.brand-logo{display:block;width:100%;height:100%;max-width:100%;max-height:100%;object-fit:contain;padding:3px}.brand-text{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.top-actions{display:flex;align-items:center;gap:10px}.user-name{font-weight:700;color:#344054}.top-profile{display:flex;align-items:center;gap:8px;padding:4px 8px 4px 4px;border-radius:999px}.top-profile:hover,.top-profile:focus-visible{background:var(--primary-soft)}.top-avatar{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;object-fit:cover;background:var(--primary-light);color:var(--primary);font-weight:800}
        .wrap{display:grid}.side{background:var(--primary);border-right:0;padding:16px 13px 22px;position:sticky;overflow:auto;color:#fff;box-shadow:10px 0 35px rgba(30,20,65,.08);scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.3) transparent}.side-brand{display:flex;align-items:center;gap:10px;margin:0 3px 12px;padding:11px;border:1px solid rgba(255,255,255,.2);border-radius:14px;background:rgba(255,255,255,.1);min-width:0}.side-brand .brand-logo-shell{width:40px;height:40px;min-width:40px;box-shadow:none;border-color:rgba(255,255,255,.2)}.side-brand-copy{min-width:0}.side-brand-copy strong,.side-brand-copy small{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#fff}.side-brand-copy strong{font-size:0.8125rem}.side-brand-copy small{font-size:0.6875rem;margin-top:2px;opacity:.78}.nav-label{font-size:0.625rem;font-weight:800;color:rgba(255,255,255,.6);text-transform:uppercase;letter-spacing:.11em;padding:15px 12px 6px}.side a{display:flex;align-items:center;gap:11px;padding:10px 12px;margin:2px 0;border-radius:10px;color:#fff;font-weight:600;font-size:0.875rem;transition:.18s ease}.side a i{width:20px;text-align:center;color:#fff;font-size:0.9375rem;opacity:.9}.side a:hover,.side a.active{background:var(--primary-light);color:var(--primary);transform:translateX(2px)}.side a:hover i,.side a.active i{color:var(--primary);opacity:1}
        .main{padding:25px;min-width:0}.page-head{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:20px}.page-head h1{margin:0;font-size:1.75rem;letter-spacing:-.02em}.page-head h1 i{color:var(--primary);margin-right:8px}.page-head p{margin:7px 0 0;color:var(--muted)}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.card{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:18px;box-shadow:0 8px 28px rgba(16,24,40,.05)}.card:hover{box-shadow:0 12px 34px rgba(16,24,40,.07)}.alert{padding:13px 15px;border-radius:11px;margin-bottom:16px;background:#ecfdf5;border:1px solid #bbf7d0;color:#166534}.alert-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:1px solid transparent;border-radius:10px;padding:9px 14px;font-weight:700;cursor:pointer;background:#fff;transition:.18s ease}.btn:hover{transform:translateY(-1px)}.btn-primary{background:var(--primary);color:#fff;box-shadow:0 6px 16px color-mix(in srgb,var(--primary) 20%,transparent)}.btn-primary:hover,.btn-primary:focus-visible{background:var(--secondary);color:#fff}.btn-light{border-color:var(--border);color:#344054}.btn-danger{background:#fee2e2;color:var(--danger)}.icon-btn{display:inline-grid;place-items:center;flex:0 0 auto;border:1px solid var(--border);background:#fff;width:36px;height:36px;padding:0;border-radius:10px;cursor:pointer;color:#475467;transition:.18s ease}.icon-btn:hover,.icon-btn:focus-visible{border-color:var(--primary);color:var(--primary);background:var(--primary-soft)}.icon-btn.icon-btn-danger{color:var(--danger)}.icon-btn.icon-btn-danger:hover,.icon-btn.icon-btn-danger:focus-visible{border-color:var(--danger);color:var(--danger);background:#fef2f2}.action-sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}.icon-btn:hover{background:var(--primary-soft);color:var(--primary);border-color:var(--primary-light)}
        .stats-grid{margin-bottom:16px}.stat-card{display:flex;align-items:center;gap:14px;border-left:4px solid var(--primary)}.stat-card .stat-icon{width:46px;height:46px;border-radius:12px;display:grid;place-items:center;background:var(--primary-light);color:var(--primary);font-size:1.1875rem}.stat-card strong{display:block;font-size:1.375rem}.stat-card span{display:block;color:var(--muted);font-size:0.8125rem;margin-top:3px}.tabs{display:flex;gap:5px;margin:14px 0;border-bottom:1px solid var(--border);overflow-x:auto;scrollbar-width:thin}.tab{white-space:nowrap;border:0;background:transparent;padding:10px 13px;cursor:pointer;font-weight:700;color:var(--muted);border-bottom:3px solid transparent;border-radius:9px 9px 0 0}.tab:hover{background:var(--primary-soft);color:var(--primary)}.tab.active{color:var(--primary);border-color:var(--primary);background:var(--primary-soft)}.tab-panel{display:none}.tab-panel.active{display:block}.tab-count{display:inline-flex;min-width:20px;height:20px;padding:0 6px;border-radius:999px;align-items:center;justify-content:center;background:var(--primary-light);color:var(--primary);font-size:0.6875rem;margin-left:5px}.filters{display:grid;grid-template-columns:2fr 1fr 1fr auto auto;gap:10px}.filters input,.filters select,.form-grid input,.form-grid select,.form-grid textarea{width:100%;border:1px solid #d0d5dd;border-radius:10px;padding:10px 11px;background:#fff;transition:.18s ease}.filters input:focus,.filters select:focus,.form-grid input:focus,.form-grid select:focus,.form-grid textarea:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px var(--primary-soft)}.toolbar{display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin-bottom:12px}.toolbar .filters{flex:1}.actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.table-card{margin-top:12px;padding:0;overflow:hidden}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:12px 14px;border-bottom:1px solid #eef0f3;vertical-align:top}th{background:var(--primary-soft);color:#475467;font-size:0.75rem;text-transform:uppercase;letter-spacing:.04em}tbody tr:hover{background:#fbfaff}td small{display:block;color:var(--muted);margin-top:4px}.badge{display:inline-flex;padding:4px 8px;border-radius:999px;background:var(--primary-light);color:var(--primary);font-size:0.75rem;font-weight:800}.badge-success{background:#dcfce7;color:#166534}.badge-warning{background:#fef3c7;color:#92400e}.badge-danger{background:#fee2e2;color:#991b1b}.pagination{padding:12px 14px}.empty{text-align:center;color:var(--muted);padding:30px}.campaign-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.campaign-card h3{margin:0 0 7px}.campaign-card p{color:var(--muted);line-height:1.55;min-height:48px}.campaign-top{display:flex;justify-content:space-between;gap:12px}.progress{height:8px;background:var(--primary-light);border-radius:99px;overflow:hidden;margin:17px 0 8px}.progress span{display:block;height:100%;background:var(--primary)}.campaign-numbers{display:flex;justify-content:space-between;gap:8px;align-items:center}.campaign-numbers span,.campaign-meta{font-size:0.75rem;color:var(--muted)}.campaign-meta{display:flex;gap:12px;flex-wrap:wrap;margin:13px 0}.modal{display:none;position:fixed;inset:0;z-index:100;background:rgba(15,23,42,.58);padding:20px;align-items:center;justify-content:center;backdrop-filter:blur(4px)}.modal.open{display:flex}.modal-card{width:min(560px,100%);max-height:90vh;overflow:auto;background:#fff;border-radius:18px;padding:20px;box-shadow:0 24px 80px rgba(15,23,42,.3)}.modal-card.small{width:min(420px,100%)}.modal-card.large{width:min(760px,100%)}.modal-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px;position:sticky;top:-20px;background:#fff;padding:3px 0 10px;z-index:2}.modal-head h2{margin:0;font-size:1.25rem}.modal-body{color:#374151}.detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.detail-item{padding:11px;border:1px solid var(--border);border-radius:11px;background:#fafafa}.detail-item span{display:block;font-size:0.6875rem;color:var(--muted);text-transform:uppercase;font-weight:800;margin-bottom:4px}.detail-item strong{word-break:break-word}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.form-grid label{font-size:0.8125rem;font-weight:700;color:#475467}.form-grid label input,.form-grid label select,.form-grid label textarea{margin-top:6px}.span-2{grid-column:span 2}.checkbox{display:flex;align-items:center;gap:8px}.checkbox input{width:auto;margin:0}.modal-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:18px}.danger-copy{color:var(--danger);background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:10px}.logout-form{margin:0}.mobile-menu{display:none}.errors{margin:0;padding-left:18px}.mobile-menu-btn{display:none}.side.open{display:block;position:fixed;top:var(--top-h);left:0;bottom:0;width:min(var(--side-w),calc(100vw - 32px));z-index:90;box-shadow:18px 0 45px rgba(0,0,0,.25)}
        .nav-group{margin:2px 0}.nav-group summary{display:flex;align-items:center;gap:11px;padding:10px 12px;border-radius:10px;color:#fff;font-weight:600;font-size:0.875rem;cursor:pointer;list-style:none}.nav-group summary::-webkit-details-marker{display:none}.nav-group summary::after{content:'⌄';margin-left:auto}.nav-group[open] summary::after{content:'⌃'}.nav-group summary:hover,.nav-group summary:focus-visible{background:rgba(255,255,255,.14);outline:2px solid rgba(255,255,255,.55);outline-offset:1px}.nav-group summary i{width:20px;text-align:center}.nav-group-links{padding-left:14px}
        @media(max-width:1100px){.grid,.campaign-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.filters{grid-template-columns:1fr 1fr}}
        @media(max-width:800px){.wrap{grid-template-columns:1fr}.side{display:none}.side.open{display:block}.mobile-menu-btn{display:inline-flex}.main{padding:16px}.grid,.campaign-grid{grid-template-columns:1fr}.page-head{align-items:flex-start;flex-direction:column}.filters,.form-grid,.detail-grid{grid-template-columns:1fr}.span-2{grid-column:span 1}.top{padding:0 14px}.top .user-name{display:none}.brand{max-width:52vw}.brand-text{max-width:145px}.modal{padding:10px}.modal-card{max-height:94vh;padding:16px}.toolbar{align-items:stretch}.toolbar .filters{width:100%}}
    </style>
    @include('partials.platform-layout-styles')
    @include('partials.form-control-styles')
    @include('partials.admin-appearance')
    @include('partials.admin-form-tabs')
    @stack('styles')
</head>
<body>
<div class="top"><div class="top-left" style="display:flex;align-items:center;gap:10px;min-width:0"><x-mobile-menu-button :title="$sysName" :logo="$sysLogoUrl" controls="adminSidebar" /><a class="brand" href="{{ route('admin.dashboard') }}">@if(!empty($sysLogoUrl))<span class="brand-logo-shell"><img class="brand-logo" src="{{ $sysLogoUrl }}" alt="{{ $sysName }} logo"></span>@else<i class="fas fa-church"></i>@endif<span class="brand-text">{{ $sysName }}</span></a></div><div class="top-actions"><a class="btn btn-light" href="{{ route('account.security') }}" aria-label="Security settings" title="Security: passkeys and two-step sign-in"><i class="fas fa-shield-halved" aria-hidden="true"></i></a><a class="top-profile" href="{{ route('admin.profile.show') }}" aria-label="My profile">@if(auth()->user()?->photoUrl())<img class="top-avatar" src="{{ auth()->user()->photoUrl() }}" alt="">@else<span class="top-avatar" aria-hidden="true">{{ auth()->user()?->initials() ?? 'A' }}</span>@endif<span class="user-name">{{ auth()->user()->name ?? 'Administrator' }}</span></a><form class="logout-form" method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-light" type="submit" aria-label="Logout"><i class="fas fa-right-from-bracket" aria-hidden="true"></i><span class="logout-label">Logout</span></button></form></div></div>
<div class="wrap">
<aside class="side" id="adminSidebar" aria-label="Admin navigation">
<div class="side-brand">@if(!empty($sysLogoUrl))<span class="brand-logo-shell"><img class="brand-logo" src="{{ $sysLogoUrl }}" alt=""></span>@else<span class="brand-logo-shell"><i class="fas fa-church" style="color:var(--primary)"></i></span>@endif<div class="side-brand-copy"><strong>{{ $brand['short_name'] ?? 'COU Youth Platform' }}</strong><small>{{ $brand['tagline'] ?? 'Connect • Grow • Serve' }}</small></div></div>
@include('admin.partials.sidebar-nav')
</aside>
<div class="mobile-nav-backdrop" data-mobile-nav-backdrop aria-hidden="true"></div>
<div class="portal-content">
<main class="main">@if(session('success'))<div class="alert" data-auto-dismiss><i class="fas fa-circle-check"></i> {{ session('success') }}</div>@endif @if($errors->any())<div class="alert alert-error" data-auto-dismiss><strong><i class="fas fa-triangle-exclamation"></i> Please correct the following:</strong><ul class="errors">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif @if(request()->routeIs('admin.dashboard') && auth()->check() && \Illuminate\Support\Facades\Schema::hasColumn('users', 'signature_path') && ! auth()->user()->signature_path && ($signFor = app(\App\Services\Certificates\CertificateTemplates::class)->assignmentsFor((int) auth()->id())))<div class="alert" style="background:#fffaeb;border-color:#fde68a;color:#92400e"><i class="fas fa-signature"></i> You have been asked to sign {{ collect($signFor)->pluck('label')->unique()->map(fn ($l) => strtolower($l))->join(', ', ' and ') }} certificates. <a href="{{ route('admin.profile.signature') }}">Add your signature</a></div>@endif @yield('content')</main>
</div>
</div>
<script>
(function(){const openModal=(id)=>{const el=document.getElementById(id);if(el){el.classList.add('open');document.body.style.overflow='hidden';}};const closeModal=(el)=>{const modal=el?.classList?.contains('modal')?el:el?.closest?.('.modal');if(modal){modal.classList.remove('open');if(!document.querySelector('.modal.open'))document.body.style.overflow='';}};window.openModal=openModal;window.closeModal=closeModal;document.addEventListener('click',(e)=>{const opener=e.target.closest('[data-open-modal]');if(opener){e.preventDefault();const current=opener.closest('.modal');if(opener.hasAttribute('data-close-modal')&&current)closeModal(current);openModal(opener.dataset.openModal);return;}const closer=e.target.closest('[data-close-modal]');if(closer){e.preventDefault();closeModal(closer);return;}if(e.target.classList.contains('modal'))closeModal(e.target);const tab=e.target.closest('[data-tab-target]');if(tab){const group=tab.closest('[data-tabs]')||document;const mine=x=>group===document||x.closest('[data-tabs]')===group;group.querySelectorAll('[data-tab-target]').forEach(x=>{if(mine(x))x.classList.remove('active');});group.querySelectorAll('.tab-panel').forEach(x=>{if(mine(x))x.classList.remove('active');});tab.classList.add('active');const panel=document.getElementById(tab.dataset.tabTarget);if(panel)panel.classList.add('active');if(history.replaceState)history.replaceState(null,'','#'+tab.dataset.tabTarget);}});document.addEventListener('keydown',(e)=>{if(e.key==='Escape'){const modal=document.querySelector('.modal.open');if(modal)closeModal(modal);}});document.querySelectorAll('[data-tabs]').forEach(group=>{const hash=location.hash.replace('#','');if(hash){const tab=group.querySelector(`[data-tab-target="${CSS.escape(hash)}"]`);if(tab)tab.click();}});setTimeout(()=>document.querySelectorAll('[data-auto-dismiss]').forEach((el)=>{el.style.transition='opacity .35s';el.style.opacity='0';setTimeout(()=>el.remove(),350);}),5000);document.querySelectorAll('.modal input:not([placeholder]),.modal textarea:not([placeholder])').forEach((el)=>{const l=el.closest('label');if(l){const t=(l.childNodes[0]?.textContent||'').trim();if(t)el.setAttribute('placeholder','Enter '+t.toLowerCase());}});document.querySelectorAll('.side a').forEach(a=>{try{const current=location.pathname.replace(/\/$/,'');const href=new URL(a.href).pathname.replace(/\/$/,'');if(href&&current===href)a.classList.add('active');}catch(_){}});})();
</script>
<script>
// Stay on the same page tab after saving, paging or filtering. Saves redirect "back", which
// drops the #tab part of the address, so the page used to fall back to its first tab
// (for example Overview instead of Courses). The browser keeps a fragment across a
// redirect, so putting the open tab on each form's action and in-page link is enough.
(() => {
    const pageGroup = () => Array.from(document.querySelectorAll('[data-tabs]')).find(g => !g.parentElement.closest('[data-tabs]'));
    const openTab = () => {
        const group = pageGroup();
        if (!group) return null;
        const tab = Array.from(group.querySelectorAll('[data-tab-target].active')).find(t => t.closest('[data-tabs]') === group);
        return tab ? tab.dataset.tabTarget : null;
    };
    const samePage = (url) => url.origin === location.origin && url.pathname.replace(/\/$/, '') === location.pathname.replace(/\/$/, '');

    document.addEventListener('submit', (e) => {
        const form = e.target;
        const target = openTab();
        if (!target || !(form instanceof HTMLFormElement)) return;
        const raw = form.getAttribute('action');
        const url = new URL(raw === null || raw === '' ? location.href : raw, location.href);
        if (raw && raw.includes('#')) return;
        url.hash = target;
        form.setAttribute('action', url.toString());
    }, true);

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[href]');
        if (!link || link.target === '_blank' || link.hasAttribute('download') || e.defaultPrevented) return;
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.includes('#')) return;
        const panel = link.closest('.tab-panel[id]');
        const target = panel && document.querySelector(`[data-tab-target="${CSS.escape(panel.id)}"]`) ? panel.id : null;
        if (!target) return;
        const url = new URL(href, location.href);
        if (!samePage(url)) return;
        url.hash = target;
        link.setAttribute('href', url.toString());
    }, true);
})();
</script>
<script>
// Table row actions are icon-only. Give each one a hover title and an
// accessible name, and turn any remaining text buttons into icons.
(() => {
    const byIcon = {'fa-eye': 'View', 'fa-pen': 'Edit', 'fa-pencil': 'Edit', 'fa-pen-to-square': 'Edit', 'fa-trash': 'Delete', 'fa-trash-can': 'Delete', 'fa-check': 'Approve', 'fa-xmark': 'Reject', 'fa-ban': 'Block', 'fa-eye-slash': 'Hide', 'fa-download': 'Download', 'fa-copy': 'Duplicate', 'fa-receipt': 'Record payment', 'fa-qrcode': 'QR code', 'fa-users': 'Members', 'fa-power-off': 'Toggle', 'fa-rotate': 'Retry', 'fa-paper-plane': 'Send', 'fa-arrow-up-right-from-square': 'Open', 'fa-id-badge': 'View profile', 'fa-list-check': 'Questions', 'fa-play': 'Play'};
    const byText = {view: 'fa-eye', edit: 'fa-pen', delete: 'fa-trash', remove: 'fa-trash', open: 'fa-arrow-up-right-from-square', approve: 'fa-check', reject: 'fa-xmark', hide: 'fa-eye-slash', download: 'fa-download'};
    const dangerous = /^(delete|remove|reject|block)/i;

    document.querySelectorAll('td .actions').forEach(group => {
        group.querySelectorAll('a.btn, button.btn, a.icon-btn, button.icon-btn').forEach(control => {
            const icon = control.querySelector('i[class*="fa-"]');
            const text = control.textContent.replace(/\s+/g, ' ').trim();
            let iconName = icon ? [...icon.classList].find(c => byIcon[c]) : null;

            if (!icon) {
                const mapped = byText[text.toLowerCase()];
                if (!mapped) return; // Unknown text-only control: leave it readable.
                const added = document.createElement('i');
                added.className = 'fas ' + mapped;
                control.prepend(added);
                iconName = mapped;
            }

            const label = control.getAttribute('title') || control.getAttribute('aria-label') || text || byIcon[iconName] || '';
            if (!label) return;

            control.querySelectorAll('i').forEach(i => i.setAttribute('aria-hidden', 'true'));
            [...control.childNodes].forEach(node => {
                if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                    const hidden = document.createElement('span');
                    hidden.className = 'action-sr-only';
                    hidden.textContent = node.textContent.trim();
                    node.replaceWith(hidden);
                }
            });

            if (!control.getAttribute('title')) control.setAttribute('title', label);
            if (!control.getAttribute('aria-label')) control.setAttribute('aria-label', label);
            if (control.classList.contains('btn')) {
                const danger = control.classList.contains('btn-danger') || dangerous.test(label);
                control.classList.remove('btn', 'btn-light', 'btn-primary', 'btn-danger', 'btn-sm');
                control.classList.add('icon-btn');
                if (danger) control.classList.add('icon-btn-danger');
            } else if (dangerous.test(label)) {
                control.classList.add('icon-btn-danger');
            }
        });
    });
})();
</script>
@stack('scripts')
@include('partials.admin-bulk-delete')
@include('partials.responsive-tables')
@include('partials.mobile-navigation')
@include('partials.image-compress')
@include('partials.auto-filter')
@include('partials.password-toggle')
</body>
</html>
