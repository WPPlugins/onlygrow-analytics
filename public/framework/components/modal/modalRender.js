OG.modal = OG.modal || {};

OG.modal.buildShell = function (m, inst) {
  const layer = document.createElement('div');
  layer.className = 'og-modal-layer og-instance og-pos-' + (m.position || 'center');
  const src = inst && inst.el;
  layer.setAttribute('data-theme', (src && src.getAttribute('data-theme')) || 'default');
  layer.setAttribute('data-mode',  (src && src.getAttribute('data-mode'))  || 'light');
  if (inst && inst.slug) layer.setAttribute('data-og-slug', inst.slug);

  const dialog = document.createElement('div');
  const size = (typeof m.size === 'string') ? m.size : (m.size ? 'custom' : 'md');
  const hasClose = m.close !== false;
  const side = m.close === 'left' ? 'left' : 'right';
  dialog.className = 'og-modal og-modal-' + size + (hasClose && side === 'left' ? ' og-x-left' : '');
  dialog.tabIndex = -1;
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  if (m.size && typeof m.size === 'object') {
    if (m.size.width)  dialog.style.setProperty('--og-modal-w', m.size.width);
    if (m.size.height) dialog.style.setProperty('--og-modal-h', m.size.height);
  }

  const hasHeader = m.header !== false && (m.header || m.title);
  const hasFooter = m.footer && m.footer !== false;
  const x = hasClose ? '<button class="og-modal-x og-modal-x-' + side + '" type="button" aria-label="Cerrar">×</button>' : '';

  dialog.innerHTML =
    (hasHeader ? '<header class="og-modal-header"></header>' : '') +
    x +
    '<div class="og-modal-body"></div>' +
    (hasFooter ? '<footer class="og-modal-footer"></footer>' : '');

  layer.innerHTML = '<div class="og-modal-backdrop"></div>';
  layer.appendChild(dialog);
  return layer;
};
