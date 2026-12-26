(() => {
  const SEL = '[data-og-tooltip],[data-og-tooltip-desc]';
  const DEFAULTS = {
    placement: 'top', align: 'center', offset: 10, flip: true, effect: 'fade', style: 'default', arrow: 'classic',
    size: 'md', trigger: 'hover', delay: 120, hideDelay: 120, duration: 0, timer: false, close: null,
    once: false, onceTtl: 0, interactive: null, highlight: false,
  };
  const prev = OG.tooltip || {};
  const open = new Set();
  const now = () => Date.now();

  function instFor(el) {
    const root = el && el.closest && el.closest('.og-instance');
    return root ? Object.values(OG.instances || {}).find((i) => i.el === root) || null : null;
  }

  function fromAttrs(t) {
    const o = {};
    for (const a of t.attributes) {
      if (!a.name.startsWith('data-og-tooltip')) continue;
      const k = a.name === 'data-og-tooltip' ? 'text' : a.name.slice(16).replace(/-([a-z])/g, (_, c) => c.toUpperCase());
      let v = a.value;
      if (k === 'opts') { try { Object.assign(o, JSON.parse(v)); } catch (e) {  } continue; }
      if (v === 'true' || v === '') v = k === 'text' ? '' : true;
      else if (v === 'false') v = false;
      else if (/^-?\d+(\.\d+)?$/.test(v) && k !== 'text') v = Number(v);
      o[k] = v;
    }
    if (typeof o.close === 'string') o.close = o.close.split(/[\s,]+/).filter(Boolean);
    if (o.descFrom) { const src = document.querySelector(o.descFrom); if (src) o.desc = src.innerHTML; }
    return o;
  }

  function resolve(cfg, inst) {
    const d = (inst && inst.config && inst.config.components && inst.config.components.tooltip) || {};
    const c = { ...DEFAULTS, ...(OG.tooltip.defaults || {}), ...d, ...cfg };
    if (!c.close) c.close = c.trigger === 'hover' || c.trigger === 'focus' ? ['leave'] : ['outside', 'esc'];
    c.close = [].concat(c.close);
    if (c.duration > 0 && !c.close.includes('time')) c.close.push('time');
    if (c.interactive == null) c.interactive = !!(c.footer || c.toolbar || c.close.includes('button') || c.trigger !== 'hover');
    return c;
  }

  const onceKey = (c, t) => 'tooltip.once.' + (c.once === true ? (t.id || c.text || 'x') : c.once);
  function seen(c, t) {
    if (!c.once) return false;
    const at = OG.cache.local.get(onceKey(c, t));
    return at != null && (!(c.onceTtl > 0) || now() - at < c.onceTtl);
  }

  function reposition(h) {
    if (!h.target.isConnected) return hide(h);
    const r = h.target.getBoundingClientRect();
    const pos = OG.tooltipPosition.compute(r, { w: h.el.offsetWidth, h: h.el.offsetHeight }, h.cfg);
    OG.tooltipRender.place(h.el, pos);
  }

  function arm(h) {
    clearTimeout(h.tTime);
    if (!(h.cfg.duration > 0)) return;
    h.left = h.cfg.duration;
    h.started = now();
    h.tTime = setTimeout(() => { h.target._ogTipDone = true; hide(h); }, h.left);
    OG.tooltipRender.timer(h.el, h.left);
  }

  async function show(target, cfg = {}, inst) {
    if (!target) return null;
    inst = inst || instFor(target);
    const c = resolve(cfg, inst);
    if (seen(c, target)) return null;
    if (target._ogTip) { clearTimeout(target._ogTip.tHide); return target._ogTip; }
    const el = OG.tooltipRender.build({ ...c, footer: null, toolbar: null }, inst);
    const h = { el, target, cfg: c, inst, anchor: c.at ? document.querySelector(c.at) : null };
    if (h.anchor) h.target = h.anchor;
    target._ogTip = h;
    h.target._ogTip = h;
    el.style.visibility = 'hidden';
    document.body.appendChild(el);
    if (c.footer || c.toolbar) await OG.tooltipRender.fill(el, c, inst);
    reposition(h);
    el.style.visibility = '';
    requestAnimationFrame(() => el.classList.add('is-in'));
    if (c.once) OG.cache.local.set(onceKey(c, target), now());
    if (c.highlight) h.target.classList.add('og-tip-target');
    h.target.setAttribute('aria-describedby', el.id);
    wire(h);
    arm(h);
    open.add(h);
    if (typeof c.onShow === 'function') c.onShow(h);
    return h;
  }

  function wire(h) {
    const c = h.cfg;
    h.onMove = () => { cancelAnimationFrame(h.raf); h.raf = requestAnimationFrame(() => reposition(h)); };
    window.addEventListener('scroll', h.onMove, true);
    window.addEventListener('resize', h.onMove);
    if (c.close.includes('outside')) {
      h.onOut = (e) => { if (!h.el.contains(e.target) && !h.target.contains(e.target) && !(h.src && h.src.contains(e.target))) hide(h); };
      setTimeout(() => document.addEventListener('pointerdown', h.onOut, true), 0);
    }
    if (c.close.includes('esc')) { h.onKey = (e) => { if (e.key === 'Escape') hide(h); }; document.addEventListener('keydown', h.onKey); }
    h.el.addEventListener('click', (e) => { if (e.target.closest('.og-tip-x')) hide(h); });
    if (c.interactive) {
      h.el.addEventListener('pointerenter', () => {
        clearTimeout(h.tHide);
        if (h.tTime) { clearTimeout(h.tTime); h.left -= now() - h.started; h.el.classList.add('is-paused'); }
      });
      h.el.addEventListener('pointerleave', () => {
        h.el.classList.remove('is-paused');
        if (h.left > 0 && c.duration > 0) { h.started = now(); h.tTime = setTimeout(() => hide(h), h.left); }
        if (c.close.includes('leave')) h.tHide = setTimeout(() => hide(h), c.hideDelay);
      });
    }
  }

  function hide(h) {
    if (!h || h.gone) return;
    h.gone = true;
    [h.tTime, h.tHide, h.tShow].forEach(clearTimeout);
    window.removeEventListener('scroll', h.onMove, true);
    window.removeEventListener('resize', h.onMove);
    if (h.onOut) document.removeEventListener('pointerdown', h.onOut, true);
    if (h.onKey) document.removeEventListener('keydown', h.onKey);
    h.target.classList.remove('og-tip-target');
    h.target.removeAttribute('aria-describedby');
    [h.target, h.src].forEach((t) => { if (t && t._ogTip === h) t._ogTip = null; });
    open.delete(h);
    h.el.classList.remove('is-in');
    h.el.classList.add('is-out');
    const fx = h.cfg.effect === 'none' ? 0 : 160;
    setTimeout(() => h.el.remove(), fx);
    if (typeof h.cfg.onHide === 'function') h.cfg.onHide(h);
  }

  function handle(type, t, e) {
    const cfg = fromAttrs(t);
    const trigger = cfg.trigger || (OG.tooltip.defaults || {}).trigger || 'hover';
    if (type === 'click') {
      if (trigger !== 'click') return;
      if (t._ogTip) return hide(t._ogTip);
      return show(t, cfg).then((h) => { if (h) h.src = t; });
    }
    if (trigger !== 'hover' && !(trigger === 'focus' && type === 'focusin')) return;
    if (type === 'focusin' && trigger === 'hover' && !t.matches(':focus-visible')) return;
    if (t._ogTip || t._ogTipDone) { if (t._ogTip) clearTimeout(t._ogTip.tHide); return; }
    clearTimeout(t._ogTipWait);
    t._ogTipWait = setTimeout(() => show(t, cfg), cfg.delay != null ? cfg.delay : DEFAULTS.delay);
    const leave = (ev) => {
      if (ev.relatedTarget && t.contains(ev.relatedTarget)) return;
      t.removeEventListener(type === 'focusin' ? 'focusout' : 'pointerout', leave);
      clearTimeout(t._ogTipWait);
      t._ogTipDone = false;
      const h = t._ogTip;
      if (h && h.cfg.close.includes('leave') && !(ev.relatedTarget && h.el.contains(ev.relatedTarget))) {
        h.tHide = setTimeout(() => hide(h), h.cfg.hideDelay);
      }
    };
    t.addEventListener(type === 'focusin' ? 'focusout' : 'pointerout', leave);
  }

  const listen = (ev) => (e) => { const t = e.target.closest && e.target.closest(SEL); if (t) handle(ev, t, e); };
  if (!prev._wired) ['pointerover', 'focusin', 'click'].forEach((ev) => document.addEventListener(ev, listen(ev), true));

  OG.tooltip = {
    _real: true, _wired: true, _handle: handle, _resolve: resolve, _reposition: reposition, _arm: arm,
    defaults: prev.defaults || {},
    show, hide,
    hideAll() { [...open].forEach(hide); },
    attach(el, cfg = {}) {
      el.setAttribute('data-og-tooltip', cfg.text || '');
      el.setAttribute('data-og-tooltip-opts', JSON.stringify({ ...cfg, text: undefined }));
      return el;
    },
    tour: (...a) => OG.tooltipTour.start(...a),
  };
})();
