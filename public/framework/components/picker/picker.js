OG.picker = OG.picker || {};
OG.picker._n = 0;

OG.picker.mount = async function (node, el, inst) {
  if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
  const lang = (inst && inst.lang) || 'es';
  const p = {
    node, inst, uid: 'ogpk' + (++OG.picker._n), query: '', open: false, active: -1,
    items: OG.picker.normalize(node, lang, inst && inst.assetPath ? (x) => inst.assetPath(x) : null),
    display: node.display || 'tags',
    marker: node.marker || (node.multiple ? 'tick' : 'none'),
    selected: [],
  };
  p.t = (key, fb, params) => {
    const s = inst && inst.t ? inst.t('{{' + key + '}}', params) : key;
    if (s && s !== key) return s;
    let out = fb; for (const k in (params || {})) out = out.split('{' + k + '}').join(params[k]); return out;
  };
  p.placeholder  = () => node.placeholder || p.t('core.picker.placeholder', 'Elige…');
  p.byValue      = new Map(p.items.map(i => [i.value, i]));
  p.isSelected   = (v) => p.selected.includes(v);
  p.selectedItems = () => p.selected.map(v => p.byValue.get(v)).filter(Boolean);
  p.visibleItems = () => p.items.filter(i => (!node.move || !p.isSelected(i.value)) && OG.picker.matches(i, p.query));
  if (node.source) p.src = OG.picker.source.cfg(node);

  const wrap = document.createElement('div');
  wrap.className = 'og-field og-picker-field' + (node.class ? ' ' + node.class : '');
  if (node.id) wrap.id = node.id;
  OG.core.render.ident(wrap, 'og-picker', node.id);
  const esc = OG.picker.esc;
  wrap.innerHTML = (node.label ? `<label class="og-field-label" for="${p.uid}">${esc(node.label)}${node.required || node.minItems ? ' <span class="og-required">*</span>' : ''}</label>` : '')
    + `<div class="og-picker og-picker-${node.variant || 'default'}${node.multiple ? ' is-multiple' : ''}">`
    + `<div class="og-picker-control" id="${p.uid}" tabindex="${node.search === 'inline' ? -1 : 0}" role="combobox" aria-haspopup="listbox" aria-expanded="false" aria-controls="${p.uid}-list"></div>`
    + `<div class="og-picker-pop" hidden></div></div>`
    + (p.display === 'stack' ? '<div class="og-picker-stack"></div>' : '')
    + (node.hint ? `<span class="og-field-hint">${node.hint}</span>` : '');
  el.appendChild(wrap);
  p.wrap = wrap; p.box = wrap.querySelector('.og-picker');
  p.control = wrap.querySelector('.og-picker-control'); p.pop = wrap.querySelector('.og-picker-pop');
  p.stack = wrap.querySelector('.og-picker-stack');
  if (node.name) {
    const h = document.createElement('input');
    h.type = 'hidden'; h.name = node.name;
    if (node.multiple) h.setAttribute('data-og-json', '');
    if (node.required) h.required = true;
    if (node.minItems) h.setAttribute('data-og-min-items', node.minItems);
    if (node.maxItems) h.setAttribute('data-og-max-items', node.maxItems);
    wrap.appendChild(h); p.hidden = h;
    h.addEventListener('change', () => { if (!h._ogSelf) OG.picker._adopt(p, h.value); });
  }
  wrap._ogPicker = p;
  OG.picker._wire(p);
  OG.picker._apply(p, node.value, false);
};

OG.picker._adopt = (p, raw) => {
  let v = raw;
  if (typeof v === 'string' && p.node.multiple) { try { v = v === '' ? [] : JSON.parse(v); } catch (e) { v = v.split(','); } }
  OG.picker._apply(p, v, false);
};

OG.picker._apply = (p, v, notify) => {
  const list = v == null || v === '' ? [] : (Array.isArray(v) ? v : [v]);
  if (p.src) { p._pendingValue = list; OG.picker.source.labels(p, list); }
  p.selected = list.map(String).filter(x => p.byValue.has(x));
  if (!p.node.multiple) p.selected = p.selected.slice(0, 1);
  OG.picker._sync(p, notify);
};

OG.picker._sync = (p, notify) => {
  const focused = document.activeElement && p.control.contains(document.activeElement) && document.activeElement.classList.contains('og-picker-input');
  p.control.innerHTML = OG.picker.renderControl(p);
  if (p.stack) p.stack.innerHTML = OG.picker.renderStack(p);
  if (focused) { const i = p.control.querySelector('.og-picker-input'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); } }
  if (p.open) OG.picker._list(p);
  const value = OG.picker._value(p);
  if (p.hidden) {
    p.hidden.value = p.node.multiple ? (p.selected.length ? JSON.stringify(p.selected) : '') : (value || '');
    if (notify) { p.hidden._ogSelf = true; p.hidden.dispatchEvent(new Event('change', { bubbles: true })); p.hidden._ogSelf = false; }
  }
  if (notify) {
    p._pendingValue = null;
    p.wrap.dispatchEvent(new CustomEvent('og:picker:change', { bubbles: true, detail: { value } }));
    if (p.node.onChange && p.inst) p.inst._runHook(p.node.onChange, p.wrap);
  }
};

OG.picker._value = (p) => p.node.multiple ? p.selected.slice() : (p.selected[0] || null);

OG.picker._list = (p) => {
  const keepScroll = p.pop.querySelector('.og-picker-list');
  const top = keepScroll ? keepScroll.scrollTop : 0;
  const searchHad = document.activeElement && p.pop.contains(document.activeElement);
  p.pop.innerHTML = OG.picker.renderList(p);
  const list = p.pop.querySelector('.og-picker-list');
  const rows = list.querySelectorAll('.og-picker-opt, .og-picker-group');
  const n = p.node.visible || 7;
  list.style.maxHeight = rows.length > n ? (rows[n].offsetTop - list.offsetTop) + 'px' : '';
  list.scrollTop = top;
  if (searchHad) { const s = p.pop.querySelector('.og-picker-search .og-picker-input'); if (s) { s.focus(); s.setSelectionRange(s.value.length, s.value.length); } }
  OG.picker._scrollActive(p);
};

OG.picker._scrollActive = (p) => {
  const a = p.pop.querySelector('.og-picker-opt.is-active');
  if (a) { a.scrollIntoView({ block: 'nearest' }); p.control.setAttribute('aria-activedescendant', a.id); }
};

OG.picker.open = (p) => {
  if (p.open) return;
  p.open = true; p.pop.hidden = false; p.box.classList.add('is-open');
  p.control.setAttribute('aria-expanded', 'true');
  p.active = p.visibleItems().findIndex(i => !i.disabled);
  if (p.node.search === 'inline' && !p.node.multiple) OG.picker._sync(p, false); else OG.picker._list(p);
  if (p.src && !p.srcLoaded) OG.picker.source.initial(p);
  const s = p.pop.querySelector('.og-picker-search .og-picker-input') || p.control.querySelector('.og-picker-input');
  (s || p.control).focus();
  p._outside = (e) => { if (!p.wrap.contains(e.target) && !(p.trigger && p.trigger.contains(e.target))) OG.picker.close(p); };
  document.addEventListener('mousedown', p._outside, true);
  if (p.trigger) { p.trigger.setAttribute('aria-expanded', 'true'); p.trigger.classList.add('is-open'); OG.picker.place(p); }
  OG.picker.reveal(p);
};

OG.picker.reveal = (p) => {
  requestAnimationFrame(() => {
    if (p.open && !p.pop.hidden) p.pop.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
  });
};

OG.picker.close = (p) => {
  if (!p.open) return;
  p.open = false; p.pop.hidden = true; p.box.classList.remove('is-open'); p.query = ''; p.active = -1;
  p.control.setAttribute('aria-expanded', 'false');
  document.removeEventListener('mousedown', p._outside, true);
  if (p.trigger) {
    p.trigger.setAttribute('aria-expanded', 'false'); p.trigger.classList.remove('is-open');
    if (p.wrap.contains(document.activeElement)) p.trigger.focus();
  }
  OG.picker._sync(p, false);
};

OG.picker.choose = (p, value) => {
  const n = p.node, it = p.byValue.get(value);
  if (!it || it.disabled) return;
  if (!n.multiple) { p.selected = [value]; p.query = ''; OG.picker._sync(p, true); OG.picker.close(p); return; }
  if (p.isSelected(value)) p.selected = p.selected.filter(v => v !== value);
  else if (!n.maxItems || p.selected.length < n.maxItems) p.selected.push(value);
  else return;
  if (n.search === 'inline') p.query = '';
  OG.picker._sync(p, true);
  if (n.keepOpen === false) OG.picker.close(p);
};

OG.core.render.register('picker', (node, el, inst) => OG.picker.mount(node, el, inst));

OG.picker.attach = async function (btn, node, inst) {
  const host = document.createElement('span');
  host.className = 'og-picker-anchor';
  btn.insertAdjacentElement('afterend', host);
  await OG.picker.mount({ ...node, label: undefined, hint: undefined }, host, inst);
  const wrap = host.querySelector('.og-picker-field');
  const p = wrap && wrap._ogPicker;
  if (!p) return null;
  wrap.classList.add('is-attached');
  p.trigger = btn;
  btn.setAttribute('aria-haspopup', 'listbox');
  btn.setAttribute('aria-expanded', 'false');
  const toggle = () => { if (p.open) OG.picker.close(p); else OG.picker.open(p); };
  btn.addEventListener('mousedown', (e) => { if (e.button === 0) { e.preventDefault(); toggle(); } });
  btn.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') { e.preventDefault(); if (!p.open) OG.picker.open(p); } });
  btn._ogPicker = wrap;
  return wrap;
};

OG.picker.place = (p) => {
  if (!p.trigger || !p.open) return;
  const a = p.trigger.getBoundingClientRect();
  const h = p.box.getBoundingClientRect();
  const w = p.pop.offsetWidth;
  const vw = document.documentElement.clientWidth || window.innerWidth;
  let left = a.right - w;
  if (left < 8) left = Math.min(a.left, vw - 8 - w);
  p.pop.style.left = (left - h.left) + 'px';
  p.pop.style.right = 'auto';
  p.pop.style.top = (a.bottom - h.top + 4) + 'px';
};

OG.picker.value = (el) => { const g = el && el.closest ? el.closest('.og-picker-field') : null; return g && g._ogPicker ? OG.picker._value(g._ogPicker) : null; };
OG.picker.set = (el, v, notify = false) => { const g = el && el.closest ? el.closest('.og-picker-field') : null; if (g && g._ogPicker) OG.picker._apply(g._ogPicker, v, notify); };
