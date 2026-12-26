OG.tabs = OG.tabs || {};

OG.tabs._len = (v) => (typeof v === 'number' ? v + 'px' : v);

OG.tabs.buildShell = function (id, tabs, level, vertical, withActions) {
  const isVert = !!(vertical && vertical.enabled);
  const acts = !!withActions && !isVert;
  const root = document.createElement('div');
  root.className = 'og-tabs'
    + (level === 'view' ? ' og-tabs-view' : '')
    + (isVert ? ' og-tabs-vertical' : '')
    + (acts ? ' og-tabs-has-actions' : '');
  root.dataset.id = id;
  root._cache = new Map();

  root.innerHTML = `
    <div class="og-tabs-header" role="tablist">
      ${tabs.map(t => `
        <button type="button" class="og-tab-btn" role="tab" data-tab="${t.id}">${t.label || t.id}</button>
      `).join('')}
    </div>${acts ? '<div class="og-tabs-actions"></div>' : ''}
    <div class="og-tab-panel" id="${id}-panel"></div>`;

  if (isVert) {
    const header = root.querySelector('.og-tabs-header');
    if (vertical.width)    header.style.width    = OG.tabs._len(vertical.width);
    if (vertical.maxWidth) header.style.maxWidth = OG.tabs._len(vertical.maxWidth);
    if (vertical.minWidth) header.style.minWidth = OG.tabs._len(vertical.minWidth);
  }

  return root;
};
