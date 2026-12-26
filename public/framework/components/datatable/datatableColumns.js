OG.table = OG.table || {};

OG.table._colStoreKey = (node) => 'table.cols.' + ((node.columnPicker && node.columnPicker.persist) || node.id || 'table');

OG.table._colsInit = function (node) {
  const all = node.columns || [];
  if (!node.columnPicker) return all;
  let saved = null;
  try { saved = OG.cache.local.get(OG.table._colStoreKey(node)); } catch (e) {  }
  const known = saved && Array.isArray(saved.known) ? saved.known : [];
  const on = saved && Array.isArray(saved.on) ? saved.on : null;
  return all.filter(c => c.fixed || (on && known.includes(c.key) ? on.includes(c.key) : !c.hidden));
};

OG.table._colsSave = function (entry) {
  const all = entry.node.columns || [];
  try {
    OG.cache.local.set(OG.table._colStoreKey(entry.node), {
      on: entry.cols.filter(c => !c.fixed).map(c => c.key), known: all.map(c => c.key),
    });
  } catch (e) {  }
};

OG.table.columns = function (id) {
  const entry = OG.table._reg[id];
  return entry ? entry.cols.map(c => c.key) : [];
};

OG.table.setColumns = function (id, keys) {
  const entry = OG.table._reg[id];
  if (!entry) return Promise.resolve();
  const all = entry.node.columns || [];
  entry.cols = all.filter(c => c.fixed || keys.includes(c.key));
  if (entry.selCol) entry.cols.unshift(entry.selCol);
  if (entry.sort && !entry.cols.some(c => c.key === entry.sort.key)) entry.sort = null;
  entry.thead.innerHTML = OG.table.head(entry.cols, entry.sort, entry.inst);
  OG.table._colsSave(entry);
  OG.table._colsCount(entry);
  if (entry.colPicker && OG.picker) {
    const now = OG.picker.value(entry.colPicker) || [];
    if ([...now].sort().join() !== [...keys].sort().join()) OG.picker.set(entry.colPicker, keys);
  }
  if (OG.table._sortServer(entry) || !entry.raw) {
    if (entry.pg) { entry.pg.page = 1; entry.pg.allRows = null; }
    return OG.table.fillBody(entry);
  }
  return OG.table._paint(entry, entry.raw);
};

OG.table._colsCount = function (entry) {
  const n = entry.colBtn && entry.colBtn.querySelector('[data-og-cols-count]');
  if (n) n.textContent = entry.cols.length;
};

OG.table._colsNode = function (entry) {
  const node = entry.node;
  const cfg = node.columnPicker === true ? {} : (node.columnPicker || {});
  const all = (node.columns || []).filter(c => !c.fixed);
  const label = c => (c.menuLabel || (c.label != null && c.label !== '' ? c.label : c.key));
  const groups = (cfg.groups || []).slice();
  for (const c of all) if (c.group && !groups.some(g => g.id === c.group)) groups.push({ id: c.group, label: c.group });
  const opt = c => ({ value: c.key, label: label(c) });
  const loose = all.filter(c => !c.group || !groups.some(g => g.id === c.group)).map(opt);
  const options = loose.concat(groups.map(g => ({ group: g.label, options: all.filter(c => c.group === g.id).map(opt) }))
    .filter(g => g.options.length));
  const text = cfg.label || OG.table._msg(entry.inst, 'table_columns', 'Columnas');
  return {
    cfg, all, text,
    node: { type: 'picker', multiple: true, marker: 'check', search: all.length > 8, display: 'count', done: true, visible: 10,
      class: 'og-table-cols', placeholder: text, countLabel: text + ' · {n}', options, value: entry.cols.filter(c => !c.fixed).map(c => c.key) },
  };
};

OG.table._colsWire = function (entry, wrap, all) {
  entry.colPicker = wrap;
  wrap.addEventListener('og:picker:change', (e) => {
    const keys = (e.detail && e.detail.value) || [];
    OG.table.setColumns(entry.node.id, all.map(c => c.key).filter(k => keys.includes(k)));
  });
};

OG.table._colsPicker = async function (entry, frame) {
  const made = OG.table._colsNode(entry);
  if (!made.all.length) return;
  await OG.core.components.ensure('picker');
  let btn = null;
  if (made.cfg.button) {
    const find = () => (typeof made.cfg.button === 'string' ? document.querySelector(made.cfg.button) : made.cfg.button);
    for (let i = 0; i < 60 && !(btn = find()); i++) await new Promise(r => requestAnimationFrame(r));
  }
  if (btn) return OG.table.columnsButton(entry.node.id, btn);
  const tools = document.createElement('div');
  tools.className = 'og-table-tools';
  frame.parentNode.insertBefore(tools, frame);
  await OG.core.render.node(made.node, tools, entry.inst);
  const wrap = tools.querySelector('.og-picker-field');
  if (wrap) OG.table._colsWire(entry, wrap, made.all);
};

OG.table.columnsButton = async function (id, btn) {
  const entry = OG.table._reg[id];
  if (!entry || !btn || btn._ogPicker) return;
  await OG.core.components.ensure('picker');
  const made = OG.table._colsNode(entry);
  if (!btn.title && !btn.getAttribute('aria-label')) btn.setAttribute('aria-label', made.text);
  if (made.cfg.count && !btn.querySelector('[data-og-cols-count]')) {
    btn.classList.remove('og-btn-icon');
    btn.insertAdjacentHTML('beforeend', '<span class="og-table-cols-n" data-og-cols-count></span>');
  }
  const wrap = await OG.picker.attach(btn, made.node, entry.inst);
  if (!wrap) return;
  entry.colBtn = btn;
  OG.table._colsWire(entry, wrap, made.all);
  OG.table._colsCount(entry);
};
