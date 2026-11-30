{{-- Mailbox styles, shared by the inbox and the compose page. --}}
<style>
.mail{display:grid;grid-template-columns:14rem minmax(0,1fr);gap:18px;align-items:start}
.mail.has-reading{grid-template-columns:14rem minmax(0,.9fr) minmax(0,1.3fr)}
.mail-rail{position:sticky;top:calc(var(--top-h) + 16px)}
.mail-compose{display:inline-flex;align-items:center;gap:12px;padding:16px 24px;border:0;border-radius:18px;background:var(--sun-soft,#fff4cc);color:var(--ink);font-weight:750;font-size:.98rem;cursor:pointer;box-shadow:0 1px 3px rgba(15,23,42,.18);transition:box-shadow .15s ease}
.mail-compose:hover{box-shadow:0 4px 12px rgba(15,23,42,.2)}
.mail-folders{display:grid;gap:2px;margin:16px 0}
.mail-folders a{display:flex;align-items:center;gap:14px;padding:9px 16px;border-radius:0 999px 999px 0;margin-left:-16px;padding-left:28px;font-weight:600;color:var(--ink-soft)}
.mail-folders a:hover{background:var(--surface-soft)}
.mail-folders a.active{background:var(--primary-soft);color:var(--ink);font-weight:800}
.mail-folders i{width:18px;text-align:center}
.mail-count,.mail-total{margin-left:auto;font-size:.8rem}.mail-count{font-weight:800}.mail-total{color:var(--muted);font-weight:600}
.mail-rail-note{font-size:.78rem;line-height:1.45}
.mail-list{padding:0!important;overflow:hidden}
.mail-search{display:flex;align-items:center;gap:10px;margin:10px;padding:4px 14px;border-radius:999px;background:var(--surface-soft)}
.mail-search input{flex:1;min-width:0;border:0!important;background:transparent!important;box-shadow:none!important;padding:8px 0!important}
.mail-search i{color:var(--muted)}
.mail-row{display:grid;grid-template-columns:auto 11rem minmax(0,1fr) auto;gap:12px;align-items:center;padding:10px 16px;border-top:1px solid var(--line);color:var(--ink-soft);font-size:.92rem}
.mail-row:hover{box-shadow:inset 1px 0 0 var(--line),inset -1px 0 0 var(--line),0 1px 3px rgba(15,23,42,.12);position:relative;z-index:1;background:#fff}
.mail-row.unread{background:#fff;color:var(--ink)}.mail-row.unread .mail-who,.mail-row.unread .mail-time{font-weight:800}
.mail-row:not(.unread){background:var(--surface-soft,#f8f8fb)}
.mail-row.current{background:var(--primary-soft)}
.mail-who{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
.mail-snippet{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.mail-snippet strong{font-weight:700}
.mail-time{font-size:.78rem;color:var(--muted);white-space:nowrap}
.mail-avatar{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:var(--primary);color:#fff;font-size:.75rem;font-weight:800}
.mail-avatar.big{width:42px;height:42px;font-size:.9rem}
.has-reading .mail-row{grid-template-columns:auto minmax(0,1fr) auto}.has-reading .mail-snippet{grid-column:2/4;grid-row:2;font-size:.85rem}.has-reading .mail-avatar{grid-row:span 2}
.mail-empty{text-align:center;padding:42px 20px}.mail-empty>i{font-size:2rem;color:var(--primary)}.mail-empty h2{margin:10px 0 4px;font-size:1.1rem}
.mail-pages{padding:10px 16px;border-top:1px solid var(--line)}
.mail-read{padding:20px 24px!important;position:sticky;top:calc(var(--top-h) + 16px)}
.mail-read-tools{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
.mail-back{display:inline-flex;gap:8px;align-items:center;color:var(--ink-soft);font-weight:700;font-size:.9rem}
.mail-icon-btn{width:38px;height:38px;border:0;border-radius:50%;background:none;color:var(--muted);cursor:pointer}.mail-icon-btn:hover{background:var(--coral-soft);color:#b42318}
.mail-read h1{font-size:1.4rem;margin:0 0 16px;letter-spacing:-.02em;line-height:1.25}
.mail-head{display:grid;grid-template-columns:auto 1fr auto;gap:12px;align-items:center;margin-bottom:18px}
.mail-head strong,.mail-head small{display:block}.mail-head small{color:var(--muted)}.mail-head time{font-size:.8rem;color:var(--muted)}
.mail-body{line-height:1.65;color:var(--ink);overflow-wrap:anywhere}
.mail-status{margin-top:20px;font-size:.84rem}
.mail-reply{margin-top:22px;border-radius:999px!important}
@media(max-width:1100px){.mail.has-reading{grid-template-columns:minmax(0,1fr) minmax(0,1.3fr)}.has-reading .mail-rail{display:none}}
@media(max-width:800px){
    .mail,.mail.has-reading{grid-template-columns:1fr}
    .mail-rail{position:static;display:flex;flex-wrap:wrap;gap:10px;align-items:center}.mail-folders{display:flex;margin:0}.mail-folders a{margin:0;padding:8px 14px;border-radius:999px}.mail-rail-note{display:none}
    .has-reading .mail-list{display:none}
    .mail-read{position:static}
    .mail-row{grid-template-columns:auto minmax(0,1fr) auto}.mail-snippet{grid-column:2/4;grid-row:2;font-size:.85rem}.mail-avatar{grid-row:span 2}
}
@media(min-width:801px){.mail-back{display:none}.mail-read-tools{justify-content:flex-end}}
</style>
