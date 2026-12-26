OG.filter = OG.filter || {};

const _flIco = (name) => (OG.icons && OG.icons.get(name)) || '';

OG.filter.renderChip = function (p, c) {
  const esc = OG.filter.esc;
  const def = p.byId.get(c.id) || { label: c.id, icon: 'filter' };
  const op  = OG.filter.opLabel(p, c.op);
  return `<span class="og-filter-chip${p.editing === c.uid || p.replacing === c.uid ? ' is-editing' : ''}" data-uid="${c.uid}">`
    + `<button type="button" class="og-filter-chip-main" data-act="edit" data-uid="${c.uid}" title="${esc(def.label + (op ? ' ' + op : '') + ' ' + (c.text || ''))}">`
    + `<span class="og-filter-ico">${_flIco(def.icon)}</span><span class="og-filter-chip-name">${esc(def.label)}</span>`
    + (op ? `<span class="og-filter-chip-op" data-op="${esc(c.op)}">${esc(op)}</span>` : '')
    + (c.text ? `<span class="og-filter-chip-val">${esc(c.text)}</span>` : '')
    + '</button>'
    + (p.node.remove === false ? '' : `<button type="button" class="og-filter-chip-x" data-act="remove" data-uid="${c.uid}" aria-label="${esc(p.t('core.filter.remove', 'Quitar'))}">${_flIco('x')}</button>`)
    + '</span>';
};

OG.filter.renderAdd = function (p, gid, empty) {
  const esc = OG.filter.esc;
  const label = p.node.addLabel || p.t('core.filter.add', 'Filtrar');
  return `<button type="button" class="og-filter-add${empty ? ' has-label' : ''}" data-act="add"${gid ? ` data-gid="${gid}"` : ''} aria-label="${esc(label)}" title="${esc(label)}">`
    + _flIco(empty ? 'filter' : 'plus') + (empty ? `<span>${esc(label)}</span>` : '') + '</button>';
};

OG.filter.renderPin = function (p) {
  if (!p.node.pin || !OG.filter.count(p)) return '';
  const esc = OG.filter.esc;
  const tip = p.t(p.pinned ? 'core.filter.unpin' : 'core.filter.pin', p.pinned ? 'Fijado: se queda así al recargar' : 'Fijar: que se quede así al recargar');
  return `<button type="button" class="og-filter-pin" data-act="pin" aria-pressed="${p.pinned ? 'true' : 'false'}" aria-label="${esc(tip)}" data-og-tooltip="${esc(tip)}">${_flIco('pin')}</button>`;
};

OG.filter.renderMode = function (p) {
  if (!p.node.modeSwitch) return '';
  const adv = p.mode === 'advanced';
  const tip = p.t(adv ? 'core.filter.to_basic' : 'core.filter.to_advanced', adv ? 'Volver al filtro simple' : 'Filtro avanzado: grupos con y / o');
  return `<button type="button" class="og-filter-mode" data-act="mode" aria-pressed="${adv ? 'true' : 'false'}" aria-label="${OG.filter.esc(tip)}" data-og-tooltip="${OG.filter.esc(tip)}">${_flIco('sliders')}</button>`;
};

OG.filter.renderClear = function (p) {
  if (p.node.clearAll === false || !OG.filter.count(p)) return '';
  return `<button type="button" class="og-filter-clear" data-act="clear">${_flIco('x')}<span>${OG.filter.esc(p.t('core.filter.clear', 'Quitar filtros'))}</span></button>`;
};

OG.filter.renderBar = function (p) {
  const g = p.tree.groups[0];
  const chips = g.items.map(c => OG.filter.renderChip(p, c)).join('');
  const add = p.layout === 'button' ? '' : OG.filter.renderAdd(p, g.uid, !g.items.length);
  return `<div class="og-filter-bar"><div class="og-filter-line">${chips}${add}${OG.filter.renderPin(p)}${OG.filter.renderMode(p)}</div>`
    + OG.filter.renderClear(p) + '</div>';
};

OG.filter.renderGroups = function (p) {
  const esc = OG.filter.esc;
  const word = (m) => esc(p.t('core.filter.' + m, m === 'or' ? 'o' : 'y'));
  const rows = p.tree.groups.map((g, gi) => {
    const conj = gi === 0
      ? `<span class="og-filter-conj">${esc(p.t('core.filter.where', 'Donde'))}</span>`
      : `<button type="button" class="og-filter-conj is-toggle" data-act="root-match" title="${esc(p.t('core.filter.toggle', 'Cambiar y / o'))}">${word(p.tree.match)}</button>`;
    const chips = g.items.map((c, i) => (i ? `<button type="button" class="og-filter-join" data-act="group-match" data-gid="${g.uid}" title="${esc(p.t('core.filter.toggle', 'Cambiar y / o'))}">${word(g.match)}</button>` : '')
      + OG.filter.renderChip(p, c)).join('');
    const drop = p.tree.groups.length > 1 || g.items.length
      ? `<button type="button" class="og-filter-row-x" data-act="remove-group" data-gid="${g.uid}" aria-label="${esc(p.t('core.filter.remove_group', 'Quitar grupo'))}">${_flIco('trash')}</button>` : '';
    return `<div class="og-filter-row" data-gid="${g.uid}">${conj}<div class="og-filter-line">${chips}${OG.filter.renderAdd(p, g.uid, !g.items.length)}</div>${drop}</div>`;
  }).join('');
  return `<div class="og-filter-groups">${rows}<div class="og-filter-row-foot">`
    + `<button type="button" class="og-filter-addgroup" data-act="add-group">${_flIco('plus')}<span>${esc(p.t('core.filter.add_group', 'Añadir grupo'))}</span></button>`
    + OG.filter.renderPin(p) + OG.filter.renderMode(p) + OG.filter.renderClear(p) + '</div></div>';
};

OG.filter.renderList = function (p) {
  const esc = OG.filter.esc;
  const q = OG.filter.fold(p.query);
  const used = OG.filter.usedIn(p, p.ctx.gid);
  const hit = (d) => !q || OG.filter.fold(d.label + ' ' + d.keywords + ' ' + d.desc).includes(q);
  const mark = (s) => {
    if (!q) return esc(s);
    const f = OG.filter.fold(s), i = f.indexOf(q);
    return i < 0 ? esc(s) : esc(s.slice(0, i)) + '<mark>' + esc(s.slice(i, i + q.length)) + '</mark>' + esc(s.slice(i + q.length));
  };
  const row = (d) => {
    const n = used.get(d.id) || 0;
    p.order.push(d.id);
    return `<button type="button" class="og-filter-opt${n ? ' is-used' : ''}${repDef && repDef.id === d.id ? ' is-current' : ''}${p.order.length - 1 === p.active ? ' is-active' : ''}" data-act="pick" data-id="${esc(d.id)}" role="option"${d.disabled ? ' disabled' : ''}>`
      + `<span class="og-filter-ico">${_flIco(d.icon)}</span><span class="og-filter-opt-label">${mark(d.label)}</span>`
      + (d.badge ? `<span class="og-filter-badge">${esc(d.badge)}</span>` : '')
      + (n ? `<span class="og-filter-used" title="${esc(p.t('core.filter.in_use', 'Ya está puesto'))}">${n > 1 ? n : ''}</span>` : '') + '</button>';
  };
  p.order = [];
  let body = '';
  const rep = p.replacing ? OG.filter.find(p, p.replacing) : null;
  const repDef = rep ? p.byId.get(rep.cond.id) : null;
  const head = repDef ? `<div class="og-filter-replace">${esc(p.t('core.filter.replace', 'Cambiar {name} por…', { name: repDef.label }))}</div>` : '';
  if (q || !p.cats.length || p.node.grouped === false) {
    body = p.defs.filter(hit).map(row).join('');
  } else {
    for (const c of p.cats) {
      const list = p.defs.filter(d => d.category === c.id);
      if (list.length) body += `<div class="og-filter-cat">${esc(c.label)}</div>` + list.map(row).join('');
    }
    const loose = p.defs.filter(d => !d.category);
    if (loose.length) body += `<div class="og-filter-cat">${esc(p.t('core.filter.other', 'Otros'))}</div>` + loose.map(row).join('');
  }
  if (!p.order.length) body = `<div class="og-filter-none">${esc(p.t('core.filter.none', 'Sin filtros que coincidan'))}</div>`;
  if (p.node.search === false) return head + `<div class="og-filter-list" role="listbox">${body}</div>`;
  return `<div class="og-filter-search">${_flIco('search')}<input type="text" class="og-filter-q" autocomplete="off" spellcheck="false" `
    + `placeholder="${esc(p.t('core.filter.search', 'Filtrar por…'))}" value="${esc(p.query)}" aria-label="${esc(p.t('core.filter.search', 'Filtrar por…'))}"></div>`
    + head + `<div class="og-filter-list" role="listbox">${body}</div>`;
};

OG.filter.usedIn = function (p, gid) {
  const m = new Map();
  for (const g of p.tree.groups) {
    if (gid && g.uid !== gid) continue;
    for (const c of g.items) m.set(c.id, (m.get(c.id) || 0) + 1);
  }
  return m;
};

OG.filter.renderHead = function (p, def) {
  const esc = OG.filter.esc;
  const ops = def.ops ? `<div class="og-filter-ops" role="radiogroup">${def.ops.map(o =>
    `<button type="button" class="og-filter-op" data-act="op" data-op="${esc(o)}" role="radio" aria-checked="${p.draftOp === o ? 'true' : 'false'}">${esc(OG.filter.opLabel(p, o))}</button>`).join('')}</div>` : '';
  return `<div class="og-filter-head"><button type="button" class="og-filter-back" data-act="back">${_flIco('chevron-left')}<span>${esc(p.t('core.filter.back', 'Filtros'))}</span></button>`
    + `<div class="og-filter-title"><span class="og-filter-ico">${_flIco(def.icon)}</span><strong>${esc(def.label)}</strong>${ops}</div>`
    + (def.desc ? `<p class="og-filter-desc">${esc(def.desc)}</p>` : '') + '</div>';
};

OG.filter.renderFoot = function (p) {
  const esc = OG.filter.esc;
  return '<div class="og-filter-foot">'
    + (p.editing || p.replacing ? `<button type="button" class="og-btn og-btn-ghost og-btn-sm og-filter-del" data-act="delete">${esc(p.t('core.filter.remove', 'Quitar'))}</button>` : '<span></span>')
    + `<button type="button" class="og-btn og-btn-primary og-btn-sm" data-act="apply">${esc(p.applyLabel || p.t('core.filter.apply', 'Aplicar'))}</button></div>`;
};
