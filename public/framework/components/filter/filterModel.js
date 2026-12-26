OG.filter = OG.filter || {};
OG.filter._n = 0;

OG.filter.OPS = {
  is: 'es', not: 'no es', contains: 'contiene', not_contains: 'no contiene', starts: 'empieza por',
  gt: 'más de', lt: 'menos de', between: 'entre',
  before: 'antes del', after: 'después del', on: 'el',
};

OG.filter.esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
OG.filter.fold = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

OG.filter.resolve = function (ref, inst) {
  if (typeof ref !== 'string') return ref || [];
  const v = ref.split('.').reduce((o, k) => (o ? o[k] : null), window);
  return (typeof v === 'function' ? v(inst) : v) || [];
};

OG.filter.normalize = function (node, inst) {
  const defs = OG.filter.resolve(node.filters, inst).filter(f => f && f.id).map(f => ({
    id: String(f.id), label: f.label || f.id, icon: f.icon || 'filter', category: f.category || '',
    desc: f.desc || '', fields: f.fields || [], ops: Array.isArray(f.ops) ? f.ops : null,
    op: f.op || (Array.isArray(f.ops) ? f.ops[0] : null), badge: f.badge || null, disabled: !!f.disabled,
    summary: f.summary || null, keywords: f.keywords || '',
  }));
  const used = new Set(defs.map(d => d.category));
  const cats = OG.filter.resolve(node.categories, inst).filter(c => used.has(c.id));
  for (const c of used) if (c && !cats.some(x => x.id === c)) cats.push({ id: c, label: c });
  return { defs, cats };
};

OG.filter.uid = (p) => p.uid + '-' + (++p.seq);

OG.filter.flat = function (def) {
  if (def._flat) return def._flat;
  const out = [];
  const walk = (list) => { for (const f of (list || [])) { if (f && f.name && f.name[0] !== '_') out.push(f); if (f && f.fields) walk(f.fields); } };
  walk(def.fields);
  return (def._flat = out);
};

OG.filter.pack = function (def, values) {
  const names = OG.filter.flat(def).map(f => f.name);
  if (!names.length) return true;
  if (names.length === 1) return (values || {})[names[0]] ?? null;
  return values || {};
};
OG.filter.unpack = function (def, value) {
  const names = OG.filter.flat(def).map(f => f.name);
  if (!names.length) return {};
  if (names.length === 1) return { [names[0]]: value };
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
};

OG.filter.newGroup = (p, match) => ({ uid: OG.filter.uid(p), match: match || 'and', items: [] });

OG.filter.group = (p, gid) => p.tree.groups.find(g => g.uid === gid) || null;

OG.filter.find = function (p, uid) {
  for (const g of p.tree.groups) {
    const c = g.items.find(i => i.uid === uid);
    if (c) return { cond: c, group: g };
  }
  return null;
};

OG.filter.isEmpty = function (values) {
  return !Object.values(values || {}).some(v => Array.isArray(v) ? v.length : (v !== '' && v != null && v !== false));
};

OG.filter.count = (p) => p.tree.groups.reduce((n, g) => n + g.items.length, 0);

OG.filter.exportValue = function (p) {
  const plain = (c) => ({ id: c.id, op: c.op || null, value: OG.filter.pack(p.byId.get(c.id) || { fields: [] }, c.values) });
  if (p.mode !== 'advanced') return (p.tree.groups[0] || { items: [] }).items.map(plain);
  return { match: p.tree.match, groups: p.tree.groups.filter(g => g.items.length).map(g => ({ match: g.match, items: g.items.map(plain) })) };
};

OG.filter.importValue = function (p, v) {
  if (typeof v === 'string') { try { v = v === '' ? [] : JSON.parse(v); } catch (e) { v = []; } }
  const cond = (c) => {
    const def = p.byId.get(c && c.id);
    if (!def) return null;
    const values = c.values || ('value' in c ? OG.filter.unpack(def, c.value) : {});
    const out = { uid: OG.filter.uid(p), id: def.id, op: c.op || def.op || null, values };
    out.text = c.text || OG.filter.describe(p, def, out);
    out._auto = !c.text;
    return out;
  };
  const tree = { match: 'and', groups: [] };
  if (Array.isArray(v)) {
    const g = OG.filter.newGroup(p, 'and');
    g.items = v.map(cond).filter(Boolean);
    tree.groups.push(g);
  } else if (v && Array.isArray(v.groups)) {
    tree.match = v.match === 'or' ? 'or' : 'and';
    for (const raw of v.groups) {
      const g = OG.filter.newGroup(p, raw.match === 'or' ? 'or' : 'and');
      g.items = (raw.items || []).map(cond).filter(Boolean);
      tree.groups.push(g);
    }
  }
  if (!tree.groups.length) tree.groups.push(OG.filter.newGroup(p, 'and'));
  if (p.mode !== 'advanced' && tree.groups.length > 1 && p.node.modeSwitch) p.mode = 'advanced';
  if (p.mode !== 'advanced' && tree.groups.length > 1) {
    tree.groups = [{ ...tree.groups[0], items: tree.groups.flatMap(g => g.items) }];
  }
  p.tree = tree;
  OG.filter.resolveNames(p);
};

OG.filter.resolveNames = async function (p) {
  if (!p.inst) return;
  const anySource = p.defs.some(d => OG.filter.flat(d).some(f => f.source));
  if (!anySource) return;
  if (!(OG.picker && OG.picker.source)) { try { await OG.core.components.ensure('picker'); } catch (e) { return; } }
  if (!(OG.picker && OG.picker.source)) return;
  const src = OG.picker.source;
  const want = new Map();
  for (const g of p.tree.groups) for (const c of g.items) {
    const def = p.byId.get(c.id);
    if (!def || !c._auto) continue;
    for (const f of OG.filter.flat(def)) {
      if (!f.source || !(f.name in (c.values || {}))) continue;
      const cfg = src.cfg(f);
      const raw = c.values[f.name];
      const ids = (Array.isArray(raw) ? raw : [raw]).filter(x => x !== '' && x != null).map(String)
        .filter(v => !(p.names && p.names[cfg.url + '|' + v]));
      if (!ids.length) continue;
      const w = want.get(cfg.url) || { cfg, ids: new Set() };
      ids.forEach(v => w.ids.add(v));
      want.set(cfg.url, w);
    }
  }
  if (!want.size) return;
  p.names = p.names || {};
  for (const { cfg, ids } of want.values()) {
    try {
      const { rows } = await src.fetch({ src: cfg, inst: p.inst }, { [cfg.ids]: [...ids].join(','), limit: ids.size });
      for (const r of rows) if (r && typeof r === 'object') p.names[cfg.url + '|' + String(r[cfg.value] ?? '')] = String(r[cfg.label] ?? r[cfg.value]);
    } catch (e) {  }
  }
  for (const g of p.tree.groups) for (const c of g.items) {
    const def = p.byId.get(c.id);
    if (def && c._auto) c.text = OG.filter.describe(p, def, c);
  }
  OG.filter._paint(p);
};

OG.filter.opLabel = (p, op) => op ? p.t('core.filter.op_' + op, OG.filter.OPS[op] || op) : '';

OG.filter.describe = function (p, def, cond) {
  if (def.summary && p.inst) {
    const fn = def.summary.split('.').reduce((o, k) => (o ? o[k] : null), window);
    if (typeof fn === 'function') { try { return String(fn(cond, def, p.inst) || ''); } catch (e) {  } }
  }
  const parts = [];
  for (const f of OG.filter.flat(def)) {
    if (!(f.name in (cond.values || {}))) continue;
    const raw = cond.values[f.name];
    const list = (Array.isArray(raw) ? raw : [raw]).filter(x => x !== '' && x != null && x !== false);
    if (!list.length) continue;
    parts.push(OG.filter.short(p, list.map(x => OG.filter.labelOf(p, f, x))));
  }
  return parts.join(' · ');
};

OG.filter.short = function (p, labels) {
  if (labels.length <= 2) return labels.join(', ');
  return labels.slice(0, 2).join(', ') + ' ' + p.t('core.filter.more', '+{n}', { n: labels.length - 2 });
};

OG.filter.labelOf = function (p, field, value) {
  const v = String(value);
  const flat = [];
  for (const o of (field.options || [])) {
    if (o && Array.isArray(o.options)) flat.push(...o.options); else flat.push(o);
  }
  const hit = flat.find(o => o && String(o.value != null ? o.value : o) === v);
  if (hit) return hit.label != null ? hit.label : String(hit.value != null ? hit.value : hit);
  if (field.source && p.names && OG.picker && OG.picker.source) {
    const name = p.names[OG.picker.source.cfg(field).url + '|' + v];
    if (name) return name;
  }
  if (field.countries && /^[A-Z]{2}$/i.test(v)) {
    try { return new Intl.DisplayNames([p.lang], { type: 'region' }).of(v.toUpperCase()) || v; } catch (e) { return v; }
  }
  if (value === true) return p.t('core.filter.yes', 'sí');
  return v;
};


OG.filter.storeKey = (p) => 'filter.' + (p.node.persist || p.node.id || p.uid);

OG.filter.loadPinned = function (p) {
  if (!p.node.pin || !OG.cache || !OG.cache.local) return null;
  const s = OG.cache.local.get(OG.filter.storeKey(p));
  return s && s.pinned ? s : null;
};

OG.filter.savePinned = function (p) {
  if (!p.node.pin || !OG.cache || !OG.cache.local) return;
  if (!p.pinned) { OG.cache.local.delete(OG.filter.storeKey(p)); return; }
  const withText = { match: p.tree.match, groups: p.tree.groups.map(g => ({ match: g.match, items: g.items.map(c => ({ id: c.id, op: c.op, values: c.values, text: c.text })) })) };
  OG.cache.local.set(OG.filter.storeKey(p), { pinned: true, mode: p.mode, value: withText });
};
