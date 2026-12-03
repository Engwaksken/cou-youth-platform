@once
<style>
.pager{display:flex;align-items:center;justify-content:space-between;gap:10px 16px;flex-wrap:wrap;margin:0;padding:0}
.pager-summary{margin:0;color:#667085;font-size:.875rem}
.pager-summary strong{color:#182230;font-weight:700}
.pager-links{display:flex;align-items:center;gap:6px;flex-wrap:wrap;list-style:none;margin:0;padding:0}
.pager-links li{margin:0;padding:0;list-style:none}
.pager-link{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-width:38px;height:38px;padding:0 12px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;color:#344054;font-weight:700;font-size:.875rem;line-height:1;text-decoration:none;transition:background .15s ease,border-color .15s ease,color .15s ease}
a.pager-link:hover,a.pager-link:focus-visible{border-color:var(--primary,#4b2e83);color:var(--primary,#4b2e83);background:#f7f4fb}
a.pager-link:focus-visible{outline:3px solid rgba(75,46,131,.25);outline-offset:1px}
.pager-link.is-current{background:var(--primary,#4b2e83);border-color:var(--primary,#4b2e83);color:#fff}
.pager-link.is-disabled{color:#98a2b3;background:#f9fafb;cursor:not-allowed}
.pager-link i{font-size:.75rem}
.pager-gap{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:38px;color:#667085;font-weight:700}
@media (max-width:560px){.pager{justify-content:center}.pager-summary{width:100%;text-align:center}.pager-word{display:none}.pager-link{min-width:36px;height:36px;padding:0 10px}}
</style>
@endonce
