OG.modal = (function (M) {
  const api = function (cfg) { return api.open(cfg); };
  Object.assign(api, M);
  api._stack = [];
  api._warm = new Set();

  api.open = async function (cfg = {}) {
    const inst = cfg.inst || Object.values(OG.instances)[0];
    let data = null;
    const src = cfg.view || cfg.form;
    if (src) data = await inst.loadViewData(src, cfg.form ? 'forms' : 'views');
    const m = Object.assign({}, data && data.modal, cfg);

    const layer = api.buildShell(m, inst);
    document.body.appendChild(layer);
    layer.style.setProperty('--og-modal-level', api._stack.length);
    const opener = document.activeElement;
    const entry = { layer, m, inst, opener, esc: (m.dismiss || {}).esc !== false };
    api._stack.push(entry);
    api._initEsc();
    api._wire(entry, m);

    inst._fire(layer, 'og:modal:open', { id: m.id });

    const hEl = layer.querySelector('.og-modal-header');
    if (hEl) {
      const h = (m.header && typeof m.header === 'object') ? { ...m.header } : {};
      if (m.title) (h.center = h.center || []).push({ type: 'html', html: '<span class="og-modal-title">' + m.title + '</span>' });
      await OG.core.render.node({ type: 'toolbar', ...h }, hEl, inst);
    }
    const fEl = layer.querySelector('.og-modal-footer');
    if (fEl) {
      const f = Array.isArray(m.footer) ? { right: m.footer }
              : (m.footer && typeof m.footer === 'object') ? m.footer
              : { right: [{ type: 'button', label: 'Cerrar', variant: 'ghost', close: true }] };
      await OG.core.render.node({ type: 'toolbar', ...f }, fEl, inst);
    }

    const warmKey = src ? inst.slug + '::' + src : null;
    const cold = warmKey ? !api._warm.has(warmKey) : false;

    api._busy(entry, true);
    await new Promise(r => requestAnimationFrame(r));
    layer.classList.add('is-open');

    let shown = false;
    const reveal = () => {
      if (shown) return; shown = true;
      api._backdropBusy(entry, false);
      layer.classList.add('is-shown');
    };
    if (!cold) reveal();
    else {
      api._backdropBusy(entry, true);
      layer.addEventListener('og:form:render', function onStruct(e) {
        if (e.detail.phase !== 'structure') return;
        layer.removeEventListener('og:form:render', onStruct);
        reveal();
      });
    }

    const body = layer.querySelector('.og-modal-body');
    try {
      if (data) await inst.renderViewData(data, body);
      else if (cfg.children) await OG.core.render.node(cfg.children, body, inst);
      else if (cfg.html) body.innerHTML = cfg.html;
    } finally {
      reveal();
      if (warmKey) api._warm.add(warmKey);
      api._busy(entry, false);
    }

    if (m.onLoad) inst._runHook(m.onLoad, layer);
    inst._fire(layer, 'og:modal:ready', { id: m.id });
    requestAnimationFrame(() => api._focus(entry, m));
    return entry;
  };

  api._busy = function (entry, on) {
    entry.layer.classList.toggle('is-loading', !!on);
    api._veil(entry, on);
  };

  api._veil = function (entry, on) {
    const dialog = entry.layer.querySelector('.og-modal');
    if (!dialog) return;
    dialog.setAttribute('aria-busy', on ? 'true' : 'false');
    const veil = dialog.querySelector(':scope > .og-modal-veil');
    if (!on) return void (veil && veil.remove());
    if (veil) return;
    const el = document.createElement('div');
    el.className = 'og-modal-veil';
    el.innerHTML = '<span class="og-modal-spinner" aria-hidden="true"></span>';
    dialog.appendChild(el);
  };

  api.busy = function (state, entry) {
    entry = entry || api._stack[api._stack.length - 1];
    if (!entry) return state && typeof state.then === 'function' ? Promise.resolve(state) : undefined;

    if (state && typeof state.then === 'function') {
      api.busy(true, entry);
      return Promise.resolve(state).finally(() => api.busy(false, entry));
    }

    const on = !!state;
    if (!!entry.busy === on) return;
    entry.busy = on;

    const layer  = entry.layer;
    const dialog = layer.querySelector('.og-modal');
    layer.classList.toggle('is-busy', on);
    api._veil(entry, on);

    if (on) {
      const active = document.activeElement;
      entry._busyFocus = (active && layer.contains(active)) ? active : null;
      layer.querySelectorAll('button, input, select, textarea').forEach(el => {
        if (el.disabled) return;
        el.disabled = true;
        el.dataset.ogBusyLock = '1';
      });
      try { dialog && dialog.focus({ preventScroll: true }); } catch (e) { dialog && dialog.focus(); }
      return;
    }

    layer.querySelectorAll('[data-og-busy-lock]').forEach(el => {
      el.disabled = false;
      delete el.dataset.ogBusyLock;
    });
    const back = entry._busyFocus;
    entry._busyFocus = null;
    if (back && back.isConnected && !back.disabled) {
      try { back.focus({ preventScroll: true }); } catch (e) { back.focus(); }
    }
  };

  api._backdropBusy = function (entry, on) {
    const bd = entry.layer.querySelector('.og-modal-backdrop');
    if (!bd) return;
    const sp = bd.querySelector(':scope > .og-modal-backdrop-spinner');
    if (!on) return void (sp && sp.remove());
    if (sp) return;
    const el = document.createElement('span');
    el.className = 'og-modal-spinner og-modal-backdrop-spinner';
    el.setAttribute('aria-hidden', 'true');
    bd.appendChild(el);
  };

  api._footerDefault = function (layer) {
    const f = layer.querySelector('.og-modal-footer');
    if (!f) return null;
    return f.querySelector('[data-og-default]:not([disabled])')
        || [...f.querySelectorAll('button:not([disabled])')].pop()
        || null;
  };

  api._defaultBtn = function (layer) {
    return api._footerDefault(layer)
        || layer.querySelector('[data-og-default]:not([disabled])')
        || layer.querySelector('.og-modal-body button[type="submit"]:not([disabled])');
  };

  api._focus = function (entry, m) {
    if (m.focus === false) return;
    const layer = entry.layer;
    let target = null;

    if (typeof m.focus === 'string') {
      target = layer.querySelector(m.focus);
      if (!target) console.warn('[OG] modal focus: no existe', m.focus);
    }
    if (!target) target = layer.querySelector('.og-modal-body [data-focus]:not([disabled])');
    if (!target && !layer.querySelector('.og-modal-body form')) target = api._footerDefault(layer);

    const el = target || layer.querySelector('.og-modal');
    try { el && el.focus({ preventScroll: !target }); } catch (e) { el && el.focus(); }
  };

  api.close = function (entry, opts = {}) {
    const s = api._stack;
    entry = entry || s[s.length - 1];
    const i = entry ? s.indexOf(entry) : -1;
    if (i === -1) return;
    if (entry.busy && !opts.force) return;
    s.splice(i, 1);
    if (!opts.fromRoute && !s.length && OG.core.router.inAction()) OG.core.router.exitAction();
    entry.inst._fire(entry.layer, 'og:modal:close', { id: entry.m.id });
    entry.layer.classList.remove('is-open', 'is-shown');
    setTimeout(() => entry.layer.remove(), 200);

    const op = entry.opener;
    if (op && op.isConnected && typeof op.focus === 'function') {
      try { op.focus({ preventScroll: true }); } catch (e) { op.focus(); }
    }
  };

  api.closeAll = function (opts) { [...api._stack].reverse().forEach(e => api.close(e, opts)); };

  api._wire = function (entry, m) {
    const layer = entry.layer;
    layer.querySelector('.og-modal-x')?.addEventListener('click', () => api.close(entry));
    if ((m.dismiss || {}).backdrop !== false)
      layer.querySelector('.og-modal-backdrop').addEventListener('click', () => api.close(entry));
    layer.addEventListener('og:dismiss', (e) => { e.stopPropagation(); api.close(entry); });

    layer.addEventListener('og:submit', (e) => {
      e.stopPropagation();
      if (entry.busy) return;
      const form = layer.querySelector('.og-modal-body form');
      if (!form) return console.warn('[OG] modal submit: no hay form en el body');
      if (form.requestSubmit) form.requestSubmit();
      else form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });

    const dialog = layer.querySelector('.og-modal');
    layer.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      const t = e.target;
      if (t !== dialog && t.tagName !== 'INPUT') return;
      const btn = api._defaultBtn(layer);
      if (!btn || btn === t) return;
      e.preventDefault();
      btn.focus();
    });
  };

  api._initEsc = function () {
    if (api._escInit) return;
    api._escInit = true;
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      const top = api._stack[api._stack.length - 1];
      if (top && top.esc) api.close(top);
    });
  };

  return api;
})(OG.modal || {});
