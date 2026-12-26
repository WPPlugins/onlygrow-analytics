OG.form = OG.form || {};

const _CLONE_SVG   = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
const _CHEVRON_SVG = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>';
const _GRIP_SVG    = '<svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';

OG.form.repeater = {
  async mount(node, el, inst) {
    const wrap = document.createElement('div');
    wrap.className = 'og-repeater';
    OG.core.render.ident(wrap, 'og-repeater', node.id || node.name);
    if (node.label) wrap.insertAdjacentHTML('beforeend', `<div class="og-repeater-label">${node.label}</div>`);

    const list = document.createElement('div');
    list.className = 'og-repeater-items';
    list.dataset.name = node.name;
    list._oginst = inst;
    if (node.accordion && node.accordion.enabled) list._ogTitle = node.accordion.title || 'Item {n}';
    wrap.appendChild(list);

    if (node.accordion && node.accordion.enabled && node.accordion.sortable) {
      list.addEventListener('dragover', (e) => {
        if (!this._dragItem || this._dragList !== list) return;
        e.preventDefault();
        const after = this._afterElement(list, e.clientY);
        if (after == null) list.appendChild(this._dragItem);
        else               list.insertBefore(this._dragItem, after);
      });
    }

    const btn = node.buttons || {};
    const variants = Array.isArray(node.variants) ? node.variants : null;
    let addEl = null;
    if (btn.add !== false) {
      if (variants) {
        addEl = document.createElement('div');
        addEl.className = 'og-repeater-adds';
        for (const v of variants) {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'og-btn og-btn-outline og-btn-sm og-repeater-add';
          b.textContent = v.addText || ('+ ' + (v.key || ''));
          b.addEventListener('click', () => this.addItem(list, node, inst, v));
          addEl.appendChild(b);
        }
      } else {
        addEl = document.createElement('button');
        addEl.type = 'button';
        addEl.className = 'og-btn og-btn-outline og-btn-sm og-repeater-add';
        addEl.textContent = node.addText || '+ Añadir';
        addEl.addEventListener('click', () => this.addItem(list, node, inst));
      }
      wrap.appendChild(addEl);
    }
    list._addEl    = addEl;
    list._maxItems = (btn.max != null) ? btn.max : null;
    list._minItems = (btn.min != null) ? btn.min : null;
    OG.core.render.target(node, el).appendChild(wrap);

    list._fillQueue = Promise.resolve();
    list._ogFill = (rows) => {
      if (!Array.isArray(rows)) return list._fillQueue;
      list._fillQueue = list._fillQueue
        .then(() => this._fillNow(list, node, inst, variants, rows))
        .catch(e => console.error('[OG] repeater fill', list.dataset.name, e));
      return list._fillQueue;
    };

    if (variants) {
      for (const v of variants)
        for (let i = 0; i < (v.initial || 0); i++) await this.addItem(list, node, inst, v);
    } else {
      const initial = node.initial != null ? node.initial : 1;
      for (let i = 0; i < initial; i++) await this.addItem(list, node, inst);
    }
    this._collapseAll(list, node);
    this._sync(list);
  },

  async _fillNow(list, node, inst, variants, rows) {
    list.innerHTML = '';
    for (const row of rows) {
      const v = variants ? variants.find(x => x.key === row._type) : null;
      await this.addItem(list, node, inst, v);
      await this.apply(list.lastElementChild, row);
    }
    this.reindex(list);
    this._collapseAll(list, node);
    this._sync(list);
  },

  async addItem(list, node, inst, variant) {
    const acc        = !!(node.accordion && node.accordion.enabled);
    const sortable   = acc && node.accordion.sortable;
    const alwaysOpen = acc && node.accordion.alwaysOpen;
    const fields     = (variant && variant.fields) || node.fields;
    const item = document.createElement('div');
    item.className = 'og-repeater-item'
      + (node.cloneable ? ' og-repeater-item--cloneable' : '')
      + (node.active && node.active.enabled ? ' og-repeater-item--activable' : '')
      + (acc ? ' og-repeater-item--accordion is-open' : '')
      + (alwaysOpen ? ' og-repeater-item--locked' : '');
    if (variant) {
      item.dataset.variant = variant.key;
      if (variant.title) item._ogTitle = variant.title;
    }

    const actions = document.createElement('div');
    actions.className = 'og-repeater-actions';

    let active = null;
    if (node.active && node.active.enabled) {
      active = document.createElement('input');
      active.type = 'checkbox';
      active.className = 'og-repeater-active';
      active.checked = true;
      active.title = node.active.label || 'Activo';
      active.setAttribute('name', node.active.name || 'activo');
      actions.appendChild(active);
    }

    let clone = null;
    if (node.cloneable) {
      clone = document.createElement('button');
      clone.type = 'button';
      clone.className = 'og-repeater-clone';
      clone.title = node.cloneText || 'Clonar';
      clone.innerHTML = _CLONE_SVG;
      actions.appendChild(clone);
    }

    let remove = null;
    if (!(node.buttons && node.buttons.remove === false)) {
      remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'og-repeater-remove';
      remove.title = node.removeText || 'Eliminar';
      remove.innerHTML = '&times;';
      actions.appendChild(remove);
    }

    let header = null, grip = null;
    if (acc) {
      header = document.createElement('div');
      header.className = 'og-repeater-item-header';
      if (sortable) {
        grip = document.createElement('span');
        grip.className = 'og-repeater-grip';
        grip.setAttribute('draggable', 'true');
        grip.title = (inst && inst.t && inst.t('{{core.form.drag}}') !== 'core.form.drag' && inst.t('{{core.form.drag}}')) || 'Arrastra para ordenar';
        grip.innerHTML = _GRIP_SVG;
        header.appendChild(grip);
      }
      const badge = (variant && variant.badge)
        ? `<span class="og-badge og-badge-${variant.badge.variant || 'info'} og-repeater-badge">${variant.badge.text || variant.key}</span>`
        : '';
      const toggle = alwaysOpen ? '' : `<span class="og-repeater-toggle">${_CHEVRON_SVG}</span>`;
      header.insertAdjacentHTML('beforeend', `${toggle}${badge}<span class="og-repeater-title"></span>`);
      header.appendChild(actions);
      item.appendChild(header);
    } else {
      item.appendChild(actions);
    }

    const body = document.createElement('div');
    body.className = 'og-repeater-item-fields';
    item.appendChild(body);
    list.appendChild(item);

    if (variant) body.insertAdjacentHTML('afterbegin', '<input type="hidden" name="_type" value="' + variant.key + '">');

    await OG.form.renderInto(body, fields, inst);
    await OG.form.loadRemoteSelects(body, inst);
    OG.expander.scan(body, inst);
    OG.form.format.scan(body);

    if (remove) remove.addEventListener('click', (e) => { e.stopPropagation(); item.remove(); this.reindex(list); this._sync(list); });
    if (clone)  clone.addEventListener('click', (e) => { e.stopPropagation(); this.cloneItem(list, node, inst, item); });
    if (active) {
      active.addEventListener('click', (e) => e.stopPropagation());
      active.addEventListener('change', () => item.classList.toggle('og-repeater-item--inactive', !active.checked));
    }
    if (grip)   this._bindDrag(grip, item, list);
    if (header && !alwaysOpen) header.addEventListener('click', () => this.toggle(list, item, node));
    this._bindTitle(item, list, inst);

    if (acc && node.accordion.single && !alwaysOpen) this.closeOthers(list, item);
    this.reindex(list);
    this._sync(list);
    const form = list.closest('form');
    if (form) OG.form.conditions.init(form);
  },

  _bindDrag(grip, item, list) {
    grip.addEventListener('click', (e) => e.stopPropagation());
    grip.addEventListener('dragstart', (e) => {
      this._dragItem = item; this._dragList = list;
      item.classList.add('og-repeater-dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', '');
    });
    grip.addEventListener('dragend', () => {
      item.classList.remove('og-repeater-dragging');
      const l = this._dragList;
      this._dragItem = this._dragList = null;
      if (l) this.reindex(l);
    });
  },

  _afterElement(list, y) {
    const items = [...list.querySelectorAll(':scope > .og-repeater-item:not(.og-repeater-dragging)')];
    return items.reduce((closest, child) => {
      const box = child.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      return (offset < 0 && offset > closest.offset) ? { offset, element: child } : closest;
    }, { offset: -Infinity }).element;
  },

  toggle(list, item, node) {
    const open = !item.classList.contains('is-open');
    if (open && node.accordion && node.accordion.single) this.closeOthers(list, item);
    item.classList.toggle('is-open', open);
  },

  closeOthers(list, keep) {
    [...list.children].forEach(o => { if (o !== keep) o.classList.remove('is-open'); });
  },

  _sync(list) { this._syncAdd(list); this._syncRemove(list); },

  _syncAdd(list) {
    if (!list._addEl || list._maxItems == null) return;
    list._addEl.style.display = (list.children.length >= list._maxItems) ? 'none' : '';
  },

  _syncRemove(list) {
    if (list._minItems == null) return;
    const lock = list.children.length <= list._minItems;
    [...list.children].forEach(item => {
      const x = item.querySelector(':scope > .og-repeater-actions > .og-repeater-remove')
             || item.querySelector(':scope > .og-repeater-item-header > .og-repeater-actions > .og-repeater-remove');
      if (x) x.style.display = lock ? 'none' : '';
    });
  },

  _collapseAll(list, node) {
    const acc = node.accordion;
    if (!(acc && acc.enabled && (acc.collapsed || acc.openFirst))) return;
    if (acc.alwaysOpen) return;
    [...list.children].forEach(item => item.classList.remove('is-open'));
    if (acc.openFirst && list.firstElementChild) list.firstElementChild.classList.add('is-open');
  },

  async cloneItem(list, node, inst, source) {
    if (list._maxItems != null && list.children.length >= list._maxItems) return;
    const data = this.snapshot(source);
    const variant = (source.dataset.variant && Array.isArray(node.variants))
      ? node.variants.find(v => v.key === source.dataset.variant) : null;
    await this.addItem(list, node, inst, variant);
    const clone = list.lastElementChild;
    this.apply(clone, data);
    const cb = clone.querySelector('.og-repeater-active');
    if (cb) clone.classList.toggle('og-repeater-item--inactive', !cb.checked);
    this.reindex(list);
  },

  snapshot(item) {
    const own = item.parentElement;
    const data = {};
    item.querySelectorAll('[name]').forEach(ctrl => {
      if (ctrl.closest('.og-repeater-items') !== own) return;
      const key = ctrl.dataset.ogName;
      if (key == null) return;
      if (ctrl.type === 'checkbox')   data[key] = ctrl.checked;
      else if (ctrl.type === 'radio') { if (ctrl.checked) data[key] = ctrl.value; }
      else                            data[key] = ctrl.value;
    });
    return data;
  },

  async apply(item, data) {
    const own = item.parentElement;
    item._ogRow = data;
    item.querySelectorAll('[name]').forEach(ctrl => {
      if (ctrl.closest('.og-repeater-items') !== own) return;
      const key = ctrl.dataset.ogName;
      if (key == null || !(key in data)) return;
      if (ctrl.type === 'checkbox')   ctrl.checked = !!data[key];
      else if (ctrl.type === 'radio') ctrl.checked = (ctrl.value === data[key]);
      else                            ctrl.value = data[key];
    });
    await this._applyNested(item, own, data);
  },

  async _applyNested(item, own, data) {
    for (const child of item.querySelectorAll('.og-repeater-items')) {
      if (child.parentElement.closest('.og-repeater-items') !== own) continue;
      const rows = data[child.dataset.name || ''];
      if (Array.isArray(rows) && child._ogFill) await child._ogFill(rows);
    }
  },

  _title(item, tpl, n, inst) {
    return OG.core.render.title.resolve(tpl, item, { vars: { n }, own: (c) => this._own(c, item), inst, index: n });
  },

  _own(ctrl, item) { return ctrl.closest('.og-repeater-items') === item.parentElement; },

  _bindTitle(item, list, inst) {
    const tpl = item._ogTitle || list._ogTitle;
    if (!OG.core.render.title.live(tpl)) return;
    const t = item.querySelector(':scope > .og-repeater-item-header > .og-repeater-title');
    if (!t) return;
    const update = () => { t.textContent = this._title(item, tpl, item.dataset.num || 1, inst); };
    OG.core.render.title.watch(item, (c) => this._own(c, item), update);
  },

  reindex(list) {
    let root = list, p;
    while ((p = root.parentElement && root.parentElement.closest('.og-repeater-items'))) root = p;
    this._level(root, '');
  },

  _level(list, prefix) {
    const name    = list.dataset.name || '';
    const listTpl = list._ogTitle;
    const counts  = {};
    [...list.children].forEach((item, i) => {
      const path = `${prefix}${name}[${i}]`;
      const idp  = path.replace(/[^a-z0-9]+/gi, '-') + '-';

      item.querySelectorAll('[name]').forEach(ctrl => {
        if (ctrl.closest('.og-repeater-items') !== list) return;
        if (ctrl.dataset.ogName == null) ctrl.dataset.ogName = ctrl.getAttribute('name');
        ctrl.setAttribute('name', `${path}.${ctrl.dataset.ogName}`);
        if (ctrl.id) {
          if (ctrl.dataset.ogId == null) ctrl.dataset.ogId = ctrl.id;
          ctrl.id = idp + ctrl.dataset.ogId;
        }
      });
      item.querySelectorAll('label[for]').forEach(lab => {
        if (lab.closest('.og-repeater-items') !== list) return;
        if (lab.dataset.ogFor == null) lab.dataset.ogFor = lab.getAttribute('for');
        lab.setAttribute('for', idp + lab.dataset.ogFor);
      });
      const tpl = item._ogTitle || listTpl;
      if (tpl) {
        const vkey = item.dataset.variant || '_';
        const n = (counts[vkey] = (counts[vkey] || 0) + 1);
        item.dataset.num = n;
        const t = item.querySelector(':scope > .og-repeater-item-header > .og-repeater-title');
        if (t) t.textContent = this._title(item, tpl, n, list._oginst);
      }

      item.querySelectorAll('.og-repeater-items').forEach(child => {
        if (child.parentElement.closest('.og-repeater-items') === list) this._level(child, `${path}.`);
      });
    });
  }
};

OG.core.render.register('repeater', (node, el, inst) => OG.form.repeater.mount(node, el, inst));
