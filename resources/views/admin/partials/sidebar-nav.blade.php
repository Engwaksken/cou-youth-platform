@php
    $user = auth()->user();
    $roles = $user?->organisationRoles()->where('is_active', true)->pluck('role')->all() ?? [];
    $isSuper = in_array('super_admin', $roles, true);
    $canSeeConcerns = $isSuper || in_array('safeguarding_officer', $roles, true);

    // [label, route, icon, active route patterns]; groups open when they hold the current page.
    $groups = array_filter([
        'access' => $isSuper ? ['User & Access', 'fa-users-gear', [
            ['Users', 'admin.users.index', 'fa-users', 'admin.users.*'],
            ['Role assignments', 'admin.user-organisation-roles.index', 'fa-user-shield', 'admin.user-organisation-roles.*'],
            ['Organisation roles', 'admin.roles.index', 'fa-shield-halved', 'admin.roles.*'],
            ['Departments', 'admin.course-departments.index', 'fa-sitemap', 'admin.course-departments.*'],
        ]] : null,
        'church' => ['Church & People', 'fa-church', [
            ['Church Structure', 'admin.organisation-units.index', 'fa-sitemap', 'admin.organisation-units.*'],
            ['Life Groups', 'admin.life-groups.index', 'fa-people-group', 'admin.life-groups.*'],
            ['Church Locator', 'admin.church-locations.index', 'fa-location-dot', 'admin.church-locations.*'],
            ['Prayer & Pastoral', 'admin.prayer.index', 'fa-hands-praying', 'admin.prayer.*'],
            ['Birthdays', 'admin.birthdays.index', 'fa-cake-candles', 'admin.birthdays.*'],
        ]],
        'learning' => ['Discipleship & Learning', 'fa-book-bible', [
            ['Courses', 'admin.courses.index', 'fa-book-bible', ['admin.courses.*', 'admin.quizzes.*']],
            ['Leadership Academy', 'admin.academy.index', 'fa-graduation-cap', 'admin.academy.*'],
            ['Missions', 'admin.missions.index', 'fa-hands-praying', 'admin.missions.*'],
            ['Daily Bible Verse', 'admin.daily-verse.index', 'fa-bible', 'admin.daily-verse.*'],
            ['Certificate Templates', 'admin.certificate-templates.index', 'fa-award', 'admin.certificate-templates.*'],
        ]],
        'events' => ['Events & Planning', 'fa-calendar-check', [
            ['Events', 'admin.events.index', 'fa-calendar-check', 'admin.events.*'],
            ['Calendar', 'admin.calendar.index', 'fa-calendar-days', 'admin.calendar.*'],
            ['Annual Work Plans', 'admin.work-plans.index', 'fa-list-check', 'admin.work-plans.*'],
            ['Annual Themes', 'admin.annual-themes.index', 'fa-book-open', 'admin.annual-themes.*'],
            ['Surveys', 'admin.surveys.index', 'fa-square-poll-vertical', 'admin.surveys.*'],
            ['Feedback', 'admin.feedback.index', 'fa-comment-dots', 'admin.feedback.*'],
        ]],
        'content' => ['Content & Media', 'fa-photo-film', [
            ['Post Content', 'admin.content.index', 'fa-newspaper', 'admin.content.*'],
            ['Media', 'admin.media.index', 'fa-photo-film', 'admin.media.*'],
            ['Online Service', 'admin.online-services.index', 'fa-tower-broadcast', 'admin.online-services.*'],
            ['Page Content', 'admin.page-content.index', 'fa-pager', 'admin.page-content.*'],
        ]],
        'finance' => ['Finance', 'fa-hand-holding-heart', [
            ['Donations', 'admin.donations.index', 'fa-hand-holding-heart', 'admin.donations.*'],
            ['Membership Fees', 'admin.membership-fees.index', 'fa-coins', 'admin.membership-fees.*'],
            ['Payment Gateways', 'admin.payment-gateways.index', 'fa-credit-card', 'admin.payment-gateways.*'],
            ['Financial Reports', 'admin.financial-reports.index', 'fa-chart-line', 'admin.financial-reports.*'],
        ]],
        'comms' => ['AI & Communication', 'fa-comments', [
            ['AI Settings', 'admin.ai.index', 'fa-robot', 'admin.ai.*'],
            ['Notifications', 'admin.notifications.index', 'fa-bell', 'admin.notifications.*'],
            ['Bulk SMS/Email', 'admin.bulk.index', 'fa-paper-plane', 'admin.bulk.*'],
            ['Social Media', 'admin.social.index', 'fa-share-nodes', 'admin.social.*'],
        ]],
        'safety' => ['Safety', 'fa-shield-heart', array_values(array_filter([
            ['Safeguarding', 'admin.guardian-consents.index', 'fa-shield-heart', 'admin.guardian-consents.*'],
            $canSeeConcerns ? ['Safeguarding Concerns', 'admin.safeguarding-concerns.index', 'fa-hand', 'admin.safeguarding-concerns.*'] : null,
            ['Moderation', 'admin.moderation.index', 'fa-shield-halved', 'admin.moderation.*'],
        ]))],
        'insights' => ['Insights', 'fa-chart-column', array_values(array_filter([
            ['Reports', 'admin.reports.index', 'fa-chart-column', 'admin.reports.*'],
            ['Youth Progress', 'admin.youth-progress.index', 'fa-chart-line', 'admin.youth-progress.*'],
            ['System Health', 'admin.system.health', 'fa-heart-pulse', 'admin.system.*'],
            $isSuper ? ['Activity Logs', 'admin.activity-logs.index', 'fa-clock-rotate-left', 'admin.activity-logs.*'] : null,
        ]))],
        'site' => ['Settings', 'fa-gear', [
            ['Settings', 'admin.settings.index', 'fa-gear', 'admin.settings.*'],
        ]],
    ]);
    // Someone who is only a tutor sees just their courses.
    if ($roles !== [] && array_diff(array_intersect($roles, \App\Models\User::CMS_ROLES), [\App\Services\Access\CourseAccess::TUTOR_ROLE]) === []) {
        $groups = ['learning' => ['Discipleship & Learning', 'fa-book-bible', [
            ['My Courses', 'admin.courses.index', 'fa-chalkboard-user', ['admin.courses.*', 'admin.quizzes.*']],
        ]]];
    }
    $isActive = fn (array $link) => request()->routeIs(...(array) $link[3]);
    // A link whose route is missing (e.g. a stale route cache after an update) is hidden, not a 500.
    foreach ($groups as $key => $group) {
        $groups[$key][2] = array_values(array_filter($group[2], fn ($link) => \Illuminate\Support\Facades\Route::has($link[1])));
    }
    $groups = array_filter($groups, fn ($group) => $group[2] !== []);
@endphp
<nav class="side-nav" aria-label="Admin sections">
    <div class="side-nav-top">
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif><i class="fas fa-gauge-high" aria-hidden="true"></i> Dashboard</a>
        <a href="{{ route('home') }}" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> Website</a>
    </div>
    <div class="side-nav-tools">
        <span>Menu</span>
        <button type="button" data-nav-toggle-all aria-label="Expand all sections"><i class="fas fa-angles-down" aria-hidden="true"></i> <span>Expand all</span></button>
    </div>
    @foreach($groups as $key => [$label, $icon, $links])
        @php($hasActive = collect($links)->contains(fn ($link) => $isActive($link)))
        <details class="nav-section {{ $hasActive ? 'has-active' : '' }}" data-nav-group="{{ $key }}" @if($hasActive) open data-nav-current @endif>
            <summary><i class="fas {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span><em class="nav-count" aria-label="{{ count($links) }} links">{{ count($links) }}</em><i class="fas fa-chevron-down nav-chevron" aria-hidden="true"></i></summary>
            <div class="nav-section-links">
                @foreach($links as $link)
                    @php($active = $isActive($link))
                    <a href="{{ route($link[1]) }}" class="{{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif><i class="fas {{ $link[2] }}" aria-hidden="true"></i> {{ $link[0] }}</a>
                @endforeach
            </div>
        </details>
    @endforeach
</nav>
<style>
.side-nav{display:flex;flex-direction:column;gap:2px}
.side-nav-top{display:grid;gap:2px;margin-bottom:6px}
.side-nav-tools{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:8px 4px 4px;padding-top:10px;border-top:1px solid rgba(255,255,255,.14)}
.side-nav-tools>span{font-size:.6875rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--side-ink,#fff);opacity:.7}
.side-nav-tools button{display:inline-flex;align-items:center;gap:6px;border:1px solid rgba(255,255,255,.22);background:transparent;color:var(--side-ink,#fff);border-radius:999px;padding:3px 9px;font-size:.6875rem;font-weight:700;cursor:pointer}
.side-nav-tools button:hover,.side-nav-tools button:focus-visible{background:rgba(255,255,255,.14);outline:none}
.nav-section{border-radius:12px}
.nav-section summary{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;color:var(--side-ink,#fff);font-weight:700;font-size:.8125rem;cursor:pointer;list-style:none;user-select:none}
.nav-section summary::-webkit-details-marker{display:none}
.nav-section summary>i:first-child{width:20px;text-align:center;opacity:.85}
.nav-section summary>span{flex:1;min-width:0}
.nav-section summary:hover,.nav-section summary:focus-visible{background:rgba(255,255,255,.12);outline:none}
.nav-section summary:focus-visible{box-shadow:0 0 0 2px rgba(255,255,255,.6)}
.nav-count{font-style:normal;font-size:.625rem;font-weight:800;min-width:18px;height:18px;padding:0 5px;border-radius:999px;display:inline-grid;place-items:center;background:rgba(255,255,255,.16)}
.nav-section[open] .nav-count{display:none}
.nav-chevron{font-size:.6875rem;transition:transform .18s ease;opacity:.8}
.nav-section[open] .nav-chevron{transform:rotate(180deg)}
.nav-section.has-active>summary{background:rgba(255,255,255,.1)}
.nav-section[open]{background:rgba(0,0,0,.08);padding-bottom:4px;margin:2px 0}
.nav-section-links{display:grid;gap:1px;padding:2px 4px 2px 18px;position:relative}
.nav-section-links::before{content:"";position:absolute;left:19px;top:4px;bottom:6px;width:1px;background:rgba(255,255,255,.18)}
.nav-section-links a{font-size:.8125rem;padding-top:8px;padding-bottom:8px}
@media(prefers-reduced-motion:reduce){.nav-chevron{transition:none}}
</style>
<script>
(()=>{const KEY='admin.nav.open';const groups=[...document.querySelectorAll('[data-nav-group]')];let saved=[];try{saved=JSON.parse(localStorage.getItem(KEY)||'[]');}catch(_){}
groups.forEach(g=>{if(saved.includes(g.dataset.navGroup))g.open=true;});
const btn=document.querySelector('[data-nav-toggle-all]');
const sync=()=>{const allOpen=groups.every(g=>g.open);if(btn){btn.querySelector('span').textContent=allOpen?'Collapse all':'Expand all';btn.setAttribute('aria-label',allOpen?'Collapse all sections':'Expand all sections');btn.querySelector('i').className='fas '+(allOpen?'fa-angles-up':'fa-angles-down');}try{localStorage.setItem(KEY,JSON.stringify(groups.filter(g=>g.open&&!g.hasAttribute('data-nav-current')).map(g=>g.dataset.navGroup)));}catch(_){}};
groups.forEach(g=>g.addEventListener('toggle',sync));
btn?.addEventListener('click',()=>{const open=!groups.every(g=>g.open);groups.forEach(g=>{g.open=open;});sync();});
sync();})();
</script>
