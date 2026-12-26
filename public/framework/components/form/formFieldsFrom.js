OG.form = OG.form || {};

OG.form._fieldFromSchema = function (f, into) {
  const field = {
    name:     into ? into + '.' + f.name : f.name,
    label:    f.label || f.name,
    required: !!f.required,
    hint:     f.help || ''
  };
  if (f.default !== undefined && f.default !== null) field.value = f.default;
  if (f.rows   !== undefined && f.rows   !== null) field.rows   = f.rows;
  if (f.expand !== undefined && f.expand !== null) field.expand = f.expand;
  if (f.placeholder) field.placeholder = f.placeholder;
  if (f.maxLength)   field.maxLength   = f.maxLength;

  if (f.type === 'select' && Array.isArray(f.options)) {
    field.type    = 'select';
    field.options = f.options.map((o) =>
      (o && typeof o === 'object') ? o : { value: String(o), label: String(o) });
    if (!f.required) field.options.unshift({ value: '', label: f.emptyLabel || '— por defecto —' });
    return field;
  }
  if (f.secret)          { field.type = 'password'; return field; }
  if (f.type === 'int')  { field.type = 'number';   return field; }
  if (f.type === 'bool') { field.type = 'checkbox'; return field; }
  if (f.type === 'text') { field.type = 'textarea'; return field; }
  field.type = 'text';
  return field;
};

OG.form._renderFieldsFrom = function (box, form, inst) {
  const item = box.closest('.og-repeater-item');
  const onEl = item
    ? OG.form._ownFieldEl(item, box.dataset.on)
    : OG.form._fieldEl(form, box.dataset.on);
  const val  = onEl ? String(onEl.value || '') : '';
  if (box.dataset.rendered === val) return box._ffLock || Promise.resolve();
  box.dataset.rendered = val;
  box._ffLock = (async () => {
    box.innerHTML = '';
    if (val === '') return;
    let items = [];
    try {
      const data = await OG.http.get(inst.apiUrl(box.dataset.source),
        { headers: OG.auth.headers(inst), cache: 'select.' + box.dataset.source });
      items = OG.form._listFrom(data);
    } catch (e) { console.error('[OG] fields-from', box.dataset.source, e); return; }
    const row    = items.find((r) => String(r[box.dataset.match]) === val);
    const schema = (row && row[box.dataset.schema]) || [];
    const into   = box.dataset.into;
    const fields = schema.map((f) => OG.form._fieldFromSchema(f, into));
    await OG.form.renderInto(box, fields, inst);

    if (item) {
      const list = item.parentElement;
      if (list && OG.form.repeater) OG.form.repeater.reindex(list);

      OG.form._fillFieldsFromRow(box, item);
    }
  })();
  return box._ffLock;
};

OG.form._ownFieldEl = function (item, name) {
  if (!name) return null;
  const own = item.parentElement;
  for (const ctrl of item.querySelectorAll('[name]')) {
    if (ctrl.closest('.og-repeater-items') !== own) continue;
    if ((ctrl.dataset.ogName || ctrl.getAttribute('name')) === name) return ctrl;
  }
  return null;
};

OG.form._fillFieldsFromRow = function (box, item) {
  const into  = box.dataset.into;
  const row   = item._ogRow || {};
  const saved = into ? (OG.form._deepGet(row, into) || {}) : row;
  for (const [k, v] of Object.entries(saved || {})) {
    const el = OG.form._ownFieldEl(item, into ? into + '.' + k : k);
    if (el && el.type !== 'checkbox') el.value = v == null ? '' : v;
  }
};

OG.form.refreshFieldsFrom = async function (root, inst, values) {
  const form = (root.closest && root.closest('form')) || root;
  for (const box of [...root.querySelectorAll('.og-fields-from')]) {
    await OG.form._renderFieldsFrom(box, form, inst);
    if (box.closest('.og-repeater-item')) continue;
    const into  = box.dataset.into;
    const saved = into ? (OG.form._deepGet(values, into) || {}) : values;
    for (const [k, v] of Object.entries(saved || {})) {
      const el = box.querySelector('[name="' + (into ? into + '.' + k : k) + '"]');
      if (el && el.type !== 'checkbox') el.value = v == null ? '' : v;
    }
  }
};

OG.core.render.register('fields-from', async (node, el, inst) => {
  const box = document.createElement('div');
  box.className = 'og-fields-from';
  box.dataset.on     = node.on || '';
  box.dataset.source = node.source || '';
  box.dataset.match  = node.match || 'code';
  box.dataset.schema = node.schema || 'schema';
  box.dataset.into   = node.into || '';
  el.appendChild(box);

  const form = el.closest('form') || el;
  form.addEventListener('change', () => OG.form._renderFieldsFrom(box, form, inst));
  await OG.form._renderFieldsFrom(box, form, inst);
});
