<style>
.ci-grid{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:18px;align-items:start}
.ci-scan{display:grid;gap:14px}
.ci-flash{display:flex;gap:10px;align-items:center;padding:14px 16px;border-radius:12px;font-weight:700;font-size:1.02rem}
.ci-good{background:#dcfce7;color:#166534}.ci-warn{background:#fffaeb;color:#b54708}.ci-bad{background:#fee4e2;color:#b42318}
.ci-camera{position:relative;border-radius:14px;overflow:hidden;background:#000;aspect-ratio:4/3}
.ci-camera video{width:100%;height:100%;object-fit:cover;display:block}
.ci-frame{position:absolute;inset:18%;border:3px solid rgba(255,255,255,.85);border-radius:16px;box-shadow:0 0 0 999px rgba(0,0,0,.35)}
.ci-scan-btn{justify-content:center;min-height:52px;font-size:1.05rem}
.ci-hint{margin:0;font-size:.88rem}
.ci-form label{font-weight:700}
.ci-row{display:flex;gap:8px;margin-top:6px}
.ci-row input{flex:1;font:700 1.15rem ui-monospace,Menlo,Consolas,monospace;letter-spacing:.12em;text-transform:uppercase}
.ci-count strong{font-size:2.4rem;line-height:1;display:block}
.ci-count span{color:var(--muted)}
.ci-bar{height:10px;border-radius:99px;background:#eef2f7;overflow:hidden;margin:12px 0 18px}
.ci-bar i{display:block;height:100%;background:var(--primary)}
.ci-recent{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.ci-recent li{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid var(--border,#e5e7eb)}
.ci-ticket{max-width:640px;display:grid;gap:16px}
.ci-person{display:flex;gap:14px;align-items:center}
.ci-person strong{display:block;font-size:1.3rem}
.ci-person span{color:var(--muted);font-size:.9rem}
.ci-avatar{width:56px;height:56px;border-radius:50%;display:grid;place-items:center;background:var(--primary);color:#fff;font-size:1.4rem;font-weight:800}
.ci-big{width:100%;justify-content:center;min-height:56px;font-size:1.1rem}
@media(max-width:900px){.ci-grid{grid-template-columns:1fr}.ci-row{flex-direction:column}}
</style>
