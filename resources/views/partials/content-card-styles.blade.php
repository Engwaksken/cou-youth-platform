{{-- Styles for partials/content-card. Include once on any page that shows content cards. --}}
<style>
.cc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,18rem),1fr));gap:20px}
.cc-card{position:relative;display:flex;flex-direction:column;overflow:hidden;background:var(--surface,#fff);border:var(--bw,1px) solid var(--edge,var(--border,#e4e0ec));border-radius:var(--r-card,16px);transition:transform .2s ease,box-shadow .2s ease,border-color .2s ease}
.cc-card:hover{transform:translateY(-4px);box-shadow:var(--pop,0 14px 30px rgba(29,21,48,.12));border-color:var(--edge-strong,var(--border-strong,#d6d0e1))}
.cc-card:focus-within{outline:3px solid var(--focus,#ffbf47);outline-offset:3px}
.cc-media{position:relative;aspect-ratio:16/9;background:color-mix(in srgb,var(--primary,#4b2e83) 12%,#fff);overflow:hidden;display:grid;place-items:center}
.cc-media img,.cc-media video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .45s ease}
.cc-card:hover .cc-media img,.cc-card:hover .cc-media video{transform:scale(1.04)}
.cc-media.is-empty{background:linear-gradient(135deg,color-mix(in srgb,var(--primary,#4b2e83) 85%,#000),var(--primary-2,var(--primary,#204f78)))}
.cc-media.is-empty>i{font-size:2.4rem;color:rgba(255,255,255,.55)}
.cc-play{position:absolute;inset:0;margin:auto;width:56px;height:56px;border-radius:50%;display:grid;place-items:center;background:rgba(15,10,30,.62);color:#fff;font-size:1.1rem;backdrop-filter:blur(4px);box-shadow:0 6px 18px rgba(0,0,0,.25);transition:transform .2s ease,background .2s ease}
.cc-play i{margin-left:3px}
.cc-card:hover .cc-play{transform:scale(1.1);background:var(--primary,#4b2e83)}
.cc-type{position:absolute;left:12px;top:12px;padding:4px 10px;border-radius:999px;background:rgba(255,255,255,.94);color:var(--ink,#1d1530);font-size:.74rem;font-weight:800;letter-spacing:.02em;box-shadow:0 2px 8px rgba(0,0,0,.08)}
.cc-body{display:flex;flex-direction:column;gap:8px;padding:16px 18px 18px;flex:1}
.cc-title{margin:0;font-size:1.12rem;line-height:1.3;letter-spacing:-.015em}
.cc-link{color:inherit;text-decoration:none}
.cc-link::after{content:'';position:absolute;inset:0;z-index:1}
.cc-action{position:relative;z-index:2;margin-left:auto;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:var(--primary,#4b2e83);color:#fff !important;font-weight:800;text-decoration:none}
.cc-action:hover,.cc-action:focus-visible{background:var(--secondary,var(--primary,#4b2e83));color:#fff !important}
.cc-action i{font-size:.8em}
.cc-link:focus{outline:none}
.cc-card:hover .cc-link{color:var(--primary,#4b2e83)}
.cc-summary{margin:0;color:var(--muted,#667085);line-height:1.6;font-size:.95rem;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.cc-meta{margin-top:auto;padding-top:8px;display:flex;align-items:center;flex-wrap:wrap;gap:6px 14px;font-size:.82rem;color:var(--muted,#667085)}
.cc-source{align-self:flex-start;display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;background:#f2f4f7;color:#475467;font-size:.74rem;font-weight:700}
.cc-official{background:#dcfce7;color:#166534}
.cc-go{margin-left:auto;font-weight:800;color:var(--primary,#4b2e83)}
.cc-go i{transition:transform .2s ease}
.cc-card:hover .cc-go i{transform:translateX(3px)}
@media (prefers-reduced-motion:reduce){.cc-card,.cc-media img,.cc-media video,.cc-play,.cc-go i{transition:none}.cc-card:hover{transform:none}.cc-card:hover .cc-media img{transform:none}}
</style>
