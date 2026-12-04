{{-- Base styles the public website pages rely on, for when they open inside the youth portal. --}}
<style>
.portal-content .grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.portal-content .filters{display:flex;gap:10px;margin-bottom:20px;flex-wrap:wrap;padding:12px;background:rgba(255,255,255,.72);border:1px solid var(--line);border-radius:12px}
.portal-content .filters input,.portal-content .filters select{flex:1;min-width:200px;border:1.5px solid var(--line);border-radius:12px;padding:11px 13px;background:#fff;color:var(--ink)}
.portal-content .card h3{margin-top:0}
.portal-content .card img{border-radius:10px;max-width:100%}
.portal-content .container{padding:0;max-width:none}
@media(max-width:1100px){.portal-content .grid{grid-template-columns:1fr 1fr}}
@media(max-width:640px){.portal-content .grid{grid-template-columns:1fr}.portal-content .filters input,.portal-content .filters select{min-width:0}}
</style>
