OG.tooltipTour = (() => {
  const esc = (s) => OG.tooltipRender.esc(s);

  function start(steps, opts = {}) {
    const list = (steps || []).filter((s) => s && s.target);
    const inst = opts.inst || null;
    const L = { back: 'Back', next: 'Next', done: 'Done', ...(opts.labels || {}) };
    const t = (s) => (inst && String(s).indexOf('{{') !== -1 ? inst.t(s) : s);
    let i = -1, h = null, done = false;

    const nav = (n) => `<div class="og-tip-tour">`
      + `<span class="og-tip-count">${n + 1} / ${list.length}</span>`
      + (n > 0 ? `<button type="button" class="og-btn og-btn-ghost og-btn-sm" data-tip-act="prev">${esc(t(L.back))}</button>` : '')
      + `<button type="button" class="og-btn og-btn-primary og-btn-sm" data-tip-act="${n === list.length - 1 ? 'done' : 'next'}">`
      + `${esc(t(n === list.length - 1 ? L.done : L.next))}</button></div>`;

    const cfgFor = (n) => ({
      effect: 'scale', highlight: true, ...opts, ...list[n],
      trigger: 'manual', interactive: true, close: opts.close || ['esc', 'button'],
      footer: nav(n), target: undefined, onHide: () => { if (!done && h && h.gone && !h._moving) finish(); },
    });

    const el = (n) => (typeof list[n].target === 'string' ? document.querySelector(list[n].target) : list[n].target);

    async function go(n) {
      if (n < 0 || n >= list.length || done) return;
      const target = el(n);
      if (!target) return go(n > i ? n + 1 : n - 1);
      const first = !h;
      i = n;
      target.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
      await new Promise((r) => setTimeout(r, first ? 0 : 60));
      const cfg = OG.tooltip._resolve(cfgFor(n), inst);
      if (first || opts.move === 'fade' || opts.move === 'none') {
        if (h) { h._moving = true; OG.tooltip.hide(h); await new Promise((r) => setTimeout(r, opts.move === 'none' ? 0 : 160)); }
        h = await OG.tooltip.show(target, cfg, inst);
        if (h) h.el.addEventListener('click', act);
      } else {
        h.target.classList.remove('og-tip-target');
        h.target.removeAttribute('aria-describedby');
        if (h.target._ogTip === h) h.target._ogTip = null;
        h.target = target;
        target._ogTip = h;
        h.cfg = cfg;
        h.el.classList.add('og-tip-glide');
        await OG.tooltipRender.fill(h.el, cfg, inst);
        OG.tooltip._reposition(h);
        if (cfg.highlight) target.classList.add('og-tip-target');
        target.setAttribute('aria-describedby', h.el.id);
        OG.tooltip._arm(h);
      }
      if (typeof opts.onStep === 'function') opts.onStep(n, list[n]);
    }

    function act(e) {
      const b = e.target.closest('[data-tip-act]');
      if (!b) return;
      const a = b.dataset.tipAct;
      if (a === 'next') go(i + 1);
      else if (a === 'prev') go(i - 1);
      else finish();
    }

    function finish() {
      if (done) return;
      done = true;
      if (h && !h.gone) OG.tooltip.hide(h);
      if (typeof opts.onEnd === 'function') opts.onEnd(i);
    }

    go(opts.startAt || 0);
    return { next: () => go(i + 1), prev: () => go(i - 1), go, end: finish, get index() { return i; } };
  }

  return { start };
})();
