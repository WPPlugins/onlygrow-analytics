OG.form = OG.form || {};

OG.form.validation = {
  messages: {
    required: 'Este campo es obligatorio',
    email:    'Email no válido',
    pattern:  'Formato no válido',
    min:      'Valor demasiado bajo',
    max:      'Valor demasiado alto',
    equals:   'El texto no coincide',
    minItems: 'Elige al menos {n}',
    maxItems: 'Elige como mucho {n}'
  },

  validate(form, fields) {
    this.clear(form);
    const declared = {};
    for (const f of this.flatten(fields)) declared[f.name] = f;

    let ok = true;
    let firstBad = null;
    const seen = {};
    for (const control of form.querySelectorAll('[name]')) {
      const name = control.getAttribute('name');
      if (!name || seen[name]) continue;
      seen[name] = true;
      if (control.disabled) continue;

      const f = declared[name] || this.fromDom(control, name);
      if (!f) continue;

      const err = this.check(f, OG.form.conditions.value(form, name), form);
      if (err) { ok = false; this.mark(control, err); if (!firstBad) firstBad = control; }
    }

    if (firstBad) {
      if (OG.tabs && OG.tabs.revealFor) OG.tabs.revealFor(firstBad);
      this.revealItem(firstBad);
      try { firstBad.focus(); } catch (e) {  }
    }
    return ok;
  },

  revealItem(el) {
    let node = el && el.parentElement ? el.parentElement : null;
    while (node && !node.classList.contains('og-form')) {
      if (node.classList.contains('og-repeater-item--accordion') || node.classList.contains('og-section'))
        node.classList.add('is-open');
      node = node.parentElement;
    }
  },

  instanceFor(el) {
    const all = Object.values(OG.instances || {});
    return all.find(i => i.el && el && i.el.contains(el)) || (all.length === 1 ? all[0] : null);
  },

  text(k, form) {
    const inst = this.instanceFor(form);
    const key = 'core.form.' + k;
    const s = inst && inst.t ? inst.t('{{' + key + '}}') : '';
    return s && s !== key && s !== '{{' + key + '}}' ? s : this.messages[k];
  },

  check(f, val, form) {
    const empty = val === '' || val == null || val === false;
    const msg = (k) => (f.errors && f.errors[k]) || this.text(k, form);

    if (f.minItems != null || f.maxItems != null) {
      let n = 0;
      try { const v = empty ? [] : JSON.parse(val); n = Array.isArray(v) ? v.length : 1; } catch (e) { n = empty ? 0 : 1; }
      if (f.required && !n) return msg('required');
      if (f.minItems != null && n < f.minItems) return msg('minItems').replace('{n}', f.minItems);
      if (f.maxItems != null && n > f.maxItems) return msg('maxItems').replace('{n}', f.maxItems);
      return null;
    }
    if (f.required && empty) return msg('required');
    if (empty) return null;
    if (f.type === 'email' && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(val)) return msg('email');
    if (f.pattern && !new RegExp(f.pattern).test(val))                return msg('pattern');
    if (f.min != null && parseFloat(val) < f.min)                    return msg('min');
    if (f.max != null && parseFloat(val) > f.max)                    return msg('max');
    if (f.equals != null && !this.same(val, f.equals, f.equalsCase))  return msg('equals');
    return null;
  },

  same(val, expected, exact) {
    const a = String(val), b = String(expected);
    return exact ? a === b : a.trim().toLowerCase() === b.trim().toLowerCase();
  },

  bindLive(form, fields) {
    if (form._ogLive) return;
    form._ogLive = true;
    const declared = {};
    for (const f of this.flatten(fields)) declared[f.name] = f;
    const run = (e) => {
      const control = e.target;
      if (!control || !control.hasAttribute || !control.hasAttribute('data-og-live') || control.disabled) return;
      const name = control.getAttribute('name');
      const f = declared[name] || this.fromDom(control, name);
      this.unmark(control);
      if (!f) return;
      const val = OG.form.conditions.value(form, name);
      if (val === '' || val == null || val === false) return;
      const err = this.check(f, val, form);
      if (err) this.mark(control, err);
    };
    form.addEventListener('input', run);
    form.addEventListener('change', run);
  },

  unmark(control) {
    const field = control.closest('.og-field') || control.closest('.og-cond');
    if (!field) return;
    field.classList.remove('og-invalid');
    field.querySelectorAll(':scope > .og-field-error').forEach(e => e.remove());
    let el = field.parentElement;
    while (el && !el.classList.contains('og-form')) {
      if (el.classList.contains('og-has-invalid') && !el.querySelector('.og-invalid')) el.classList.remove('og-has-invalid');
      el = el.parentElement;
    }
  },

  fromDom(control, name) {
    const f = { name };
    if (control.required) f.required = true;
    const pattern = control.getAttribute('pattern'); if (pattern) f.pattern = pattern;
    const min = control.getAttribute('min'); if (min !== null && min !== '') f.min = parseFloat(min);
    const max = control.getAttribute('max'); if (max !== null && max !== '') f.max = parseFloat(max);
    const type = (control.getAttribute('type') || '').toLowerCase();
    if (type === 'email') f.type = 'email';
    const minI = control.getAttribute('data-og-min-items'); if (minI) f.minItems = parseInt(minI, 10);
    const maxI = control.getAttribute('data-og-max-items'); if (maxI) f.maxItems = parseInt(maxI, 10);
    const equals = control.getAttribute('data-og-equals');
    if (equals !== null) { f.equals = equals; if (control.hasAttribute('data-og-equals-case')) f.equalsCase = true; }
    return (f.required || f.pattern || f.min != null || f.max != null || f.type || f.equals != null
      || f.minItems != null || f.maxItems != null) ? f : null;
  },

  flatten(fields) {
    const out = [];
    for (const f of (fields || [])) {
      if (f.type === 'group') out.push(...this.flatten(f.fields));
      else if (f.name)        out.push(f);
    }
    return out;
  },

  mark(control, msg) {
    const field = control.closest('.og-field') || control.closest('.og-cond');
    if (!field) return;
    field.classList.add('og-invalid');
    field.insertAdjacentHTML('beforeend', `<div class="og-field-error">${msg}</div>`);
    this.flagContainers(field);
  },

  flagContainers(field) {
    let el = field.parentElement;
    while (el && !el.classList.contains('og-form')) {
      if (el.classList.contains('og-repeater-item') || el.classList.contains('og-repeater')
       || el.classList.contains('og-section')) el.classList.add('og-has-invalid');
      el = el.parentElement;
    }
  },

  clear(form) {
    form.querySelectorAll('.og-invalid').forEach(e => e.classList.remove('og-invalid'));
    form.querySelectorAll('.og-has-invalid').forEach(e => e.classList.remove('og-has-invalid'));
    form.querySelectorAll('.og-field-error').forEach(e => e.remove());
  }
};
