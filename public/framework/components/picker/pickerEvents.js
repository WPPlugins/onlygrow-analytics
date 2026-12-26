OG.picker = OG.picker || {};

OG.picker._wire = (p) => {
  const n = p.node;

  p.wrap.addEventListener('mousedown', (e) => {
    const x = e.target.closest('[data-remove]');
    if (x) {
      e.preventDefault(); e.stopPropagation();
      p.selected = p.selected.filter(v => v !== x.dataset.remove);
      OG.picker._sync(p, true);
      return;
    }
    if (e.target.closest('[data-done]')) {
      e.preventDefault(); e.stopPropagation();
      OG.picker.close(p);
      p.control.focus();
      const d = typeof n.done === 'object' ? n.done : null;
      if (d && typeof d.onDone === 'function') d.onDone(p.inst, p.wrap);
      else if (d && d.onDone && p.inst) p.inst._runHook(d.onDone, p.wrap);
      return;
    }
    if (e.target.closest('[data-clear]')) {
      e.preventDefault(); e.stopPropagation();
      p.selected = []; OG.picker._sync(p, true);
      return;
    }
    const g = e.target.closest('.og-picker-group[data-group]');
    if (g) {
      e.preventDefault();
      OG.picker.toggleGroup(p, g.dataset.group);
      return;
    }
    const opt = e.target.closest('.og-picker-opt');
    if (opt) {
      e.preventDefault();
      if (!opt.classList.contains('is-disabled')) {
        p.active = +opt.dataset.i;
        OG.picker.choose(p, p.visibleItems()[p.active].value);
      }
      return;
    }
    if (e.target.closest('.og-picker-control')) {
      if (e.target.classList.contains('og-picker-input')) {
        if (!p.open) { e.preventDefault(); OG.picker.open(p); }
        return;
      }
      e.preventDefault();
      if (p.open) OG.picker.close(p); else OG.picker.open(p);
      if (!p.open) p.control.focus();
    }
  });

  p.wrap.addEventListener('mousemove', (e) => {
    const opt = e.target.closest('.og-picker-opt');
    if (!opt || opt.classList.contains('is-disabled') || +opt.dataset.i === p.active) return;
    const prev = p.pop.querySelector('.og-picker-opt.is-active');
    if (prev) prev.classList.remove('is-active');
    opt.classList.add('is-active');
    p.active = +opt.dataset.i;
    p.control.setAttribute('aria-activedescendant', opt.id);
  });

  p.wrap.addEventListener('input', (e) => {
    if (!e.target.classList.contains('og-picker-input')) return;
    p.query = e.target.value;
    if (!p.open) OG.picker.open(p);
    p.active = p.visibleItems().findIndex(i => !i.disabled);
    OG.picker._list(p);
    if (p.src) OG.picker.source.search(p);
  });

  p.wrap.addEventListener('keydown', (e) => {
    const vis = p.visibleItems();
    const move = (d) => {
      if (!p.open) { OG.picker.open(p); return; }
      let i = p.active;
      for (let k = 0; k < vis.length; k++) {
        i = (i + d + vis.length) % vis.length;
        if (!vis[i].disabled) break;
      }
      p.active = i; OG.picker._list(p);
    };
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (!p.open) { OG.picker.open(p); return; }
      if (vis[p.active]) OG.picker.choose(p, vis[p.active].value);
    } else if (e.key === 'Escape') {
      if (p.open) { e.preventDefault(); e.stopPropagation(); OG.picker.close(p); p.control.focus(); }
    } else if (e.key === 'Tab') {
      OG.picker.close(p);
    } else if (e.key === 'Backspace' && n.multiple && e.target.classList.contains('og-picker-input') && !e.target.value && p.selected.length) {
      p.selected.pop(); OG.picker._sync(p, true);
    } else if (e.key === ' ' && e.target === p.control && !p.open) {
      e.preventDefault(); OG.picker.open(p);
    }
  });
};

OG.picker.toggleGroup = (p, group) => {
  const vals = p.items.filter(i => i.group === group && !i.disabled).map(i => i.value);
  const all  = vals.every(v => p.isSelected(v));
  if (all) p.selected = p.selected.filter(v => !vals.includes(v));
  else for (const v of vals) {
    if (p.isSelected(v)) continue;
    if (p.node.maxItems && p.selected.length >= p.node.maxItems) break;
    p.selected.push(v);
  }
  OG.picker._sync(p, true);
};
