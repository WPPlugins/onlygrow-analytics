OG.filter = OG.filter || {};

OG.filter.addGroup = function (p) {
  const g = OG.filter.newGroup(p, 'and');
  p.tree.groups.push(g);
  OG.filter._sync(p, false);
  const add = p.wrap.querySelector(`.og-filter-row[data-gid="${g.uid}"] .og-filter-add`);
  if (add) OG.filter.open(p, add, { gid: g.uid });
};

OG.filter.removeGroup = function (p, gid) {
  const had = (OG.filter.group(p, gid) || { items: [] }).items.length;
  p.tree.groups = p.tree.groups.filter(g => g.uid !== gid);
  if (!p.tree.groups.length) p.tree.groups.push(OG.filter.newGroup(p, 'and'));
  OG.filter._sync(p, had > 0);
};

OG.filter.toggleGroup = function (p, gid) {
  const g = OG.filter.group(p, gid);
  if (!g) return;
  g.match = g.match === 'and' ? 'or' : 'and';
  OG.filter._sync(p, g.items.length > 1);
};

OG.filter.toggleRoot = function (p) {
  p.tree.match = p.tree.match === 'and' ? 'or' : 'and';
  OG.filter._sync(p, p.tree.groups.filter(g => g.items.length).length > 1);
};

OG.filter.removeCond = function (p, uid) {
  const hit = OG.filter.find(p, uid);
  if (!hit) return;
  hit.group.items = hit.group.items.filter(c => c !== hit.cond);
  if (p.mode === 'advanced' && !hit.group.items.length && p.tree.groups.length > 1) {
    p.tree.groups = p.tree.groups.filter(g => g !== hit.group);
  }
  if (p.isOpen) OG.filter.close(p, true);
  OG.filter._sync(p, true);
};

OG.filter.clear = function (p) {
  const had = OG.filter.count(p);
  p.tree = { match: 'and', groups: [OG.filter.newGroup(p, 'and')] };
  if (p.isOpen) OG.filter.close(p, true);
  OG.filter._sync(p, had > 0);
};

OG.filter.setMode = function (p, mode) {
  const next = mode === 'advanced' ? 'advanced' : 'basic';
  if (next === p.mode) return;
  const value = OG.filter.exportValue(p);
  const texts = new Map(p.tree.groups.flatMap(g => g.items).map(c => [c.id + JSON.stringify(c.values) + c.op, c.text]));
  p.mode = next;
  OG.filter.importValue(p, value);
  for (const g of p.tree.groups) for (const c of g.items) c.text = texts.get(c.id + JSON.stringify(c.values) + c.op) || c.text;
  if (p.isOpen) OG.filter.close(p, true);
  OG.filter._sync(p, false);
};
