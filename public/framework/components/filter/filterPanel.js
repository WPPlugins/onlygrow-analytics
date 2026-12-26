OG.filter = OG.filter || {};

OG.filter.open = async function (p, anchor, ctx = {}) {
  if (p.isOpen) OG.filter.close(p, true);
  p.ctx = { gid: ctx.gid || p.tree.groups[0].uid };
  p.anchor = p.layout === 'button' && p.trigger ? p.trigger : (anchor || p.box);
  const chip = anchor && anchor.closest ? anchor.closest('[data-uid]') : null;
  p.anchorSel = chip ? `.og-filter-chip[data-uid="${chip.dataset.uid}"]`
    : (anchor && anchor.dataset && anchor.dataset.act === 'add' ? `.og-filter-add[data-gid="${anchor.dataset.gid || ''}"]` : null);
  p.query = ''; p.active = 0;
  p.isOpen = true;
  p.pop.hidden = false;
  p.wrap.classList.add('is-open');
  p._outside = (e) => { if (!p.wrap.contains(e.target) && !(p.trigger && p.trigger.contains(e.target)) && !OG.filter._inFloating(e.target)) OG.filter.close(p); };
  document.addEventListener('mousedown', p._outside, true);
  const hit = ctx.uid ? OG.filter.find(p, ctx.uid) : null;
  if (hit) { p.ctx.gid = hit.group.uid; await OG.filter.showOptions(p, p.byId.get(hit.cond.id), hit.cond); }
  else if (ctx.id && p.byId.get(ctx.id)) await OG.filter.showOptions(p, p.byId.get(ctx.id), null);
  else OG.filter.showList(p);
};

OG.filter._inFloating = (t) => !!(t && t.closest && t.closest('.og-modal-layer, .og-tip, .og-dr-layer'));

OG.filter.close = function (p, silent) {
  if (!p.isOpen) return;
  p.isOpen = false; p.pop.hidden = true; p.pop.innerHTML = ''; p.view = null; p.def = null; p.form = null;
  p.wrap.classList.remove('is-open');
  document.removeEventListener('mousedown', p._outside, true);
  const was = p.editing || p.replacing; p.editing = null; p.replacing = null;
  if (was && !silent) OG.filter._paint(p);
  if (p.onClose) p.onClose();
};

OG.filter.showList = function (p) {
  p.view = 'list'; p.def = null; p.form = null;
  p.query = ''; p.active = 0;
  if (p.editing) { p.replacing = p.editing; p.editing = null; OG.filter._paint(p); }
  const top = p.layout === 'button' && (p.mode === 'advanced' || OG.filter.count(p))
    ? `<div class="og-filter-pop-bar">${p.mode === 'advanced' ? OG.filter.renderGroups(p) : OG.filter.renderBar(p)}</div>` : '';
  p.pop.innerHTML = top + OG.filter.renderList(p);
  p.pop.classList.remove('is-options');
  const q = p.pop.querySelector('.og-filter-q');
  if (q) q.focus();
  OG.filter.place(p);
};

OG.filter.relist = function (p) {
  const box = p.pop.querySelector('.og-filter-list');
  if (!box) return;
  const tmp = document.createElement('div');
  tmp.innerHTML = OG.filter.renderList(p);
  box.replaceWith(tmp.querySelector('.og-filter-list'));
  const a = p.pop.querySelector('.og-filter-opt.is-active');
  if (a) a.scrollIntoView({ block: 'nearest' });
};

OG.filter.showOptions = async function (p, def, cond) {
  if (!def || def.disabled) return;
  p.view = 'options'; p.def = def;
  p.editing = cond ? cond.uid : null;
  if (cond) p.replacing = null;
  p.draftOp = (cond && cond.op) || def.op || null;
  OG.filter._paint(p);
  p.pop.classList.add('is-options');
  p.pop.innerHTML = OG.filter.renderHead(p, def) + '<div class="og-filter-body"></div>' + OG.filter.renderFoot(p);
  const body = p.pop.querySelector('.og-filter-body');
  p.form = null;
  if (def.fields.length) {
    if (!OG.form) await OG.core.components.ensure('form');
    const seq = (p._formSeq = (p._formSeq || 0) + 1);
    await OG.core.render.node({ type: 'form', id: p.uid + '-f' + seq, fields: def.fields, onSubmit: 'OG.filter._submit' }, body, p.inst);
    if (seq !== p._formSeq || p.def !== def) return;
    p.form = body.querySelector('form');
    if (p.form) {
      p.form._ogFilter = p;
      if (cond) OG.filter._fill(p.form, cond.values);
    }
  }
  OG.filter.place(p);
  const first = body.querySelector('input:not([type=hidden]):not([disabled]), select, textarea, .og-picker-control');
  (first || p.pop.querySelector('[data-act="apply"]')).focus();
};

OG.filter._fill = (form, values) => { if (values && Object.keys(values).length) OG.form.fill(form, values); };

OG.filter._submit = (inst, form) => { if (form && form._ogFilter) OG.filter.apply(form._ogFilter); };

OG.filter.apply = function (p) {
  const def = p.def;
  if (!def) return;
  let values = {};
  if (p.form) {
    if (OG.form.validation && !OG.form.validation.validate(p.form, def.fields)) return;
    values = OG.form.collect(p.form);
  }
  const named = OG.filter.flat(def).length > 0;
  const hit = (p.editing || p.replacing) ? OG.filter.find(p, p.editing || p.replacing) : null;
  if (named && OG.filter.isEmpty(values)) {
    if (hit) hit.group.items = hit.group.items.filter(c => c !== hit.cond);
  } else {
    const own = def.summary ? OG.filter.describe(p, def, { values, op: p.draftOp }) : '';
    const text = own || (p.form && OG.filter.domText(p, def, p.form)) || OG.filter.describe(p, def, { values });
    if (hit) Object.assign(hit.cond, { id: def.id, op: p.draftOp, values, text });
    else {
      const g = OG.filter.group(p, p.ctx.gid) || p.tree.groups[0];
      g.items.push({ uid: OG.filter.uid(p), id: def.id, op: p.draftOp, values, text });
    }
  }
  OG.filter.close(p, true);
  OG.filter._sync(p, true);
};

OG.filter.removeEditing = function (p) {
  const uid = p.editing || p.replacing;
  const hit = uid ? OG.filter.find(p, uid) : null;
  if (hit) hit.group.items = hit.group.items.filter(c => c !== hit.cond);
  OG.filter.close(p, true);
  OG.filter._sync(p, true);
};

OG.filter.domText = function (p, def, form) {
  const parts = [];
  const esc = (n) => (window.CSS ? CSS.escape(n) : n);
  for (const f of OG.filter.flat(def)) {
    const els = [...form.querySelectorAll('[name="' + esc(f.name) + '"]')];
    if (!els.length || els[0].disabled) continue;
    const first = els[0];
    let labels = [];
    const pk = first.closest('.og-picker-field');
    if (pk && pk._ogPicker) labels = pk._ogPicker.selectedItems().map(i => i.label);
    else if (first.tagName === 'SELECT') labels = [...first.selectedOptions].filter(o => o.value !== '').map(o => o.textContent.trim());
    else if (first.type === 'radio' || first.type === 'checkbox') {
      if (els.length === 1 && first.type === 'checkbox') labels = first.checked ? [f.label || p.t('core.filter.yes', 'sí')] : [];
      else labels = els.filter(e => e.checked).map(e => (e.closest('label') ? e.closest('label').textContent.trim() : e.value));
    } else if (first.value !== '') labels = [first.value + (f.suffix ? ' ' + f.suffix : '')];
    if (labels.length) parts.push(OG.filter.short(p, labels));
  }
  return parts.join(' · ');
};

OG.filter.place = function (p) {
  if (!p.isOpen) return;
  if (p.anchor && !p.anchor.isConnected && p.anchorSel) p.anchor = (p.host || p.box).querySelector(p.anchorSel) || p.anchor;
  const w = p.box.getBoundingClientRect();
  const a = (p.anchor && p.anchor.isConnected ? p.anchor : (p.trigger || p.box)).getBoundingClientRect();
  const b = OG.filter._bounds(p.box);
  const pw = p.pop.offsetWidth;
  let left = a.left;
  if (left + pw > b.right) left = a.right - pw;
  if (left + pw > b.right) left = b.right - pw;
  if (left < b.left) left = b.left;
  p.pop.style.left = (left - w.left) + 'px';
  p.pop.style.top = (a.bottom - w.top + 6) + 'px';
};

OG.filter._bounds = function (el) {
  let left = 0, right = document.documentElement.clientWidth || window.innerWidth;
  for (let n = el.parentElement; n && n !== document.body; n = n.parentElement) {
    const ox = getComputedStyle(n).overflowX;
    if (ox !== 'visible') {
      const r = n.getBoundingClientRect();
      left = Math.max(left, r.left + n.clientLeft);
      right = Math.min(right, r.left + n.clientLeft + n.clientWidth);
      break;
    }
  }
  return { left: left + 8, right: right - 8 };
};
