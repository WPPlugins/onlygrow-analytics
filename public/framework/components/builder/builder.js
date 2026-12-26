OG.builder = OG.builder || {};
OG.builder._n = 0;

const _bEsc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const _bIco = (n) => (OG.icons && OG.icons.get(n)) || '';
const _bCols = (n) => `<svg viewBox="0 0 30 18" aria-hidden="true">${Array.from({ length: n }, (_, i) => {
  const w = (30 - (n - 1) * 2) / n;
  return `<rect x="${(i * (w + 2)).toFixed(1)}" y="0" width="${w.toFixed(1)}" height="18" rx="2"/>`;
}).join('')}</svg>`;

OG.builder._resolve = (ref) => (typeof ref === 'string' ? ref.split('.').reduce((o, k) => (o ? o[k] : null), window) : ref) || [];
OG.builder._fn = (ref) => (typeof ref === 'function' ? ref : OG.builder._resolve(ref));

OG.builder.mount = async function (node, el, inst) {
  if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
  const ref = OG.builder._resolve(node.elements);
  const defs = (typeof ref === 'function' ? ref(inst) : ref) || [];
  const b = {
    node, inst, uid: 'ogbd' + (++OG.builder._n), seq: 0, mode: node.mode === 'live' ? 'live' : 'edit',
    defs, byId: new Map(defs.map(d => [d.id, d])), value: { rows: [] },
  };
  b.t = (key, fb) => { const s = inst && inst.t ? inst.t('{{core.builder.' + key + '}}') : ''; return s && !s.includes('core.builder.') ? s : fb; };
  const wrap = document.createElement('div');
  wrap.className = 'og-builder-field';
  if (node.id) wrap.id = node.id;
  OG.core.render.ident(wrap, 'og-builder', node.id);
  wrap.innerHTML = '<div class="og-builder"></div>';
  el.appendChild(wrap);
  b.wrap = wrap; b.root = wrap.firstChild;
  wrap._ogBuilder = b;
  let saved = null;
  if (node.save && node.id) { try { saved = OG.cache.local.get('builder.' + node.id); } catch (e) {  } }
  OG.builder._import(b, saved || (typeof node.value === 'string' ? OG.builder._resolve(node.value) : node.value));
  b.root.addEventListener('click', (e) => OG.builder._click(b, e));
  OG.builder.render(b);
  return b;
};

OG.builder._import = (b, v) => {
  const rows = v && Array.isArray(v.rows) ? v.rows : [];
  b.value = { rows: rows.map(r => {
    const cols = Math.max(1, Math.min(3, parseInt(r.cols, 10) || 1));
    const cells = Array.from({ length: cols }, (_, i) => ((r.cells || [])[i] || []).map(e => ({ uid: e.uid || OG.builder._id(b), el: e.el, op: e.op, opts: e.opts })));
    return { id: r.id || OG.builder._id(b), cols, cells };
  }) };
};
OG.builder._id = (b) => b.uid + '-' + (++b.seq);
OG.builder._export = (b) => JSON.parse(JSON.stringify(b.value));
OG.builder._count = (b, id) => b.value.rows.reduce((n, r) => n + r.cells.flat().filter(e => e.el === id).length, 0);

OG.builder.render = function (b) {
  const edit = b.mode === 'edit';
  b.root.className = 'og-builder is-' + b.mode;
  const tool = (act, ico, label, extra = '') => `<button type="button" class="og-builder-tool${extra}" data-b-act="${act}" title="${_bEsc(label)}" aria-label="${_bEsc(label)}">${_bIco(ico)}</button>`;
  const rows = b.value.rows.map((r, ri) => {
    const cells = r.cells.map((cell, ci) => {
      const els = cell.map((e, ei) => {
        const def = b.byId.get(e.el);
        const tools = edit ? `<div class="og-builder-tools is-el">${tool('el-edit', 'settings', b.t('edit', 'Opciones'))}`
          + (ei > 0 ? tool('el-up', 'chevron-down', b.t('up', 'Subir'), ' is-up') : '')
          + (ei < cell.length - 1 ? tool('el-down', 'chevron-down', b.t('down', 'Bajar')) : '')
          + (ci > 0 ? tool('el-left', 'chevron-left', b.t('left', 'A la izquierda')) : '')
          + (ci < r.cells.length - 1 ? tool('el-right', 'chevron-right', b.t('right', 'A la derecha')) : '')
          + tool('el-del', 'x', b.t('remove', 'Quitar')) + '</div>' : '';
        const tag = edit ? `<div class="og-builder-el-tag">${_bIco(def ? def.icon : 'help-circle')}<span>${_bEsc(def ? def.label : e.el)}</span></div>` : '';
        return `<div class="og-builder-el" data-uid="${_bEsc(e.uid)}">${tools}${tag}<div class="og-builder-el-body"></div></div>`;
      }).join('');
      const add = edit ? `<button type="button" class="og-builder-add is-el" data-b-act="el-add" aria-label="${_bEsc(b.t('add_el', 'Añadir elemento'))}">${_bIco('plus')}</button>` : '';
      return `<div class="og-builder-cell" data-cell="${ci}">${els}${add}</div>`;
    }).join('');
    const tools = edit ? `<div class="og-builder-tools is-row">`
      + (ri > 0 ? tool('row-up', 'chevron-down', b.t('up', 'Subir'), ' is-up') : '')
      + (ri < b.value.rows.length - 1 ? tool('row-down', 'chevron-down', b.t('down', 'Bajar')) : '')
      + tool('row-del', 'trash', b.t('remove_row', 'Quitar fila')) + '</div>' : '';
    const tablet = Math.min(r.cols, 2);
    return `<section class="og-builder-row" data-row="${_bEsc(r.id)}">${tools}`
      + `<div class="og-cols og-desktop-${r.cols} og-tablet-${tablet} og-mobile-1 og-builder-cols">${cells}</div></section>`;
  }).join('');
  const addRow = edit ? `<button type="button" class="og-builder-add is-row" data-b-act="row-add" aria-label="${_bEsc(b.t('add_row', 'Añadir fila'))}">${_bIco('plus')}</button>` : '';
  const empty = !b.value.rows.length && !edit ? `<p class="og-builder-empty">${_bEsc(b.t('empty', 'Este layout aún está vacío.'))}</p>` : '';
  b.root.innerHTML = rows + addRow + empty;
  b.value.rows.forEach((r) => r.cells.forEach((cell) => cell.forEach((e) => {
    const def = b.byId.get(e.el);
    const body = b.root.querySelector(`.og-builder-el[data-uid="${CSS.escape(e.uid)}"] .og-builder-el-body`);
    const fn = def && OG.builder._fn(def.render);
    if (!body) return;
    if (typeof fn !== 'function') { body.innerHTML = `<p class="og-builder-missing">${_bEsc(e.el)}</p>`; return; }
    try {
      const out = fn(b.inst, body, e.opts, { mode: b.mode, cols: r.cols, def, builder: b, op: e.op });
      if (out && typeof out.catch === 'function') out.catch(err => console.error('[OG] builder element', e.el, err));
    } catch (err) { console.error('[OG] builder element', e.el, err); }
  })));
};

OG.builder._changed = function (b) {
  const value = OG.builder._export(b);
  if (b.node.save && b.node.id) { try { OG.cache.local.set('builder.' + b.node.id, value); } catch (e) {  } }
  b.wrap.dispatchEvent(new CustomEvent('og:builder:change', { bubbles: true, detail: { value } }));
  if (b.node.onChange && b.inst) b.inst._runHook(b.node.onChange, b.wrap);
  OG.builder.render(b);
};

OG.builder._click = async function (b, e) {
  const btn = e.target.closest('[data-b-act]');
  if (!btn || !b.root.contains(btn)) return;
  e.preventDefault();
  const act = btn.dataset.bAct;
  const rowEl = btn.closest('.og-builder-row');
  const ri = rowEl ? b.value.rows.findIndex(r => r.id === rowEl.dataset.row) : -1;
  const row = b.value.rows[ri];
  const cellEl = btn.closest('.og-builder-cell');
  const cell = row && cellEl ? row.cells[+cellEl.dataset.cell] : null;
  const elEl = btn.closest('.og-builder-el');
  const ei = cell && elEl ? cell.findIndex(x => x.uid === elEl.dataset.uid) : -1;
  const swap = (list, i, j) => { [list[i], list[j]] = [list[j], list[i]]; };

  if (act === 'row-add') return OG.builder._layouts(b, btn);
  if (act === 'row-up' && ri > 0) { swap(b.value.rows, ri, ri - 1); return OG.builder._changed(b); }
  if (act === 'row-down' && ri < b.value.rows.length - 1) { swap(b.value.rows, ri, ri + 1); return OG.builder._changed(b); }
  if (act === 'row-del') {
    const drop = () => { b.value.rows.splice(ri, 1); OG.builder._changed(b); };
    return row.cells.flat().length ? OG.builder._confirm(b, drop) : drop();
  }
  if (act === 'el-up' && ei > 0) { swap(cell, ei, ei - 1); return OG.builder._changed(b); }
  if (act === 'el-down' && ei < cell.length - 1) { swap(cell, ei, ei + 1); return OG.builder._changed(b); }
  if (act === 'el-del') { cell.splice(ei, 1); return OG.builder._changed(b); }
  if (act === 'el-left' || act === 'el-right') {
    const to = row.cells[+cellEl.dataset.cell + (act === 'el-left' ? -1 : 1)];
    if (!to || !cell[ei]) return;
    if (to[ei]) [cell[ei], to[ei]] = [to[ei], cell[ei]];
    else to.push(cell.splice(ei, 1)[0]);
    return OG.builder._changed(b);
  }
  if (act === 'el-add' || act === 'el-edit') {
    const editing = act === 'el-edit' ? cell[ei] : null;
    const fits = b.defs.filter(d => (!d.fits || d.fits.includes(row.cols))
      && (!d.max || OG.builder._count(b, d.id) < d.max || (editing && editing.el === d.id)));
    if (!fits.length) return;
    if (!OG.filter || !OG.filter.choose) await OG.core.components.ensure('filter');
    const r = await OG.filter.choose(btn, {
      filters: fits.map(d => ({ id: d.id, label: d.label, icon: d.icon, category: d.category, desc: d.desc, fields: d.fields || [], ops: d.ops, keywords: d.keywords })),
      categories: b.node.categories, applyLabel: editing ? b.t('save', 'Guardar') : b.t('add', 'Añadir'),
    }, b.inst, editing ? { id: editing.el, op: editing.op, value: editing.opts } : null);
    if (!r) return;
    if (r.remove) { cell.splice(ei, 1); return OG.builder._changed(b); }
    if (editing) Object.assign(editing, { el: r.id, op: r.op, opts: r.value });
    else cell.push({ uid: OG.builder._id(b), el: r.id, op: r.op, opts: r.value });
    return OG.builder._changed(b);
  }
};

OG.builder._layouts = function (b, btn) {
  const old = b.root.querySelector('.og-builder-pop');
  if (old) { old.remove(); return; }
  const pop = document.createElement('div');
  pop.className = 'og-builder-pop';
  pop.innerHTML = (b.node.layouts || [1, 2, 3]).map(n => `<button type="button" class="og-builder-layout" data-cols="${n}">`
    + `${_bCols(n)}<span>${_bEsc(b.t('cols_' + n, n === 1 ? '1 columna' : n + ' columnas'))}</span></button>`).join('');
  btn.insertAdjacentElement('afterend', pop);
  const close = () => { pop.remove(); document.removeEventListener('mousedown', out, true); };
  const out = (e) => { if (!pop.contains(e.target) && e.target !== btn && !btn.contains(e.target)) close(); };
  document.addEventListener('mousedown', out, true);
  pop.addEventListener('click', (e) => {
    const l = e.target.closest('[data-cols]');
    if (!l) return;
    const cols = +l.dataset.cols;
    b.value.rows.push({ id: OG.builder._id(b), cols, cells: Array.from({ length: cols }, () => []) });
    close();
    OG.builder._changed(b);
  });
  pop.querySelector('button').focus();
};

OG.builder._confirm = function (b, yes) {
  OG.builder._pending = yes;
  OG.openModal({
    inst: b.inst, title: b.t('confirm_title', 'Quitar fila'), size: 'sm', position: 'center',
    html: `<p>${_bEsc(b.t('confirm_text', 'Esta fila tiene elementos. ¿Quitarla con todo lo que tiene?'))}</p>`,
    footer: [
      { type: 'button', label: b.t('cancel', 'Cancelar'), variant: 'ghost', close: true },
      { type: 'button', label: b.t('remove', 'Quitar'), variant: 'danger', onClick: 'OG.builder._confirmed', close: true, default: true },
    ],
  });
};
OG.builder._confirmed = () => { const f = OG.builder._pending; OG.builder._pending = null; if (f) f(); };

OG.core.render.register('builder', (node, el, inst) => OG.builder.mount(node, el, inst));

const _bOf = (el) => (el && el._ogBuilder) || (el && el.closest && el.closest('.og-builder-field') && el.closest('.og-builder-field')._ogBuilder) || null;
OG.builder.value = (el) => { const b = _bOf(el); return b ? OG.builder._export(b) : null; };
OG.builder.set = (el, v) => { const b = _bOf(el); if (b) { OG.builder._import(b, v); OG.builder.render(b); } };
OG.builder.mode = (el, mode) => { const b = _bOf(el); if (b) { b.mode = mode === 'live' ? 'live' : 'edit'; OG.builder.render(b); } };
