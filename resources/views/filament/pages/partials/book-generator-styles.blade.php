{{-- Filament ships a fixed set of utility classes, so these pages bring their own. --}}
<style>
    .bg-wrap{--line:#e2e5ec;--soft:#f6f7fb;--card:#fff;--ink:#1e2433;--mute:#667085;--brand:#4f46e5;--brand-soft:#eef0ff;--ok:#15803d;--warn:#b45309;--bad:#b91c1c;color:var(--ink);display:grid;gap:1.25rem}
    .dark .bg-wrap{--line:#343b4a;--soft:#1b2130;--card:#141925;--ink:#e8ebf2;--mute:#9aa4b8;--brand:#8b8cff;--brand-soft:#262b52;--ok:#4ade80;--warn:#fbbf24;--bad:#f87171}
    .bg-card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:1.25rem;scroll-margin-top:6rem;min-width:0}
    .bg-card.lit{outline:3px solid var(--brand);outline-offset:3px}
    .bg-h{display:flex;align-items:center;gap:.6rem;font-weight:650;font-size:1rem;margin:0 0 .9rem}
    .bg-n{display:inline-grid;place-items:center;width:1.6rem;height:1.6rem;border-radius:50%;background:var(--brand);color:#fff;font-size:.8rem;flex:none}
    .dark .bg-n{color:#10131f}
    .bg-req{color:var(--bad)}
    .bg-grid{display:grid;gap:.75rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr))}
    .bg-pick{position:relative;text-align:left;background:var(--card);border:1.5px solid var(--line);border-radius:11px;padding:.85rem 1rem;font-weight:550;display:flex;align-items:center;gap:.65rem;cursor:pointer;min-height:3.4rem;transition:border-color .12s,background .12s}
    .bg-pick:hover{border-color:var(--brand)}
    .bg-pick:focus-visible,.bg-btn:focus-visible{outline:2px solid var(--brand);outline-offset:2px}
    .bg-pick.on{border-color:var(--brand);background:var(--brand-soft)}
    .bg-pick input{position:absolute;opacity:0;pointer-events:none}
    .bg-pick:has(input:focus-visible){outline:2px solid var(--brand);outline-offset:2px}
    .bg-covers{display:grid;gap:.75rem;grid-template-columns:repeat(auto-fill,minmax(130px,1fr))}
    .bg-cov{flex-direction:column;align-items:flex-start;gap:.3rem;padding:.6rem;font-size:.88rem}
    .bg-cov img,.bg-any{width:100%;height:auto;aspect-ratio:2/3;border-radius:6px;margin-bottom:.25rem;object-fit:cover}
    .bg-any{display:grid;place-items:center;font-size:2.4rem;background:var(--soft)}
    .bg-emoji{font-size:1.35rem;line-height:1}
    .bg-badge{font-size:.7rem;font-weight:600;background:var(--brand);color:#fff;border-radius:99px;padding:.12rem .55rem;margin-left:auto}
    .dark .bg-badge{color:#10131f}
    .bg-wrap label.t{display:block;font-size:.86rem;font-weight:600;margin-bottom:.35rem}
    .bg-in{width:100%;background-color:var(--card);color:var(--ink);border:1px solid var(--line);border-radius:9px;padding:.55rem .75rem;font-size:.92rem}
    select.bg-in{padding-right:2.4rem}
    .bg-in:focus{border-color:var(--brand);box-shadow:0 0 0 1px var(--brand);outline:none}
    .bg-help{font-size:.82rem;color:var(--mute);margin-top:.4rem;line-height:1.5}
    .bg-err{font-size:.84rem;color:var(--bad);margin-top:.4rem}
    .bg-btn{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;border-radius:9px;padding:.55rem .95rem;font-size:.88rem;font-weight:600;border:1px solid var(--line);background:var(--card);color:var(--ink);cursor:pointer}
    .bg-btn:hover{border-color:var(--brand)}
    .bg-btn.go{background:var(--brand);border-color:var(--brand);color:#fff}
    .dark .bg-btn.go{color:#10131f}
    .bg-btn:disabled{opacity:.6;cursor:wait}
    .bg-row{display:flex;flex-wrap:wrap;gap:.6rem;align-items:center}
    .bg-idea{border:1px solid var(--line);border-radius:11px;padding:1rem;display:flex;flex-direction:column;gap:.5rem;background:var(--soft);font-size:.88rem;line-height:1.5}
    .bg-idea b{font-size:.96rem}
    .bg-idea a{color:var(--brand);text-decoration:underline;overflow-wrap:anywhere}
    .bg-note{border:1px solid var(--warn);border-radius:11px;padding:.8rem 1rem;font-size:.88rem}
    .bg-note a{text-decoration:underline}
    .bg-seg{display:inline-flex;flex-wrap:wrap;border:1px solid var(--line);border-radius:10px;padding:3px;gap:3px;background:var(--soft)}
    .bg-seg button{padding:.5rem 1.05rem;border-radius:8px;font-size:.88rem;font-weight:600;color:var(--mute)}
    .bg-seg button.on{background:var(--brand);color:#fff}
    .dark .bg-seg button.on{color:#10131f}
    .bg-sample{font-size:1.15rem;font-weight:400;line-height:1.35}
    .bg-bar{height:.6rem;border-radius:99px;background:var(--line);overflow:hidden}
    .bg-bar i{display:block;height:100%;background:var(--brand);border-radius:99px;transition:width .5s}
    .bg-list{display:grid;gap:.1rem}
    .bg-line{display:flex;gap:.8rem;align-items:center;padding:.6rem .2rem;border-top:1px solid var(--line);font-size:.9rem;min-width:0}
    .bg-line:first-child{border-top:0}
    .bg-line .grow{flex:1;min-width:0;overflow-wrap:anywhere}
    .bg-tag{font-size:.74rem;font-weight:650;border-radius:99px;padding:.15rem .6rem;border:1px solid currentColor;white-space:nowrap}
    .bg-pass{color:var(--ok)}.bg-warn{color:var(--warn)}.bg-fail{color:var(--bad)}.bg-info{color:var(--mute)}
    .bg-split{display:grid;gap:1.25rem;grid-template-columns:minmax(0,1fr)}
    @media(min-width:900px){.bg-split{grid-template-columns:250px minmax(0,1fr)}}
    .bg-cover{width:100%;max-width:250px;border-radius:6px;box-shadow:0 8px 24px rgba(0,0,0,.22)}
    .bg-tour{position:fixed;z-index:60;right:1.25rem;bottom:1.25rem;width:min(360px,calc(100vw - 2.5rem));background:var(--card);border:1px solid var(--brand);border-radius:14px;padding:1.1rem;box-shadow:0 14px 40px rgba(0,0,0,.28);font-size:.9rem;line-height:1.5}
    .bg-sub{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr))}
    /* Many header buttons: below the title instead of off the page */
    .fi-header{flex-wrap:wrap}.fi-header .fi-ac{flex-wrap:wrap}.fi-header>div:last-child{flex-shrink:1;min-width:0}
</style>
