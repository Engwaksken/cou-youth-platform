@once
<style>
.viz-card{--viz-series:#257de0;--viz-ink:#191919;--viz-ink-2:#666666;--viz-grid:#e7e7e7;--viz-base:#c2c2c2;margin:0;display:flex;flex-direction:column;gap:12px;min-width:0}
.viz-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.viz-head h3{margin:0;font-size:1rem;color:var(--viz-ink)}
.viz-head p{margin:4px 0 0;color:var(--viz-ink-2);font-size:.8rem}
.viz-total{font-size:1.15rem;color:var(--viz-ink);white-space:nowrap}
.viz-empty{margin:18px 0;color:var(--viz-ink-2);text-align:center}
.viz-plot{position:relative;height:180px;margin:14px 0 0 34px}
.viz-grid span{position:absolute;left:0;right:0;border-top:1px solid var(--viz-grid)}
.viz-grid span:last-child{border-top-color:var(--viz-base)}
.viz-grid em{position:absolute;right:calc(100% + 6px);top:-.55em;font-style:normal;font-size:.68rem;color:var(--viz-ink-2);font-variant-numeric:tabular-nums}
.viz-bars{position:absolute;inset:0;display:grid;grid-template-columns:repeat(var(--cols),1fr);gap:6px;align-items:end}
.viz-col{position:relative;height:100%;display:flex;align-items:flex-end;justify-content:center;outline:none;cursor:default}
.viz-col::before{content:"";position:absolute;inset:0;border-radius:6px}
.viz-col:hover::before,.viz-col:focus-visible::before{background:rgba(37,125,224,.07)}
.viz-col:focus-visible{box-shadow:0 0 0 2px var(--viz-series);border-radius:6px}
.viz-bar{position:relative;width:min(70%,28px);background:var(--viz-series);border-radius:4px 4px 0 0}
.viz-direct{position:absolute;bottom:calc(100% + 3px);left:50%;transform:translateX(-50%);font-size:.7rem;color:var(--viz-ink);white-space:nowrap}
.viz-axis{display:grid;grid-template-columns:repeat(var(--cols),1fr);gap:6px;margin-left:34px;font-size:.7rem;color:var(--viz-ink-2);text-align:center}
.viz-axis span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.viz-tip{position:absolute;bottom:calc(100% + 8px);left:50%;transform:translateX(-50%);z-index:5;display:none;flex-direction:column;gap:2px;padding:7px 10px;border-radius:8px;background:#191919;color:#efefef;font-size:.72rem;line-height:1.3;white-space:nowrap;pointer-events:none;box-shadow:0 6px 18px rgba(0,0,0,.18)}
.viz-tip strong{font-size:.82rem;color:#fff}
.viz-col .viz-tip{bottom:auto;top:8px}
.viz-col:hover .viz-tip,.viz-col:focus-visible .viz-tip,.viz-seg:hover .viz-tip,.viz-seg:focus-visible .viz-tip{display:flex}
.viz-legend{list-style:none;display:flex;flex-wrap:wrap;gap:6px 16px;margin:0;padding:0;font-size:.78rem;color:var(--viz-ink-2)}
.viz-legend li{display:flex;align-items:center;gap:6px}.viz-legend i{width:12px;height:12px;border-radius:3px}
.viz-legend span{color:var(--viz-ink);font-weight:700}
.viz-stack-list{display:grid;gap:10px}
.viz-stack-row{display:grid;grid-template-columns:minmax(90px,30%) minmax(0,1fr) 40px;gap:10px;align-items:center}
.viz-stack-label{font-size:.8rem;font-weight:600;color:var(--viz-ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.viz-stack{display:flex;gap:2px;height:16px}
.viz-seg{position:relative;flex-basis:0;min-width:4px;outline:none}
.viz-seg:first-child{border-radius:4px 0 0 4px}.viz-seg:last-child{border-radius:0 4px 4px 0}.viz-seg:only-child{border-radius:4px}
.viz-seg:focus-visible{box-shadow:0 0 0 2px #fff,0 0 0 4px var(--viz-ink)}
.viz-stack-total{font-size:.78rem;color:var(--viz-ink-2);text-align:right;font-variant-numeric:tabular-nums}
.viz-table summary{cursor:pointer;font-size:.75rem;color:var(--viz-ink-2);font-weight:600}
.viz-table-wrap{overflow-x:auto;margin-top:8px;border:1px solid var(--viz-grid);border-radius:10px}
.viz-table table{width:100%;min-width:0;border-collapse:collapse;font-size:.8rem;font-variant-numeric:tabular-nums}
.viz-table th,.viz-table td{padding:8px 12px;text-align:left;vertical-align:middle;border-bottom:1px solid var(--viz-grid)}
.viz-table th{font-size:.7rem;white-space:nowrap}
.viz-table tbody tr:last-child td{border-bottom:0}
.viz-table tfoot td{border-top:1px solid var(--viz-base);border-bottom:0;font-weight:700;background:#fafafa}
.viz-table .num{text-align:right;white-space:nowrap}
.viz-table td:first-child{overflow-wrap:anywhere}
.viz-tabs{margin-top:16px}
.viz-tabs>.tabs{margin:0 0 12px}
.viz-tabs>.tab-panel>.viz-card{margin:0}
.viz-chart-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-top:16px}
.viz-chart-grid .viz-wide{grid-column:1/-1}
@media(forced-colors:active){.viz-bar,.viz-seg{forced-color-adjust:none;border:1px solid CanvasText}}
@media(max-width:600px){.viz-stack-row{grid-template-columns:1fr 40px}.viz-stack-label{grid-column:1/-1}.viz-plot{height:150px}}
</style>
@endonce
