OG.form = OG.form || {};

OG.form._toggleChecklistItem = async function (item, on, savedOpts, inst) {
  const opts = item.querySelector('.og-checklist-opts');
  opts.innerHTML = '';
  if (!on || !item.dataset.part) return;
  await OG.core.render.node({ type: 'view', src: item.dataset.part }, opts, inst);
  const values = savedOpts || JSON.parse(item.dataset.defaults || '{}');
  OG.form._fillOpts(opts, values);
  await OG.form.loadRemoteSelects(opts, inst);
  OG.form._fillOpts(opts, values);
  OG.expander.scan(opts, inst);
  OG.form.format.scan(opts);
  const form = item.closest('form');
  if (form) OG.form.conditions.init(form);
};

OG.form._fillOpts = function (opts, values) {
  for (const [k, v] of Object.entries(values || {})) {
    const el = opts.querySelector('[name="' + (window.CSS ? CSS.escape(k) : k) + '"]');
    if (!el) continue;
    if (el.type === 'checkbox') el.checked = !!v;
    else el.value = v == null ? '' : v;
  }
};

OG.form._renderChecklist = function (box, form, inst, saved) {
  const tpl = box.dataset.source;
  const { url, ready } = OG.form._resolveSource(tpl, form);
  const key = ready ? url : '';
  if (box.dataset.rendered === key && saved == null) return box._clLock || Promise.resolve();
  box.dataset.rendered = key;
  box._clLock = (async () => {
    box.innerHTML = '';
    if (!ready) return;
    let list = [];
    try {
      const data = await OG.http.get(inst.apiUrl(url), { headers: OG.auth.headers(inst), cache: 'select.' + url });
      list = OG.form._listFrom(data);
    } catch (e) { console.error('[OG] checklist-from', url, e); return; }
    if (!list.length) return;

    const vK = box.dataset.value, lK = box.dataset.label, dK = box.dataset.desc;
    const pK = box.dataset.part, oK = box.dataset.optionsKey;
    for (const it of list) {
      const slug = String(it[vK]);
      const wrap = document.createElement('div');
      wrap.className = 'og-checklist-item';
      wrap.dataset.slug = slug;
      wrap.dataset.part = (pK && it[pK]) || '';
      wrap.dataset.defaults = JSON.stringify((oK && it[oK]) || {});
      wrap.dataset.item = JSON.stringify(it);
      const on = saved == null
        ? !!it.checked
        : !!(saved[slug] && saved[slug].enabled !== false);
      const same = (a, b) => String(a).toLowerCase().replace(/[\s_-]+/g, '') === String(b).toLowerCase().replace(/[\s_-]+/g, '');
      const desc = (dK && it[dK] && !same(it[dK], it[lK] || slug)) ? '<span class="og-checklist-desc">' + it[dK] + '</span>' : '';
      const info = (cls) => '<span class="' + cls + '"><span class="og-checklist-title">' + (it[lK] || slug) + '</span>' + desc + '</span>';
      wrap.innerHTML = box.dataset.switch
        ? '<label class="og-setting og-checklist-head">' + info('og-setting-desc og-checklist-info')
          + '<input type="checkbox" role="switch" class="og-switch og-checklist-check"' + (on ? ' checked' : '') + '>'
          + '</label><div class="og-checklist-opts"></div>'
        : '<label class="og-checklist-head">'
          + '<input type="checkbox" class="og-checklist-check"' + (on ? ' checked' : '') + '>'
          + info('og-checklist-info') + '</label><div class="og-checklist-opts"></div>';
      box.appendChild(wrap);
      wrap.querySelector('.og-checklist-check').addEventListener('change', (e) =>
        OG.form._toggleChecklistItem(wrap, e.target.checked, null, inst));
      if (on) await OG.form._toggleChecklistItem(wrap, true, saved?.[slug]?.options || null, inst);
    }
  })();
  return box._clLock;
};

OG.form.collectChecklists = function (form, data) {
  for (const box of [...form.querySelectorAll('.og-checklist-from')]) {
    const out = {};
    for (const item of [...box.querySelectorAll('.og-checklist-item')]) {
      const chk = item.querySelector('.og-checklist-check');
      const options = {};
      for (const el of [...item.querySelectorAll('.og-checklist-opts [name]')]) {
        delete data[el.name];
        if (!el.disabled) options[el.name] = el.type === 'checkbox' ? el.checked : el.value;
      }
      if (!chk || !chk.checked) continue;
      const defaults = JSON.parse(item.dataset.defaults || '{}');
      out[item.dataset.slug] = { enabled: true, options: Object.keys(options).length ? options : defaults };
    }
    if (box.dataset.into) OG.form._assign(data, box.dataset.into, out);
  }
};

OG.form.refreshChecklists = async function (root, inst, values) {
  const form = (root.closest && root.closest('form')) || root;
  for (const box of [...root.querySelectorAll('.og-checklist-from')]) {
    if (box._clLock) { try { await box._clLock; } catch (e) {  } }
    const saved = box.dataset.into ? OG.form._deepGet(values, box.dataset.into) : values;
    box.dataset.rendered = ' ';
    await OG.form._renderChecklist(box, form, inst, saved ?? null);
  }
};

OG.form._deepGet = function (obj, ruta) {
  return String(ruta).split('.').reduce((o, k) => (o == null ? o : o[k]), obj);
};

OG.core.render.register('checklist-from', async (node, el, inst) => {
  const box = document.createElement('div');
  box.className = 'og-checklist-from';
  box.dataset.source     = node.source || '';
  box.dataset.value      = node.value || 'value';
  box.dataset.label      = node.label || 'label';
  box.dataset.desc       = node.desc || '';
  box.dataset.part       = node.part || 'part';
  box.dataset.optionsKey = node.options || 'options';
  box.dataset.into       = node.into || '';
  if (node.switch) { box.dataset.switch = '1'; box.classList.add('og-checklist-switch'); }
  if (node.title || node.hint) {
    const field = document.createElement('div');
    field.className = 'og-field og-field-checklist';
    if (node.title) field.insertAdjacentHTML('beforeend', '<span class="og-field-label">' + node.title + '</span>');
    field.appendChild(box);
    if (node.hint) field.insertAdjacentHTML('beforeend', '<span class="og-field-hint">' + node.hint + '</span>');
    el.appendChild(field);
  } else {
    el.appendChild(box);
  }

  const form = el.closest('form') || el;
  form.addEventListener('change', () => OG.form._renderChecklist(box, form, inst, null));
  await OG.form._renderChecklist(box, form, inst, null);
});
