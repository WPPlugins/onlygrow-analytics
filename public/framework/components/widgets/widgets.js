OG.widgets = OG.widgets || {};

Object.assign(OG.widgets, {
  order(el) {
    const box = el && el.closest ? (el.closest('.og-widgets') || el) : el;
    return box ? OG.widgets.drag._ids(box) : [];
  },

  reset(el) {
    const box = el && el.closest ? (el.closest('.og-widgets') || el) : el;
    if (!box || !box._og) return;
    const byId = new Map([...box.children].map(c => [c.dataset.id, c]));
    box._og.declared.forEach(id => { if (byId.has(id)) box.appendChild(byId.get(id)); });
    box._og.notify();
    if (box._og.key) OG.cache.local.delete(box._og.key);
  },

  _sort(items, ids) {
    if (!Array.isArray(ids) || !ids.length) return items;
    const pos = new Map(ids.map((id, i) => [String(id), i]));
    return items
      .map((it, i) => ({ it, k: pos.has(String(it.id)) ? pos.get(String(it.id)) : ids.length + i }))
      .sort((a, b) => a.k - b.k)
      .map(x => x.it);
  },

  _grip(label) {
    return `<button type="button" class="og-widget-grip" aria-label="${label}" title="${label}">${(OG.icons && OG.icons.get('grip')) || '⠿'}</button>`;
  },

  _head(it, grip, label) {
    const body = '<div class="og-widget-body"></div>';
    const hasTitle = !!(it.title || it.icon);
    const hasActions = Array.isArray(it.actions) && it.actions.length > 0;
    if (it.tabs || (!hasTitle && !grip && !hasActions)) return body;
    const ico = it.icon ? `<span class="og-widget-ico">${(OG.icons && OG.icons.get(it.icon)) || it.icon}</span>` : '';
    return `<div class="og-widget-head">${grip ? OG.widgets._grip(label) : ''}`
      + `<div class="og-widget-title">${ico}<span></span></div>`
      + `<div class="og-widget-actions"></div></div>${body}`;
  },
});

OG.core.render.register('widgets', async (node, el, inst) => {
  el = OG.core.render.target(node, el);
  const cols = [2, 3, 4].includes(+node.cols) ? +node.cols : 3;
  const drag = node.draggable !== false;
  const items = (node.items || []).filter(Boolean);

  const custom = OG.widgets.cols.parse(node.breakpoints).length > 0;

  const box = document.createElement('div');
  box.className = `og-cols ${custom ? 'og-widgets-bp' : 'og-cols-' + cols} og-widgets og-widgets-${node.variant === 'plain' ? 'plain' : 'card'}`
    + (node.class ? ' ' + node.class : '');
  OG.core.render.ident(box, 'og-widgets', node.id);
  el.appendChild(box);

  const key = node.save && node.id ? 'widgets.' + (inst && inst.slug ? inst.slug : 'app') + '.' + node.id : null;
  const list = OG.widgets._sort(items, node.order || (key && OG.cache.local.get(key)));

  if ((drag || items.some(i => i.icon)) && !OG.icons) {
    try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  }
  }

  const label = node.gripLabel || 'Mover';
  const parts = list.map((it) => {
    const w = document.createElement('section');
    w.className = 'og-widget';
    w.dataset.id = it.id != null ? String(it.id) : '';
    if (it.span && typeof it.span === 'object') {
      w.dataset.spans = JSON.stringify(it.span);
    } else {
      const span = Math.min(Math.max(custom ? Math.round((parseFloat(it.span) || 1) * 2) / 2 : parseInt(it.span, 10) || 1, 1), 4);
      if (span > 1) w.dataset.span = span;
    }
    OG.core.render.ident(w, 'og-widget', it.id);
    w.innerHTML = OG.widgets._head(it, drag && !it.fixed, label);
    const title = w.querySelector('.og-widget-title > span');
    if (title) title.textContent = it.title || '';
    box.appendChild(w);
    return { it, w };
  });

  if (custom) OG.widgets.cols.bind(box, node);

  await Promise.all(parts.map(async ({ it, w }) => {
    const body = w.querySelector('.og-widget-body');
    if (it.tabs) {
      await OG.core.render.node({ type: 'tabs', tabs: it.tabs, active: it.active, actions: it.actions || [] }, body, inst);
      const slot = body.querySelector('.og-tabs-actions');
      if (slot && drag && !it.fixed) slot.insertAdjacentHTML('beforeend', OG.widgets._grip(label));
      return;
    }
    const acts = w.querySelector('.og-widget-actions');
    if (acts) await OG.core.render.node(it.actions || [], acts, inst);
    await OG.core.render.node(it.src ? { type: 'view', src: it.src } : (it.children || []), body, inst);
  }));

  const notify = () => {
    const order = OG.widgets.order(box);
    if (key) OG.cache.local.set(key, order);
    box.dispatchEvent(new CustomEvent('og:widgets:change', { bubbles: true, detail: { id: node.id, order } }));
    if (node.onChange && inst) inst._runHook(node.onChange, box);
  };
  box._og = { key, declared: items.map(i => String(i.id)), notify };
  if (drag) OG.widgets.drag.bind(box, notify);
});
