OG.tabs = OG.tabs || {};
OG.tabs._seq = 0;

OG.tabs.mount = async function (node, el, inst) {
  const access = {};
  const tabs = (node.tabs || []).filter(Boolean).filter(t => {
    access[t.id] = t.can ? OG.auth.access(inst, t.can) : 'show';
    return access[t.id] !== 'hide';
  });
  if (!tabs.length) return;

  const id   = 'tabs-' + (++OG.tabs._seq);
  const root = OG.tabs.buildShell(id, tabs, node.level, node.vertical, Array.isArray(node.actions));
  OG.core.render.ident(root, 'og-tabs', node.id);
  el.appendChild(root);

  const slot = root.querySelector(':scope > .og-tabs-actions');
  if (slot && node.actions.length) await OG.core.render.node(node.actions, slot, inst);

  const header = root.querySelector('.og-tabs-header');
  const denied = tabs.filter(t => access[t.id] === 'disable');
  OG.auth.disable(denied.map(t => header.querySelector(`.og-tab-btn[data-tab="${t.id}"]`)), inst);
  OG.scrollFade.watch(header);

  header.addEventListener('click', (e) => {
    const btn = e.target.closest('.og-tab-btn');
    if (!btn) return;
    OG.tabs.activate(root, tabs, btn.dataset.tab, inst);
    OG.tabs.reveal(btn);
    if (node.screen && inst.routes) OG.core.router.setTab(btn.dataset.tab);
  });

  const open = tabs.filter(t => access[t.id] === 'show');
  const initial = open.find(t => t.id === node.active) || open.find(t => t.active) || open[0];

  if (initial) await OG.tabs.activate(root, tabs, initial.id, inst);
};

OG.tabs.reveal = function (btn) {
  const header = btn.parentElement;
  if (!header || header.scrollWidth <= header.clientWidth) return;
  const peek = 44;
  const h = header.getBoundingClientRect();
  const b = btn.getBoundingClientRect();
  let delta = 0;
  if (b.right > h.right)     delta = (b.right - h.right) + peek;
  else if (b.left < h.left)  delta = (b.left - h.left) - peek;
  if (delta) header.scrollBy({ left: delta, behavior: 'smooth' });
};

OG.tabs.activate = function (root, tabs, tabId, inst) {
  const header = root.querySelector('.og-tabs-header');
  header.querySelectorAll('.og-tab-btn').forEach(b =>
    b.classList.toggle('is-active', b.dataset.tab === tabId));
  const panel = root.querySelector('#' + root.dataset.id + '-panel');
  return OG.tabs.showPanel(panel, tabs.find(t => t.id === tabId), inst);
};

OG.core.render.register('tabs', (node, el, inst) => OG.tabs.mount(node, el, inst));
