{{-- The heading and body fonts chosen in Admin > Settings > Appearance, for pages outside
     the public site and youth portal (which set them in their own themes). --}}
@php
    try {
        $brandLook = app(\App\Services\Branding\AppearanceService::class)->data();
    } catch (\Throwable) {
        $brandLook = null;
    }
@endphp
@if($brandLook)
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ $brandLook['fonts_url'] }}" rel="stylesheet">
<style>
:root{
    --font-display:'{{ $brandLook['heading_font'] }}',ui-sans-serif,system-ui,sans-serif;
    --font-body:'{{ $brandLook['body_font'] }}',ui-sans-serif,system-ui,-apple-system,'Segoe UI',sans-serif;
    /* Tailwind's base font, so anything styled by app.css uses the brand font too. */
    --font-sans:var(--font-body);--default-font-family:var(--font-body);
}
html,body{font-family:var(--font-body)}
button,input,select,textarea,optgroup{font-family:inherit}
h1,h2,h3,h4,h5,h6,legend,.brand,.brand-text,.page-head h1,.side-brand-copy strong,.stat-card strong,.viz-total,.modal-head h2,.display{font-family:var(--font-display)}
body.dyslexia{font-family:Verdana,Tahoma,sans-serif}
</style>
@endif
