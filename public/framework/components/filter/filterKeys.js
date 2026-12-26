OG.filter = OG.filter || {};

OG.filter.key = function (p, e) {
  if (!p.isOpen) return;
  if (e.key === 'Escape') {
    e.preventDefault(); e.stopPropagation();
    if (p.view === 'options' && !p.editing) OG.filter.showList(p); else OG.filter.close(p);
    (p.anchor && p.anchor.isConnected ? p.anchor : p.wrap.querySelector('.og-filter-add') || p.wrap).focus();
    return;
  }
  if (p.view === 'options') {
    const t = e.target;
    if (e.key === 'Enter' && !e.defaultPrevented && t && t.tagName === 'INPUT' && !t.closest('.og-picker')) { e.preventDefault(); OG.filter.apply(p); }
    return;
  }
  if (p.view !== 'list') return;
  const n = p.order.length;
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
    e.preventDefault();
    if (!n) return;
    p.active = (p.active + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
    OG.filter.relist(p);
  } else if (e.key === 'Enter') {
    e.preventDefault();
    const id = p.order[p.active];
    if (id) OG.filter.pick(p, id);
  }
};

OG.filter.pick = function (p, id) {
  const def = p.byId.get(id);
  if (!def || def.disabled) return;
  if (p.replacing) {
    const hit = OG.filter.find(p, p.replacing);
    return OG.filter.showOptions(p, def, hit && hit.cond.id === id ? hit.cond : null);
  }
  if (p.mode !== 'advanced') {
    const g = OG.filter.group(p, p.ctx.gid) || p.tree.groups[0];
    const same = g.items.find(c => c.id === id);
    if (same) return OG.filter.showOptions(p, def, same);
  }
  return OG.filter.showOptions(p, def, null);
};
