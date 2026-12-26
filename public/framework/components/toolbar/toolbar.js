OG.toolbar = {
  FADE: 24,

  values(bar) {
    const root = bar._ogRoot || bar;
    const out  = {};
    root.querySelectorAll('[data-filter].is-on').forEach((el) => {
      out[el.dataset.filter] = el.dataset.value || '1';
    });
    const box = root.querySelector('.og-toolbar-search input');
    if (box && box.value.trim()) out[box.dataset.filter || 'q'] = box.value.trim();
    return out;
  },

  wire(bar, root, node, inst) {
    if (bar._ogWired) return;
    bar._ogWired = true;
    bar._ogRoot  = root;
    bar._ogNode  = node;
    bar._ogInst  = inst;

    const rail = bar.querySelector('.og-toolbar-center');
    if (rail) {
      OG.scrollFade.watch(rail, bar);
      rail.addEventListener('click', (e) => {
        const it = e.target.closest('.og-toolbar-center > *');
        if (it) OG.toolbar.reveal(it);
      });
    }

    root.addEventListener('click', (e) => {
      const el = e.target.closest('[data-filter]');
      if (!el || el.tagName === 'INPUT') return;
      OG.toolbar._toggle(bar, el);
      OG.toolbar._changed(bar, node, inst);
    });

    const btn = bar.querySelector('[data-search]');
    const box = bar.querySelector('.og-toolbar-search input');
    if (btn && box) {
      const open = (on) => {
        bar.classList.toggle('is-searching', on);
        OG.toolbar._searchState(bar);
        if (on) box.focus();
      };
      btn.addEventListener('mousedown', (e) => e.preventDefault());
      btn.addEventListener('click', () => open(!bar.classList.contains('is-searching')));
      box.addEventListener('blur', () => open(false));
      box.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); OG.toolbar._changed(bar, node, inst); }
      });
      box.addEventListener('input', () => {
        if (!box.value && btn.classList.contains('is-on')) OG.toolbar._changed(bar, node, inst);
      });
    }

    const more  = bar.querySelector('[data-more]');
    const panel = root.querySelector('.og-toolbar-panel');
    if (more && panel) more.addEventListener('click', () => {
      panel.classList.toggle('is-open');
      more.classList.toggle('is-open', panel.classList.contains('is-open'));
    });
  },

  _toggle(bar, el) {
    const root = bar._ogRoot || bar;
    const on   = !el.classList.contains('is-on');
    root.querySelectorAll('[data-filter="' + el.dataset.filter + '"]')
      .forEach((p) => p.classList.toggle('is-on', p === el && on));
  },

  _searchState(bar) {
    const btn = bar.querySelector('[data-search]');
    const box = bar.querySelector('.og-toolbar-search input');
    if (btn && box) btn.classList.toggle('is-on', bar.classList.contains('is-searching') || !!box.value.trim());
  },

  _changed(bar, node, inst) {
    const root = bar._ogRoot || bar;
    OG.toolbar._searchState(bar);

    const more  = bar.querySelector('[data-more]');
    const panel = root.querySelector('.og-toolbar-panel');
    if (more && panel) OG.toolbar.count(more, panel.querySelectorAll('[data-filter].is-on').length);

    OG.toolbar._summary(bar, node, inst);
    OG.toolbar._remember(bar, node, inst);
    if (node && node.onFilter) inst._runHook(node.onFilter, bar);
  },

  _remember(bar, node, inst) {
    if (!node || !node.id || !inst || node.remember === false) return;
    inst._ogBars = inst._ogBars || {};
    inst._ogBars[node.id] = OG.toolbar.values(bar);
  },

  restore(bar, values) {
    const root = bar._ogRoot || bar;
    const box  = root.querySelector('.og-toolbar-search input');
    for (const [k, v] of Object.entries(values || {})) {
      if (box && (box.dataset.filter || 'q') === k) { box.value = v; continue; }
      root.querySelectorAll('[data-filter="' + k + '"]').forEach((el) => el.classList.toggle('is-on', (el.dataset.value || '1') === String(v)));
    }
    OG.toolbar.refresh(bar);
  },

  refresh(el) {
    if (!el) return;
    const boxEl = el.closest ? el.closest('.og-toolbar-box') : null;
    const bar = boxEl ? boxEl.querySelector(':scope > .og-toolbar') : (el.closest ? el.closest('.og-toolbar') : el);
    if (!bar || !bar._ogWired) return;
    const root = bar._ogRoot || bar;
    OG.toolbar._searchState(bar);
    const more  = bar.querySelector('[data-more]');
    const panel = root.querySelector('.og-toolbar-panel');
    if (more && panel) OG.toolbar.count(more, panel.querySelectorAll('[data-filter].is-on').length);
    OG.toolbar._summary(bar, bar._ogNode, bar._ogInst);
    OG.toolbar._remember(bar, bar._ogNode, bar._ogInst);
  },

  _summary(bar, node, inst) {
    const root = bar._ogRoot || bar;
    const n    = Object.keys(OG.toolbar.values(bar)).length;
    let sum    = root.querySelector('.og-toolbar-sum');

    if (!n) { if (sum) sum.remove(); return; }
    if (!sum) {
      sum = document.createElement('div');
      sum.className = 'og-toolbar-sum';
      sum.innerHTML = '<span></span><button type="button" class="og-toolbar-clear"></button>';
      sum.querySelector('.og-toolbar-clear').textContent = inst.t('{{core.filters.clear}}');
      sum.querySelector('.og-toolbar-clear').addEventListener('click', () => {
        OG.toolbar.clear(bar);
        OG.toolbar._changed(bar, node, inst);
      });
      root.appendChild(sum);
    }
    sum.querySelector('span').textContent = n === 1
      ? inst.t('{{core.filters.one}}')
      : inst.t('{{core.filters.many}}', { n });
  },

  clear(bar) {
    const root = bar._ogRoot || bar;
    root.querySelectorAll('[data-filter].is-on').forEach((el) => el.classList.remove('is-on'));
    const box = root.querySelector('.og-toolbar-search input');
    if (box) box.value = '';
  },

  fill(bar, key, items) {
    if (!bar) return;
    const rail = bar.querySelector('.og-toolbar-center');
    if (!rail) return;
    const on = new Set();
    rail.querySelectorAll('[data-filter="' + key + '"]').forEach((el) => {
      if (el.classList.contains('is-on')) on.add(el.dataset.value);
      if (el.dataset.dyn) el.remove();
    });
    for (const it of (items || [])) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'og-btn og-btn-chip' + (it.class ? ' ' + it.class : '')
        + (on.has(String(it.value)) ? ' is-on' : '');
      b.dataset.filter = key;
      b.dataset.value  = it.value;
      b.dataset.dyn    = '1';
      b.textContent    = it.label != null ? it.label : it.value;
      rail.appendChild(b);
    }
    OG.toolbar.refresh(bar);
  },

  reveal(el) {
    const rail = el.parentElement;
    if (!rail || rail.scrollWidth <= rail.clientWidth) return;
    const pad  = OG.toolbar.FADE;
    const from = el.offsetLeft - rail.scrollLeft;
    const to   = from + el.offsetWidth;
    if (from < pad) rail.scrollBy({ left: from - pad, behavior: 'smooth' });
    else if (to > rail.clientWidth - pad) rail.scrollBy({ left: to - rail.clientWidth + pad, behavior: 'smooth' });
  },

  count(btn, n) {
    let tag = btn.querySelector('.og-toolbar-count');
    if (!n) { if (tag) tag.remove(); btn.classList.remove('is-on'); return; }
    if (!tag) {
      tag = document.createElement('i');
      tag.className = 'og-toolbar-count';
      btn.insertBefore(tag, btn.firstChild);
    }
    tag.textContent = n;
    btn.classList.add('is-on');
  }
};

OG.core.render.register('toolbar', async (node, el, inst) => {
  const SEP = { type: 'html', html: '<span class="og-toolbar-sep"></span>' };
  const boxed = !!(node.panel || node.onFilter);
  const root  = boxed ? document.createElement('div') : el;
  if (boxed) root.className = 'og-toolbar-box' + (node.flush ? ' og-toolbar-flush' : '');

  const bar = document.createElement('div');
  bar.className = 'og-toolbar' + (node.class ? ' ' + node.class : '') + (node.flush ? ' og-toolbar-flush' : '');
  OG.core.render.ident(bar, 'og-toolbar', node.id);

  for (const side of ['left', 'center', 'right']) {
    const zone = document.createElement('div');
    zone.className = 'og-toolbar-' + side;
    const items = (node[side] || []).map((it) => (it === '|' ? SEP : it));
    if (side === 'left' && node.search) {
      items.unshift({ type: 'button', variant: 'chip', icon: 'search',
        title: node.search.title || '', data: { search: '1' } });
    }
    await OG.core.render.node(items, zone, inst);
    if (side === 'left' && node.search) {
      const wrap = document.createElement('div');
      wrap.className = 'og-toolbar-search';
      const input = document.createElement('input');
      input.className = 'og-input';
      input.type = 'search';
      input.placeholder = node.search.placeholder || '';
      input.dataset.filter = node.search.name || 'q';
      wrap.appendChild(input);
      zone.appendChild(wrap);
    }
    bar.appendChild(zone);
  }
  root.appendChild(bar);

  if (node.panel) {
    const panel = document.createElement('div');
    panel.className = 'og-toolbar-panel';
    for (const row of node.panel) {
      const line = document.createElement('div');
      line.className = 'og-toolbar-panel-row';
      const label = document.createElement('span');
      label.textContent = row.label || '';
      const items = document.createElement('div');
      await OG.core.render.node(row.items || [], items, inst);
      line.append(label, items);
      panel.appendChild(line);
    }
    root.appendChild(panel);
  }
  if (boxed) el.appendChild(root);

  if (boxed || node.search) OG.toolbar.wire(bar, boxed ? root : bar, node, inst);
  const kept = node.id && node.remember !== false && inst && inst._ogBars && inst._ogBars[node.id];
  if (kept && bar._ogWired && Object.keys(kept).length) OG.toolbar.restore(bar, kept);
});
