@props(['links' => []])

{{-- Google Play / App Store buttons. Each shows only when its link is set. --}}
@if(!empty($links['play_store']) || !empty($links['app_store']))
<div {{ $attributes->merge(['class' => 'app-store-badges']) }}>
    @if(!empty($links['play_store']))
        <a class="app-store-badge" href="{{ $links['play_store'] }}" target="_blank" rel="noopener">
            <i class="fab fa-google-play" aria-hidden="true"></i>
            <span><small>Get it on</small><strong>Google Play</strong></span>
        </a>
    @endif
    @if(!empty($links['app_store']))
        <a class="app-store-badge" href="{{ $links['app_store'] }}" target="_blank" rel="noopener">
            <i class="fab fa-apple" aria-hidden="true"></i>
            <span><small>Download on the</small><strong>App Store</strong></span>
        </a>
    @endif
</div>
@once
<style>
.app-store-badges{display:flex;flex-wrap:wrap;gap:10px}
.app-store-badge{display:inline-flex;align-items:center;gap:10px;min-height:2.75rem;padding:7px 14px 7px 12px;border-radius:10px;background:#000;color:#fff!important;border:1px solid #6b6b6b;text-decoration:none;line-height:1.1}
.app-store-badge:hover{background:#1f1f1f}
.app-store-badge:focus-visible{outline:3px solid #ffbf47;outline-offset:3px}
.app-store-badge i{font-size:1.45rem;width:1.5rem;text-align:center}
.app-store-badge small{display:block;font-size:.66rem;font-weight:500;opacity:.85;margin:0;color:inherit}
.app-store-badge strong{display:block;font-size:1rem;font-weight:700}
</style>
@endonce
@endif
