@props(['brand' => []])

<footer class="platform-footer">
    <div class="platform-footer-grid">
        <div class="platform-footer-column">
            @php
                $footerName = $brand['name'] ?? $brand['short_name'] ?? 'Church of Uganda Youth Platform';
                $footerLogo = ($brand['show_logo'] ?? true) && ! empty($brand['logo_url']);
            @endphp
            @if($footerLogo || ($brand['show_name'] ?? true))
            <a class="platform-footer-brand" href="{{ route('home') }}" aria-label="{{ $footerName }} home">
                @if($footerLogo)
                    <img src="{{ $brand['logo_url'] }}" alt="" width="48" height="48" loading="lazy">
                @endif
                @if($brand['show_name'] ?? true)
                    <strong>{{ $footerName }}</strong>
                @endif
            </a>
            @endif
            <p>{{ $brand['tagline'] ?? 'Connecting Young People. Growing Disciples. Transforming Nations.' }}</p>
            @php $socialLinks = \App\Models\SocialAccount::footerLinks(); @endphp
            @if($socialLinks->isNotEmpty())
                <ul class="platform-footer-social" aria-label="Follow COU Youth">
                    @foreach($socialLinks as $social)
                        <li><a href="{{ $social->profile_url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $social->name }} ({{ \App\Models\SocialAccount::PLATFORMS[$social->platform]['label'] ?? $social->platform }})" title="{{ $social->handle ?: $social->name }}"><i class="{{ \App\Models\SocialAccount::PLATFORMS[$social->platform]['icon'] ?? 'fas fa-share-nodes' }}" aria-hidden="true"></i></a></li>
                    @endforeach
                </ul>
            @endif
            @if(!empty($brand['app_links']['play_store']) || !empty($brand['app_links']['app_store']))
                <div class="platform-footer-apps">
                    <h2>Get the app</h2>
                    <x-app-store-badges :links="$brand['app_links']" />
                </div>
            @endif
        </div>
        <nav class="platform-footer-column" aria-label="Footer explore links">
            <h2>@pageText('footer.explore_title')</h2>
            <ul>
                <li><a href="{{ route('public.about') }}">About Us</a></li>
                <li><a href="{{ route('public.news') }}">News &amp; Resources</a></li>
                <li><a href="{{ route('public.events') }}">Events</a></li>
                <li><a href="{{ route('public.churches') }}">Church Locator</a></li>
            </ul>
        </nav>
        <nav class="platform-footer-column" aria-label="Footer community links">
            <h2>@pageText('footer.grow_title')</h2>
            <ul>
                <li><a href="{{ route('public.courses') }}">Courses</a></li>
                <li><a href="{{ route('public.life-groups') }}">Life Groups</a></li>
                <li><a href="{{ route('public.prayer') }}">Prayer &amp; Pastoral Support</a></li>
                <li><a href="{{ route('public.donate') }}">Support Youth Ministry</a></li>
            </ul>
        </nav>
        <nav class="platform-footer-column" aria-label="Footer account and support links">
            <h2>@pageText('footer.account_title')</h2>
            <ul>
                @auth
                    <li><a href="{{ route('youth.dashboard') }}">Youth Portal</a></li>
                    <li><a href="{{ route('youth.profile') }}">My Profile</a></li>
                @else
                    <li><a href="{{ route('login') }}">Youth Login</a></li>
                    <li><a href="{{ route('register') }}">Create an Account</a></li>
                @endauth
                <li><a href="{{ route('password.request') }}">Reset Password</a></li>
                <li><a href="{{ route('public.privacy') }}">Privacy Policy</a></li>
                <li><a href="{{ route('account.delete') }}">Delete My Account</a></li>
                @if(!empty($brand['support_email']))
                    <li><a href="mailto:{{ $brand['support_email'] }}">{{ $brand['support_email'] }}</a></li>
                @endif
            </ul>
        </nav>
    </div>
    <div class="platform-footer-bottom">
        <div class="platform-footer-bottom-inner">
            <p>&copy; {{ date('Y') }} @pageText('footer.copyright')</p>
            <p>{{ $brand['short_name'] ?? 'COU Youth Platform' }} &middot; @pageText('footer.motto')</p>
        </div>
    </div>
</footer>
