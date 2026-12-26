OG.uploader = OG.uploader || {};

OG.uploader.input = {

  control(up, node) {
    const el = document.createElement('input');
    el.type = 'text';
    el.className = 'og-input';
    el.name = node.name;
    el.placeholder = node.placeholder || ' ';
    if (node.readonly)  el.readOnly = true;
    if (node.required)  el.required = true;
    if (node.maxLength) el.maxLength = node.maxLength;
    up.input = el;
    return el;
  },

  row(up, node, wrap) {
    const api = OG.uploader;
    const row = document.createElement('div');
    row.className = 'og-up-row';

    const box = document.createElement('div');
    box.className = 'og-up-inbox';
    box.appendChild(up.input || this.control(up, node));
    box.appendChild(this.eye(up));
    row.appendChild(box);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'og-btn og-btn-outline og-btn-sm og-up-pick';
    btn.innerHTML = api.ico('upload') + '<span>'
      + (node.buttonLabel || up.inst.t('{{core.uploader.picker.pick}}')) + '</span>';
    btn.addEventListener('click', () => api.openPicker(up));
    row.appendChild(btn);

    wrap.appendChild(row);
    return row;
  },

  eye(up) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'og-up-eye';
    btn.title = up.inst.t('{{core.preview.see}}');
    btn.innerHTML = OG.uploader.ico('maximize');
    btn.addEventListener('click', () => OG.preview.open(up.input.value, { inst: up.inst }));
    return btn;
  },

  write(up) {
    if (!up.input) return;
    up._writing = true;
    up.input.value = up.picked.length ? String(OG.uploader.value(up)[0] || '') : '';
    up.input.dispatchEvent(new Event('change', { bubbles: true }));
    up._writing = false;
  }
};
