<style>
    .verify-page{min-height:calc(100vh - 160px);display:flex;align-items:center;justify-content:center;padding:42px 20px;background:var(--paper,#f8f7fc)}
    .verify-card{width:min(100%,460px);background:#fff;border:var(--bw,1px) solid var(--edge,#e6e7ec);border-radius:26px;padding:30px;box-shadow:var(--pop,0 18px 50px rgba(16,24,40,.08))}
    .verify-icon{width:64px;height:64px;margin:0 auto 14px;border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:1.6rem;background:var(--sun,#fde68a);color:var(--ink,#182230);border:var(--bw,1px) solid var(--edge,#e6e7ec)}
    .verify-card h1{font-family:var(--font-display,inherit);font-size:clamp(1.5rem,5vw,1.9rem);margin:0 0 6px;text-align:center;color:var(--ink,#182230);letter-spacing:-.02em}
    .verify-lead{margin:0 0 20px;text-align:center;color:var(--ink-soft,#475467);line-height:1.5}
    .verify-form{display:grid;gap:14px}
    .verify-form label{font-weight:700;font-size:.92rem;color:#344054}
    .verify-form input[type=text],.verify-form input[type=tel]{width:100%;min-height:var(--control-height,46px);padding:8px 14px;border:1.5px solid var(--line,#d0d5dd);border-radius:14px;font:inherit;background:#fff}
    .verify-form input:focus{outline:none;border-color:var(--edge-strong,#4b2e83);box-shadow:0 0 0 4px var(--sun-soft,rgba(75,46,131,.15))}
    .verify-code{letter-spacing:.5em;text-align:center;font-size:1.4rem!important;font-weight:800}
    .verify-btn{width:100%;min-height:var(--control-height,46px);justify-content:center;border-radius:999px!important;font-weight:800}
    .verify-link{background:none;border:0;padding:0;color:var(--primary,#4b2e83);font:inherit;font-weight:700;cursor:pointer;text-decoration:underline}
    .verify-link:disabled{color:#98a2b3;cursor:default;text-decoration:none}
    .verify-row{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;font-size:.9rem;color:#475467}
    .verify-alert{padding:12px 14px;border-radius:14px;margin-bottom:16px;font-size:.92rem;display:flex;gap:10px}
    .verify-alert.error{border:1px solid #fecaca;background:#fef2f2;color:#991b1b}
    .verify-alert.info{border:1px solid #bfdbfe;background:#eff6ff;color:#1e3a8a}
    .verify-divider{display:flex;align-items:center;gap:12px;margin:20px 0 14px;color:#98a2b3;font-size:.82rem}
    .verify-divider::before,.verify-divider::after{content:'';height:1px;flex:1;background:#eaecf0}
    .verify-status{min-height:1.2em;margin:8px 0 0;color:#b42318;font-size:.88rem;text-align:center}
    .verify-note{margin:18px 0 0;font-size:.85rem;color:#667085;text-align:center;line-height:1.5}
    .verify-check{display:flex;gap:10px;align-items:flex-start;font-weight:400!important;line-height:1.45}
    .verify-check input{margin-top:3px;width:18px;height:18px;accent-color:var(--primary,#4b2e83)}
    @media (max-width:560px){.verify-page{align-items:flex-start;padding:24px 14px 36px}.verify-card{padding:24px 18px}}
</style>
