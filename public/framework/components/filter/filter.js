OG.filter = OG.filter || {};

OG.filter.mount = async function (node, el, inst, trigger) {
  if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
  const { defs, cats } = OG.filter.normalize(node, inst);
  const p = {
    node, inst, lang: (inst && inst.lang) || 'es', uid: 'ogfl' + (++OG.filter._n), seq: 0, defs, cats,
    byId: new Map(defs.map(d => [d.id, d])), mode: node.mode === 'advanced' ? 'advanced' : 'basic',
    layout: node.layout === 'button' || trigger ? 'button' : 'bar', trigger: trigger || null,
    tree: null, isOpen: false, pinned: false, editing: null, replacing: null, query: '', active: 0, order: [], ctx: {},
  };
  p.t = (key, fb, params) => {
    const s = inst && inst.t ? inst.t('{{' + key + '}}', params) : key;
    if (s && s !== key) return s;
    let out = fb; for (const k in (params || {})) out = out.split('{' + k + '}').join(params[k]); return out;
  };
  const esc = OG.filter.esc;
  const wrap = document.createElement('div');
  wrap.className = 'og-filter-field' + (node.label ? ' og-field' : '') + (trigger ? ' is-attached' : '') + (node.class ? ' ' + node.class : '');
  if (node.id) wrap.id = node.id;
  OG.core.render.ident(wrap, 'og-filter', node.id);
  wrap.innerHTML = (node.label ? `<label class="og-field-label">${esc(node.label)}</label>` : '')
    + `<div class="og-filter og-filter-layout-${p.layout} og-filter-v-${esc(node.variant || 'default')}">`
    + (p.layout === 'button' && !trigger ? `<button type="button" class="og-btn og-btn-sm og-filter-trigger" data-act="toggle">${_flIco('filter')}<span>${esc(node.buttonLabel || p.t('core.filter.button', 'Filtros'))}</span><span class="og-filter-count" hidden></span></button>` : '')
    + (p.layout === 'bar' ? '<div class="og-filter-host"></div>' : '')
    + '<div class="og-filter-pop" hidden></div></div>'
    + (node.hint ? `<span class="og-field-hint">${node.hint}</span>` : '');
  el.appendChild(wrap);
  p.wrap = wrap; p.box = wrap.querySelector('.og-filter');
  p.host = wrap.querySelector('.og-filter-host'); p.pop = wrap.querySelector('.og-filter-pop');
  p.trigger = trigger || wrap.querySelector('.og-filter-trigger');
  if (node.name) {
    const h = document.createElement('input');
    h.type = 'hidden'; h.name = node.name; h.setAttribute('data-og-json', '');
    wrap.appendChild(h); p.hidden = h;
    h.addEventListener('change', () => { if (!h._ogSelf) { OG.filter.importValue(p, h.value); OG.filter._sync(p, false); } });
  }
  const saved = OG.filter.loadPinned(p);
  if (saved) { p.pinned = true; if (node.modeSwitch) p.mode = saved.mode === 'advanced' ? 'advanced' : p.mode; OG.filter.importValue(p, saved.value); }
  else OG.filter.importValue(p, node.value);
  wrap._ogFilter = p;
  OG.filter._wire(p);
  OG.filter._sync(p, false);
  return p;
};

OG.filter._paint = function (p) {
  const html = p.mode === 'advanced' ? OG.filter.renderGroups(p) : OG.filter.renderBar(p);
  p.box.classList.toggle('og-filter-advanced', p.mode === 'advanced');
  if (p.host) p.host.innerHTML = html;
  const n = OG.filter.count(p);
  if (p.trigger) {
    let c = p.trigger.querySelector('.og-filter-count');
    if (!c && n) { c = document.createElement('span'); c.className = 'og-filter-count'; p.trigger.appendChild(c); }
    if (c) { c.textContent = n || ''; c.hidden = !n; }
    p.trigger.classList.toggle('is-active', !!n);
  }
  const bar = p.pop.querySelector('.og-filter-pop-bar');
  if (bar) bar.innerHTML = html;
  if (p.isOpen) OG.filter.place(p);
};

OG.filter._sync = function (p, notify) {
  if (p.pinned && !OG.filter.count(p)) p.pinned = false;
  OG.filter._paint(p);
  const value = OG.filter.exportValue(p);
  if (p.hidden) {
    p.hidden.value = JSON.stringify(value);
    if (notify) { p.hidden._ogSelf = true; p.hidden.dispatchEvent(new Event('change', { bubbles: true })); p.hidden._ogSelf = false; }
  }
  OG.filter.savePinned(p);
  if (notify) {
    p.wrap.dispatchEvent(new CustomEvent('og:filter:change', { bubbles: true, detail: { value } }));
    if (p.node.onChange && p.inst) p.inst._runHook(p.node.onChange, p.wrap);
  }
};

OG.filter._wire = function (p) {
  const acts = {
    toggle: (b) => (p.isOpen ? OG.filter.close(p) : OG.filter.open(p, b)),
    add: (b) => OG.filter.open(p, b, { gid: b.dataset.gid }),
    edit: (b) => OG.filter.open(p, b.closest('.og-filter-chip') || b, { uid: b.dataset.uid }),
    remove: (b) => OG.filter.removeCond(p, b.dataset.uid),
    clear: () => OG.filter.clear(p),
    pin: () => { p.pinned = !p.pinned; OG.filter.savePinned(p); OG.filter._paint(p); },
    mode: () => OG.filter.setMode(p, p.mode === 'advanced' ? 'basic' : 'advanced'),
    pick: (b) => OG.filter.pick(p, b.dataset.id),
    back: () => OG.filter.showList(p),
    op: (b) => { p.draftOp = b.dataset.op; p.pop.querySelectorAll('.og-filter-op').forEach(x => x.setAttribute('aria-checked', x === b ? 'true' : 'false')); },
    apply: () => OG.filter.apply(p),
    delete: () => OG.filter.removeEditing(p),
    'add-group': () => OG.filter.addGroup(p),
    'remove-group': (b) => OG.filter.removeGroup(p, b.dataset.gid),
    'group-match': (b) => OG.filter.toggleGroup(p, b.dataset.gid),
    'root-match': () => OG.filter.toggleRoot(p),
  };
  const onClick = (e) => {
    const b = e.target.closest('[data-act]');
    if (!b || !(p.wrap.contains(b) || b === p.trigger) || b.disabled) return;
    const fn = acts[b.dataset.act];
    if (fn) { e.preventDefault(); fn(b); }
  };
  p.wrap.addEventListener('click', onClick);
  if (p.trigger && !p.wrap.contains(p.trigger)) {
    p.trigger.dataset.act = 'toggle';
    p.trigger.addEventListener('click', onClick);
  }
  p.wrap.addEventListener('input', (e) => {
    if (!e.target.classList.contains('og-filter-q')) return;
    p.query = e.target.value; p.active = 0;
    OG.filter.relist(p);
  });
  p.wrap.addEventListener('keydown', (e) => OG.filter.key(p, e));
  p.wrap.addEventListener('mousemove', (e) => {
    const o = e.target.closest('.og-filter-opt');
    if (!o || o.classList.contains('is-active')) return;
    p.pop.querySelectorAll('.og-filter-opt.is-active').forEach(x => x.classList.remove('is-active'));
    o.classList.add('is-active');
    p.active = p.order.indexOf(o.dataset.id);
  });
  window.addEventListener('resize', () => OG.filter.place(p));
};

OG.core.render.register('filter', (node, el, inst) => OG.filter.mount(node, el, inst));

const _flOf = (el) => {
  if (!el) return null;
  if (el._ogFilter) return el._ogFilter;
  const g = el.closest ? el.closest('.og-filter-field') : null;
  return g && g._ogFilter ? g._ogFilter : (el._ogFilterHost && el._ogFilterHost._ogFilter) || null;
};
OG.filter.value = (el) => { const p = _flOf(el); return p ? OG.filter.exportValue(p) : null; };
OG.filter.set = (el, v, notify = false) => { const p = _flOf(el); if (p) { OG.filter.importValue(p, v); OG.filter._sync(p, notify); } };
OG.filter.mode = (el, mode) => { const p = _flOf(el); if (p) OG.filter.setMode(p, mode); };

OG.filter.attach = async function (btn, node, inst) {
  const host = document.createElement('span');
  host.className = 'og-filter-anchor';
  btn.insertAdjacentElement('afterend', host);
  const p = await OG.filter.mount({ ...node, layout: 'button' }, host, inst, btn);
  btn._ogFilterHost = p.wrap;
  return p.wrap;
};
