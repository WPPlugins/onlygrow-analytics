OG.form = OG.form || {};

const _req  = (f) => f.required ? ' <span class="og-required">*</span>' : '';
const _lbl  = (f) => f.label ? `<label class="og-field-label" for="${f.name}">${f.label}${_req(f)}</label>` : '';
const _hint = (f) => (f.hint ? `<span class="og-field-hint">${f.hint}</span>` : '')
  + (f.hintMore ? `<details class="og-field-more"><summary>${f.hintMoreLabel || 'More detail'}</summary>`
    + `<div class="og-field-more-body">${f.hintMore}</div></details>` : '');
const _wcls = (f, base) => base + (f.class ? ' ' + f.class : '');
const _esc  = (s) => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const _attr = (f, extra = '') =>
  `name="${f.name}" id="${f.name}"` +
  (f.placeholder ? ` placeholder="${f.placeholder}"` : '') +
  (f.maxLength ? ` maxlength="${+f.maxLength}"` : '') +
  (f.min != null ? ` min="${f.min}"` : '') +
  (f.max != null ? ` max="${f.max}"` : '') +
  (f.step != null ? ` step="${f.step}"` : '') +
  (f.required ? ' required' : '') +
  (f.focus ? ' data-focus' : '') +
  (f.format ? ` data-og-format="${_esc(f.format)}"` : '') +
  (f.equals != null ? ` data-og-equals="${_esc(f.equals)}"` : '') +
  (f.equalsCase ? ' data-og-equals-case' : '') +
  (f.live ? ' data-og-live' : '') +
  (f.value != null ? ` value="${f.value}"` : '') + ' ' + extra;
const _setting = (f, kind, control) =>
  `<div class="${_wcls(f, 'og-field og-field-setting og-field-' + kind)}">`
  + (f.desc != null ? _lbl(f) : '')
  + `<label class="og-setting" for="${f.name}">`
  + `<span class="og-setting-desc">${f.desc != null ? f.desc : (f.label || '') + _req(f)}</span>`
  + control + `</label>${_hint(f)}</div>`;
const _toggle = (f, control) =>
  `<div class="${_wcls(f, 'og-field og-field-toggle')}">`
  + `<label class="og-toggle" for="${f.name}">${control}`
  + `<span class="og-toggle-desc">${f.desc != null ? f.desc : (f.label || '') + _req(f)}</span></label>${_hint(f)}</div>`;
const _row  = (f, inner) => `<div class="${_wcls(f, 'og-field')}">${_lbl(f)}${inner}${_hint(f)}</div>`;
const _expand = (f) => f.expand
  ? ` data-og-expand="${typeof f.expand === 'string' ? _esc(f.expand) : ''}"` : '';

const _input = (type) => (f) => (f.row && (type === 'number' || type === 'text')
  ? _setting(f, 'input', `<input type="${type}" class="og-setting-input" ${_attr(f)}>`)
  : _row(f, `<input type="${type}" class="og-input" ${_attr(f)}>`));

OG.form.fieldTypes = {
  text:     _input('text'),
  email:    _input('email'),
  password: _input('password'),
  number:   _input('number'),
  date:     _input('date'),
  time:     _input('time'),

  textarea: (f) => _row(f,
    `<textarea class="og-input" rows="${f.rows || 3}"` + _expand(f) +
    ` ${_attr(f)}>${f.value || ''}</textarea>`),

  select: (f) => {
    const remote = f.source
      ? ` data-source="${_esc(f.source)}" data-source-value="${f.sourceValue || 'value'}"` +
        ` data-source-label="${f.sourceLabel || 'label'}"` +
        (f.sourceData ? ` data-source-data="${_esc((f.sourceData || []).join(','))}"` : '') +
        (f.cacheKey ? ` data-cache-key="${f.cacheKey}"` : '')
      : '';
    const opts = (f.options || []).map(o =>
      `<option value="${o.value}"${o.value == f.value ? ' selected' : ''}>${o.label}</option>`).join('');
    const body = (f.placeholder ? `<option value="">${f.placeholder}</option>` : '') + opts + `</select>`;
    if (f.row) {
      const ico = (OG.icons && OG.icons.get('selector')) || '';
      return _setting(f, 'select', `<select class="og-setting-select" ${_attr(f)}${remote}>` + body
        + `<span class="og-setting-ico" aria-hidden="true">${ico}</span>`);
    }
    return _row(f, `<select class="og-select" ${_attr(f)}${remote}>` + body);
  },

  hidden: (f) =>
    `<input type="hidden" name="${f.name}" id="${f.name}"` +
    (f.value != null ? ` value="${f.value}"` : '') +
    (f.mirror ? ` data-mirror="${f.mirror}" data-mirror-data="${f.mirrorData || f.mirror}"` : '') + '>',

  checkbox: (f) => {
    if (f.switch) {
      const sw = `<input type="checkbox" role="switch" class="og-switch${f.switch === 'text' ? ' og-switch-text' : ''}" id="${f.name}" name="${f.name}"${f.value ? ' checked' : ''}>`;
      return f.inline ? _toggle(f, sw) : _setting(f, 'switch', sw);
    }
    if (Array.isArray(f.options)) {
      const chosen = (Array.isArray(f.value) ? f.value : []).map(String);
      const items = f.options.map((o) => {
        const id = `${f.name}-${String(o.value).replace(/[^\w-]/g, '-')}`;
        const on = o.checked != null ? !!o.checked : chosen.includes(String(o.value));
        const lbl = o.label != null ? o.label : _esc(o.value);
        return `<label class="og-checks-i${o.disabled ? ' is-disabled' : ''}" for="${id}">`
          + `<input type="checkbox" id="${id}" name="${f.name}" value="${_esc(o.value)}" data-og-group${on ? ' checked' : ''}${o.disabled ? ' disabled' : ''}>`
          + `<span class="og-checks-lbl">${f.mono ? `<code>${lbl}</code>` : lbl}${o.badge ? ` <span class="og-badge">${o.badge}</span>` : ''}</span>`
          + (o.desc ? `<span class="og-checks-desc">${o.desc}</span>` : '') + '</label>';
      }).join('');
      return `<div class="${_wcls(f, 'og-field')}">${f.label ? `<span class="og-field-label">${f.label}${_req(f)}</span>` : ''}`
        + `<div class="og-checks${f.mono ? ' og-checks-mono' : ''}">${items}</div>${_hint(f)}</div>`;
    }
    const grupo = f.value != null && typeof f.value !== 'boolean';
    const id    = grupo ? `${f.name}-${String(f.value).replace(/[^\w-]/g, '-')}` : f.name;
    const line  = `<input type="checkbox" id="${id}" name="${f.name}"`
      + (grupo ? ` value="${_esc(f.value)}"` : '')
      + ((grupo ? f.checked : f.value) ? ' checked' : '') + '>'
      + (f.label ? `<label class="og-field-label" for="${id}">${f.label}${_req(f)}</label>` : '');
    return f.hint
      ? `<div class="${_wcls(f, 'og-field')}"><div class="og-field-inline">${line}</div>${_hint(f)}</div>`
      : `<div class="${_wcls(f, 'og-field og-field-inline')}">${line}</div>`;
  },

  radio: (f) => _row(f, f.buttons
    ? `<div class="og-btn-group og-btn-group-${f.variant || 'soft'}${f.size ? ' og-btn-group-' + f.size : ''}" role="radiogroup">` +
      (f.options || []).map((o) =>
        `<label class="og-btn-group-i"><input type="radio" class="og-btn-group-radio" name="${f.name}" value="${o.value}"${o.value == f.value ? ' checked' : ''}>`
        + (o.icon && OG.icons && OG.icons.get ? `<span class="og-btn-ico">${OG.icons.get(o.icon)}</span>` : '')
        + `${o.label}</label>`).join('') +
      `</div>`
    : `<div class="og-radio-group">` +
      (f.options || []).map((o) =>
        `<label class="og-radio"><input type="radio" name="${f.name}" value="${o.value}"${o.value == f.value ? ' checked' : ''}> ${o.label}</label>`).join('') +
      `</div>`)
};

OG.form.renderField = (f) => {
  const fn = OG.form.fieldTypes[f.type];
  return fn ? fn(f) : '';
};
