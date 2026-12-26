OG.toast = (function () {
  const containers = {};
  const state = { active: [], queue: [], max: 5 };
  const ICON = { success: '✓', error: '✕', warning: '⚠', info: 'ℹ' };
  const TYPES = /og-toast-(success|error|warning|info|neutral)\b/;

  const DURATION = { error: 10000, warning: 7000, _: 3000 };
  const durationFor = (type) => DURATION[type] || DURATION._;

  function instDefaults(inst) {
    const i = inst || Object.values(OG.instances || {})[0];
    return (i && i.config && i.config.components && i.config.components.toast) || {};
  }

  const EDGES = ['top', 'right', 'bottom', 'left'];
  const len = (v) => (typeof v === 'number' ? v + 'px' : String(v));

  function container(position, inst, offset) {
    const key = position + (offset ? '|' + JSON.stringify(offset) : '');
    if (containers[key]) return containers[key];
    const el = document.createElement('div');
    el.className = 'og-instance og-toast-container og-toast-' + position;
    const root = (inst && (inst.root || inst.el)) || document.querySelector('.og-instance');
    if (root) { if (root.dataset.theme) el.dataset.theme = root.dataset.theme;
                if (root.dataset.mode)  el.dataset.mode  = root.dataset.mode;
                if (root.dataset.ogSlug) el.dataset.ogSlug = root.dataset.ogSlug; }
    if (offset) EDGES.forEach((e) => { if (offset[e] != null) el.style.setProperty('--og-toast-off-' + e, len(offset[e])); });
    document.body.appendChild(el);
    return (containers[key] = el);
  }

  const fill = (el) => el.querySelector('.og-toast-bar-fill');
  function setFill(el, pct) { const f = fill(el); if (!f) return; f.classList.remove('og-toast-bar-stripes'); f.style.width = Math.max(0, Math.min(100, pct)) + '%'; }
  function setStripes(el)   { const f = fill(el); if (!f) return; f.style.width = '100%'; f.classList.add('og-toast-bar-stripes'); }

  function schedule(el, ms) { clearTimeout(el._t); if (ms > 0) el._t = setTimeout(() => remove(el), ms); }

  function remove(el) {
    if (!el || el._out) return;
    el._out = true; clearTimeout(el._t);
    el.classList.remove('og-toast-show');
    setTimeout(() => {
      el.remove();
      state.active = state.active.filter(t => t !== el);
      if (state.queue.length) { const q = state.queue.shift(); display(q.message, q.cfg); }
    }, 260);
  }

  function handle(el, cfg) {
    const setType = (type) => {
      el.className = TYPES.test(el.className) ? el.className.replace(TYPES, 'og-toast-' + type) : el.className + ' og-toast-' + type;
      const ic = el.querySelector('.og-toast-icon'); if (ic) ic.textContent = ICON[type] || '';
    };
    const api = {
      el,
      update(msg) { const m = el.querySelector('.og-toast-message'); if (m) m.textContent = msg == null ? '' : String(msg); return api; },
      set(pct, msg) { setFill(el, pct); if (msg != null) api.update(msg); if (pct >= 100 && cfg.autoComplete !== false) api.resolve('success'); return api; },
      stripes(msg) { setStripes(el); if (msg != null) api.update(msg); return api; },
      resolve(type = 'success', msg) {
        clearTimeout(el._t);
        setType(type);
        const f = fill(el); if (f) { f.classList.remove('og-toast-bar-stripes'); f.style.width = '100%'; }
        if (msg != null) api.update(msg);
        if (cfg.onComplete) { try { cfg.onComplete(api, type); } catch (e) { console.error('[OG] toast onComplete:', e); } }
        schedule(el, cfg.doneDuration != null ? cfg.doneDuration : durationFor(type));
        return api;
      },
      success(msg) { return api.resolve('success', msg); },
      error(msg)   { return api.resolve('error', msg); },
      close() { remove(el); }
    };
    return api;
  }

  function display(message, cfg) {
    const c = container(cfg.position, cfg.inst, cfg.offset);
    const el = document.createElement('div');
    el.className = 'og-toast og-toast-' + cfg.type;
    el.innerHTML =
      '<span class="og-toast-icon"></span>' +
      '<div class="og-toast-message"></div>' +
      (cfg.closable ? '<button class="og-toast-close" type="button" aria-label="Cerrar">×</button>' : '') +
      (cfg.bar ? '<div class="og-toast-bar"><i class="og-toast-bar-fill"></i></div>' : '');
    el.querySelector('.og-toast-icon').textContent = ICON[cfg.type] || '';
    el.querySelector('.og-toast-message').textContent = message == null ? '' : String(message);
    if (cfg.closable) el.querySelector('.og-toast-close').addEventListener('click', () => remove(el));

    c.appendChild(el);
    state.active.push(el);
    requestAnimationFrame(() => el.classList.add('og-toast-show'));

    if (cfg.bar === 'stripes') setStripes(el);
    else if (cfg.bar === 'progress') setFill(el, 0);
    if (cfg.duration > 0) el._t = setTimeout(() => remove(el), cfg.duration);

    const h = handle(el, cfg);
    if (cfg.promise) Promise.resolve(cfg.promise).then(
      () => h.resolve('success', cfg.success),
      (e) => h.resolve('error', cfg.error || (e && e.message)));
    return h;
  }

  function normalize(o) {
    const d = instDefaults(o.inst);
    const offset = (d.offset || o.offset) ? { ...(d.offset || {}), ...(o.offset || {}) } : null;
    return {
      type: o.type || 'info',
      duration: o.duration != null ? o.duration : durationFor(o.type),
      position: o.position || d.position || 'top-right',
      offset,
      closable: o.closable !== false,
      bar: o.bar || false,
      autoComplete: o.autoComplete,
      onComplete: o.onComplete,
      doneDuration: o.doneDuration,
      promise: o.promise, success: o.success, error: o.error,
      inst: o.inst
    };
  }

  function show(message, opts = {}) {
    const cfg = normalize(opts);
    if (!cfg.bar && state.active.length >= state.max) { state.queue.push({ message, cfg }); return null; }
    return display(message, cfg);
  }

  return {
    show,
    success: (m, o) => show(m, { ...o, type: 'success' }),
    error:   (m, o) => show(m, { ...o, type: 'error' }),
    warning: (m, o) => show(m, { ...o, type: 'warning' }),
    info:    (m, o) => show(m, { ...o, type: 'info' }),
    loading:  (m, o = {}) => show(m, { ...o, type: o.type || 'neutral', bar: 'stripes', duration: 0 }),
    progress: (m, o = {}) => show(m, { ...o, type: o.type || 'neutral', bar: 'progress', duration: 0 }),
    clearAll() { state.queue = []; state.active.slice().forEach(remove); }
  };
})();
