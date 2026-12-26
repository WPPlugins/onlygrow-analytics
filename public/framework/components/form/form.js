OG.form = OG.form || {};

OG.form.renderInto = async function (container, fields, inst) {
  for (const field of (fields || [])) {
    if (field.showIf) {
      const holder = document.createElement('div');
      holder.className = 'og-cond';
      holder.dataset.showif = JSON.stringify(field.showIf);
      await OG.form.renderOne(holder, field, inst);
      container.appendChild(holder);
    } else {
      await OG.form.renderOne(container, field, inst);
    }
  }
};

OG.form.renderOne = async function (container, field, inst) {
  if (OG.form.fieldTypes[field.type]) {
    const acc = field.can ? OG.auth.access(inst, field.can) : 'show';
    if (acc === 'hide') return;
    const more = field.hintMore && !field.hintMoreLabel && inst && inst.t ? inst.t('{{core.form.more_detail}}') : '';
    const f = more && more !== 'core.form.more_detail' ? { ...field, hintMoreLabel: more } : field;
    container.insertAdjacentHTML('beforeend', OG.form.renderField(f));
    if (acc === 'disable') OG.auth.disable([container.lastElementChild], inst);
  } else {
    await OG.core.render.node(field, container, inst);
  }
};

OG.form.hookFields = async function (node, inst) {
  if (!node.hook || !OG.hooks) return node.fields || [];
  await OG.hooks.ready(inst);
  const own = (node.fields || []).map((f, i) => (typeof f.order === 'number' ? f : { ...f, order: (i + 1) * 10 }));
  const all = OG.hooks.apply(node.hook, own.slice(), { inst, id: node.id });
  OG.core.i18n.apply(inst, all);
  return all.map((f, i) => ({ f, o: typeof f.order === 'number' ? f.order : Infinity, i }))
    .sort((a, b) => (a.o - b.o) || (a.i - b.i)).map(x => x.f);
};

OG.form.mount = async function (node, el, inst) {
  const form = document.createElement('form');
  form.className = 'og-form' + (node.width === 'full' ? ' og-form-full' : '');
  form.noValidate = true;
  form._ogInst = inst;
  if (node.id) form.id = node.id;
  OG.core.render.ident(form, 'og-form', node.id);
  el.appendChild(form);

  inst._fire(form, 'og:form:render', { phase: 'start', id: node.id });

  const fields = await OG.form.hookFields(node, inst);
  await OG.form.renderInto(form, fields, inst);
  OG.form.conditions.init(form);
  OG.form.setupMirrors(form, inst);
  OG.expander.scan(form, inst);
  OG.form.format.scan(form);

  inst._fire(form, 'og:form:render', { phase: 'structure', id: node.id });

  if (!form.closest('.og-modal-layer')) {
    const ff = form.querySelector('[data-focus]:not([disabled])');
    if (ff) { try { ff.focus(); } catch (e) {  } }
  }

  const [, values] = await Promise.all([
    OG.form.loadRemoteSelects(form, inst),
    OG.form.preloadValues(form, node, inst)
  ]);
  if (Object.keys(values).length) {
    form.classList.add('og-form-filling');
    OG.form.fill(form, values);
    await OG.form.fillRepeaters(form, values);
    await OG.form.refreshDependentSelects(form, inst, values);
    if (OG.form.refreshFieldsFrom) await OG.form.refreshFieldsFrom(form, inst, values);
    if (OG.form.refreshChecklists) await OG.form.refreshChecklists(form, inst, values);
    requestAnimationFrame(() => requestAnimationFrame(() => form.classList.remove('og-form-filling')));
  }

  OG.form.validation.bindLive(form, fields);

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!OG.form.validation.validate(form, fields)) return;
    const values = OG.form.collect(form);
    form.dispatchEvent(new CustomEvent('og:form:submit', { bubbles: true, detail: { id: node.id, values } }));
    if (node.onSubmit) inst._runHook(node.onSubmit, form);
    else console.log('[OG] form submit:', node.id, values);
  });

  if (node.onLoad) inst._runHook(node.onLoad, form);
  inst._fire(form, 'og:form:render', { phase: 'end', id: node.id });
};

OG.form.setupMirrors = function (scope, inst) {
  const form = (scope.closest && scope.closest('form')) || scope;
  for (const h of scope.querySelectorAll('input[data-mirror]')) {
    const src = OG.form._fieldEl(form, h.dataset.mirror);
    if (!src || h._mirrorBound) { OG.form._syncMirror(h, src); continue; }
    h._mirrorBound = true;
    const sync = () => OG.form._syncMirror(h, src);
    src.addEventListener('change', sync);
    src.addEventListener('select:afterLoad', sync);
    sync();
  }
};

OG.form._syncMirror = function (h, src) {
  if (!h || !src) return;
  const opt = src.selectedOptions && src.selectedOptions[0];
  const v   = opt ? (opt.dataset[h.dataset.mirrorData] || '') : '';
  if (h.value !== v) { h.value = v; h.dispatchEvent(new Event('change', { bubbles: true })); }
};

OG.form.loadRemoteSelects = async function (scope, inst) {
  const form = (scope.closest && scope.closest('form')) || scope;
  const sels = [...scope.querySelectorAll('select[data-source]')];
  await Promise.all(sels.map(sel => OG.form._isDependentSelect(sel)
    ? OG.form.setupDependentSelect(sel, form, inst)
    : OG.form.fillSelectFromApi(sel, inst)));
};

OG.form._fieldEls = function (root, name) {
  if (!root || !root.querySelectorAll) return [];
  const all = [...root.querySelectorAll('[name="' + (window.CSS ? CSS.escape(name) : name) + '"]')];
  const own = all.filter(c => !c.closest('.og-repeater-item'));
  return own.length ? own : all;
};

OG.form._fieldEl = function (root, name) {
  const els = OG.form._fieldEls(root, name);
  if (!els.length) return null;
  if (els[0].type === 'radio') return els.find(c => c.checked) || els[0];
  return els[0];
};

OG.form._isDependentSelect = (sel) => (sel.dataset.source || '').includes('{');

OG.form._depFields = (tpl) => [...String(tpl).matchAll(/\{([^}]+)\}/g)].map(m => m[1]);

OG.form._resolveSource = function (tpl, form) {
  let ready = true;
  const url = String(tpl).replace(/\{([^}]+)\}/g, (_, name) => {
    const el = OG.form._fieldEl(form, name);
    const v  = el ? String(el.value || '').trim() : '';
    if (v === '') ready = false;
    return encodeURIComponent(v);
  });
  return { url, ready };
};

OG.form._setOptions = function (sel, items, vKey, lKey) {
  const ph    = sel.querySelector('option[value=""]');
  const extra = (sel.dataset.sourceData || '').split(',').map(s => s.trim()).filter(Boolean);
  sel.innerHTML = '';
  if (ph) sel.appendChild(ph);
  for (const it of items) {
    const o = document.createElement('option');
    o.value = it[vKey];
    o.textContent = it[lKey] != null ? it[lKey] : it[vKey];
    for (const k of extra) if (it[k] != null) o.dataset[k] = it[k];
    sel.appendChild(o);
  }
};

OG.form._selectValue = function (sel, want) {
  if (want == null || want === '') { if (sel.querySelector('option[value=""]')) sel.value = ''; return; }
  const ok = [...sel.options].some(o => String(o.value) === String(want));
  sel.value = ok ? String(want) : (sel.querySelector('option[value=""]') ? '' : sel.value);
};

OG.form.fillSelectFromApi = async function (sel, inst) {
  const source   = sel.dataset.source;
  const vKey     = sel.dataset.sourceValue || 'value';
  const lKey     = sel.dataset.sourceLabel || 'label';
  const cacheKey = sel.dataset.cacheKey || ('select.' + source);
  let items = [];
  try {
    const data = await OG.http.get(inst.apiUrl(source), { headers: OG.auth.headers(inst), cache: cacheKey });
    items = OG.form._listFrom(data);
  } catch (e) { console.error('[OG] select source', source, e); }
  OG.form._setOptions(sel, items, vKey, lKey);
  const want = sel.getAttribute('value');
  if (want != null && want !== '') OG.form._selectValue(sel, want);
  sel.dispatchEvent(new CustomEvent('select:afterLoad', { bubbles: true, detail: { source, count: items.length } }));
};

OG.form.setupDependentSelect = function (sel, form, inst) {
  if (sel.dataset.depBound) return OG.form.fillDependentSelect(sel, form, inst);
  const refill = () => OG.form.fillDependentSelect(sel, form, inst);
  for (const name of OG.form._depFields(sel.dataset.source)) {
    for (const el of OG.form._fieldEls(form, name)) el.addEventListener('change', refill);
  }
  sel.dataset.depBound = '1';
  return refill();
};

OG.form.fillDependentSelect = async function (sel, form, inst, keep) {
  const tpl = sel.dataset.source;
  const vKey = sel.dataset.sourceValue || 'value';
  const lKey = sel.dataset.sourceLabel || 'label';
  const want = keep != null ? keep : sel.value;
  const { url, ready } = OG.form._resolveSource(tpl, form);
  if (!ready) { OG.form._setOptions(sel, [], vKey, lKey); OG.form._selectValue(sel, ''); sel.disabled = true; return; }
  let items = [];
  try {
    const data = await OG.http.get(inst.apiUrl(url), { headers: OG.auth.headers(inst), cache: 'select.' + url });
    items = OG.form._listFrom(data);
  } catch (e) { console.error('[OG] dependent select', url, e); }
  OG.form._setOptions(sel, items, vKey, lKey);
  OG.form._selectValue(sel, want);
  sel.disabled = false;
  sel.dispatchEvent(new CustomEvent('select:afterLoad', { bubbles: true, detail: { source: url, count: items.length } }));
};

OG.form.refreshDependentSelects = async function (form, inst, values) {
  const sels = [...form.querySelectorAll('select[data-source]')].filter(OG.form._isDependentSelect);
  await Promise.all(sels.map(sel => OG.form.fillDependentSelect(sel, form, inst, values[sel.name])));
};

OG.form._listFrom = function (data) {
  if (Array.isArray(data)) return data;
  if (data && typeof data === 'object') {
    for (const k of Object.keys(data)) if (Array.isArray(data[k])) return data[k];
  }
  return [];
};

OG.form.preloadValues = async function (form, node, inst) {
  const values = node.values ? { ...node.values } : {};
  if (node.load) {
    const fn = node.load.split('.').reduce((o, k) => (o ? o[k] : null), window);
    if (typeof fn === 'function') Object.assign(values, (await fn(inst, form)) || {});
    else console.warn('[OG] form load no encontrado:', node.load);
  }
  return values;
};

OG.form.fill = function (form, values, scope) {
  if (!form || !values) return;
  form._ogValues = Object.assign({}, form._ogValues, values);
  const root = scope || form;
  for (const [name, value] of Object.entries(values)) {
    const sel = '[name="' + (window.CSS ? CSS.escape(name) : name) + '"]';
    const els = root.querySelectorAll(sel);
    if (!els.length) continue;
    const first = els[0];
    if (els.length > 1 || first.type === 'radio' || first.hasAttribute('data-og-group')) {
      const marcados = Array.isArray(value) ? value.map(String) : null;
      els.forEach(e => { e.checked = marcados ? marcados.includes(String(e.value)) : (e.value == value); });
    } else if (first.type === 'checkbox') {
      first.checked = !!value;
    } else if (first.hasAttribute('data-og-json')) {
      first.value = value == null || value === '' ? '' : (typeof value === 'string' ? value : JSON.stringify(value));
      first.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
      first.value = value == null ? '' : value;
      if (first.type === 'hidden') first.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }
  form.dispatchEvent(new Event('change', { bubbles: true }));
};

OG.form.fillRepeaters = async function (form, values, scope) {
  if (!form || !values) return;
  form._ogValues = Object.assign({}, form._ogValues, values);
  for (const list of (scope || form).querySelectorAll('.og-repeater-items')) {
    if (list.parentElement.closest('.og-repeater-item')) continue;
    const rows = OG.form._valueAt(values, list.dataset.name || '');
    if (Array.isArray(rows) && typeof list._ogFill === 'function') await list._ogFill(rows);
  }
};

OG.form.refill = async function (scope) {
  const form = scope && scope.closest ? scope.closest('form') : null;
  if (!form || !form._ogValues) return;
  OG.form.fill(form, form._ogValues, scope);
  await OG.form.fillRepeaters(form, form._ogValues, scope);
  const inst = form._ogInst;
  if (OG.form.refreshFieldsFrom) await OG.form.refreshFieldsFrom(scope, inst, form._ogValues);
  if (OG.form.refreshChecklists) await OG.form.refreshChecklists(scope, inst, form._ogValues);
};

OG.form._valueAt = function (root, path) {
  if (!path) return undefined;
  return path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), root);
};

OG.form.collect = function (form) {
  const data = {};
  new FormData(form).forEach((v, k) => OG.form._assign(data, k, v));
  OG.form._collectCheckboxes(form, data);
  OG.form._collectJson(form, data);
  if (OG.form.collectChecklists) OG.form.collectChecklists(form, data);
  for (const k of Object.keys(data)) if (k[0] === '_') delete data[k];
  return data;
};

OG.form._collectJson = function (form, data) {
  for (const el of form.querySelectorAll('[data-og-json][name]')) {
    if (el.disabled) continue;
    let v;
    try { v = el.value === '' ? [] : JSON.parse(el.value); } catch (e) { v = []; }
    OG.form._assign(data, el.getAttribute('name'), v, true);
  }
};

OG.form._collectCheckboxes = function (form, data) {
  const grupos = {};
  for (const cb of form.querySelectorAll('input[type="checkbox"]')) {
    const name = cb.getAttribute('name');
    if (!name || cb.disabled) continue;
    const esc  = window.CSS ? CSS.escape(name) : name;
    if (cb.hasAttribute('data-og-group') || form.querySelectorAll('input[type="checkbox"][name="' + esc + '"]').length > 1) {
      if (!grupos[name]) grupos[name] = [];
      if (cb.checked) grupos[name].push(cb.value);
      continue;
    }
    OG.form._assign(data, name, cb.checked, true);
  }
  for (const [name, valores] of Object.entries(grupos)) OG.form._assign(data, name, valores, true);
};

OG.form._assign = function (root, name, value, overwrite) {
  const parts = name.split('.');
  let cur = root;
  for (let p = 0; p < parts.length; p++) {
    const last = p === parts.length - 1;
    const m = /^(.+?)\[(\d+)\]$/.exec(parts[p]);
    if (m) {
      const key = m[1], idx = +m[2];
      if (!Array.isArray(cur[key])) cur[key] = [];
      if (last) cur[key][idx] = (!overwrite && (idx in cur[key])) ? [].concat(cur[key][idx], value) : value;
      else {
        if (typeof cur[key][idx] !== 'object' || cur[key][idx] === null) cur[key][idx] = {};
        cur = cur[key][idx];
      }
    } else {
      const key = parts[p];
      if (last) cur[key] = (!overwrite && (key in cur)) ? [].concat(cur[key], value) : value;
      else {
        if (typeof cur[key] !== 'object' || cur[key] === null || Array.isArray(cur[key])) cur[key] = {};
        cur = cur[key];
      }
    }
  }
};

OG.core.render.register('form', (node, el, inst) => OG.form.mount(node, el, inst));

Object.keys(OG.form.fieldTypes).forEach((t) =>
  OG.core.render.register(t, (node, el, inst) => OG.form.renderInto(el, [node], inst)));

OG.core.render.register('group', async (node, el, inst) => {
  const wrap = document.createElement('div');
  wrap.className = 'og-group';
  OG.core.render.ident(wrap, 'og-group', node.id);
  if (node.label) wrap.insertAdjacentHTML('beforeend', `<div class="og-group-label">${node.label}</div>`);

  const box = document.createElement('div');
  box.className = 'og-cols og-cols-' + (node.cols || 1);
  await OG.form.renderInto(box, node.fields, inst);

  wrap.appendChild(box);
  el.appendChild(wrap);
});
