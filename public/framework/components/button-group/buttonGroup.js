OG.buttonGroup = {
  value(el) {
    const g = el && el.closest ? (el.closest('.og-btn-group') || el) : el;
    return g ? (g.dataset.value || '') : '';
  },

  set(el, value) {
    const g = el && el.closest ? (el.closest('.og-btn-group') || el) : el;
    if (!g) return;
    const v = String(value);
    let hit = false;
    g.querySelectorAll('[data-value]').forEach((b) => {
      const on = b.dataset.value === v;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
      if (on) hit = true;
    });
    g.dataset.value = hit ? v : '';
  },
};

OG.core.render.register('button-group', async (node, el, inst) => {
  const opts = Array.isArray(node.options) ? node.options : [];
  const size = node.size ? ' og-btn-group-' + node.size : '';
  const kind = ' og-btn-group-' + (node.variant || 'soft');

  const g = document.createElement('div');
  g.className = 'og-btn-group' + size + kind + (node.block ? ' og-btn-group-block' : '');
  g.setAttribute('role', 'group');
  if (node.id) g.id = node.id;

  if (opts.some(o => o.icon) && !OG.icons) {
    try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  }
  }

  g.innerHTML = opts.map((o) => {
    const ico = o.icon ? '<span class="og-btn-ico">' + ((OG.icons && OG.icons.get(o.icon)) || o.icon) + '</span>' : '';
    if (o.action) {
      return '<button type="button" class="og-btn-group-i is-action' + (o.class ? ' ' + o.class : '') + '" data-action="' + o.action + '"'
        + (o.title ? ' title="' + o.title + '" aria-label="' + o.title + '"' : '')
        + (o.disabled ? ' disabled' : '') + '>' + ico + (o.label || '') + '</button>';
    }
    return '<button type="button" class="og-btn-group-i' + (o.class ? ' ' + o.class : '') + '" data-value="' + o.value + '"'
      + (o.title ? ' title="' + o.title + '"' : '')
      + (o.disabled ? ' disabled' : '')
      + ' aria-pressed="false">' + ico + (o.label || '') + '</button>';
  }).join('');

  OG.buttonGroup.set(g, node.value != null ? node.value : (opts.length ? opts[0].value : ''));

  g.addEventListener('click', (e) => {
    const a = e.target.closest('[data-action]');
    if (a) { if (!a.disabled) inst._runHook(a.dataset.action, a); return; }
    const b = e.target.closest('[data-value]');
    if (!b || b.disabled || b.dataset.value === g.dataset.value) return;
    OG.buttonGroup.set(g, b.dataset.value);
    if (node.onChange) inst._runHook(node.onChange, g);
  });

  el.appendChild(g);
});
