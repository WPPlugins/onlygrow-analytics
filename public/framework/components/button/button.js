OG.core.render.register('button', async (node, el, inst) => {
  const btn = document.createElement('button');
  btn.type = node.submit ? 'submit' : 'button';
  btn.className = 'og-btn og-btn-' + (node.variant || 'default')
    + (node.size ? ' og-btn-' + node.size : '')
    + (node.icon && !node.label ? ' og-btn-icon' : '')
    + (node.class ? ' ' + node.class : '');
  if (node.title)   btn.title = node.title;
  if (node.data) for (const k in node.data) btn.dataset[k] = node.data[k];
  if (node.default) btn.setAttribute('data-og-default', '');
  if (node.form) btn.setAttribute('form', node.form);

  let ico = '';
  if (node.icon) {
    if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
    ico = `<span class="og-btn-ico">${(OG.icons && OG.icons.get(node.icon)) || node.icon}</span>`;
  }
  const caret = node.menu && node.label
    ? `<span class="og-btn-caret" aria-hidden="true">${(OG.icons && OG.icons.get('chevron-down')) || '▾'}</span>` : '';
  btn.innerHTML = ico + (node.label || '') + caret;

  if (node.submit) btn.addEventListener('click', () => {
    if (!btn.closest('form') && !btn.form) btn.dispatchEvent(new CustomEvent('og:submit', { bubbles: true }));
  });
  if (node.onClick) btn.addEventListener('click', () => inst._runHook(node.onClick, btn));
  if (node.modal)   btn.addEventListener('click', () => OG.openModal({ inst, view: node.modal }));
  if (node.close)   btn.addEventListener('click', () => btn.dispatchEvent(new CustomEvent('og:dismiss', { bubbles: true })));
  el.appendChild(btn);
  if (node.menu) await OG.menu.attach(btn, node.menu, inst, { onSelect: node.onSelect, align: node.menuAlign });
});
