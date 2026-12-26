OG.table = OG.table || {};

OG.table._selCol = function (node, set) {
  if (!node || !node.select || !node.id) return null;
  const key = (typeof node.select === 'object' && node.select.key) || 'id';
  return { key: '_og_sel', _sel: true, _set: set, _key: key, fixed: true, export: false, label: '' };
};

OG.table._selHead = function (inst) {
  const label = OG.table.esc(OG.table._msg(inst, 'table_select_all', 'Seleccionar todas'));
  return `<th class="og-col-sel"><input type="checkbox" class="og-sel" data-og-sel-all aria-label="${label}" title="${label}"></th>`;
};

OG.table._selCell = function (col, row) {
  const k = String(row[col._key] ?? '');
  return `<input type="checkbox" class="og-sel" data-og-sel value="${OG.table.esc(k)}"${col._set.has(k) ? ' checked' : ''}>`;
};

OG.table._selWire = function (entry, wrap, frame) {
  entry.sel = entry.selCol._set;
  wrap.addEventListener('change', (e) => {
    const box = e.target;
    if (!box.matches || !box.matches('input.og-sel')) return;
    if (box.hasAttribute('data-og-sel-all')) {
      entry.tbody.querySelectorAll('input[data-og-sel]').forEach((c) => {
        c.checked = box.checked;
        if (box.checked) entry.sel.add(c.value); else entry.sel.delete(c.value);
      });
    } else if (box.checked) entry.sel.add(box.value); else entry.sel.delete(box.value);
    OG.table._selSync(entry);
    OG.table._selEmit(entry, frame);
  });
  entry.selFrame = frame;
};

OG.table._selSync = function (entry) {
  const all = entry.thead && entry.thead.querySelector('input[data-og-sel-all]');
  if (!all) return;
  const boxes = [...entry.tbody.querySelectorAll('input[data-og-sel]')];
  const on = boxes.filter((c) => c.checked).length;
  all.checked = !!boxes.length && on === boxes.length;
  all.indeterminate = on > 0 && on < boxes.length;
};

OG.table._selEmit = function (entry, frame) {
  const keys = [...entry.sel];
  (frame || entry.selFrame).dispatchEvent(new CustomEvent('og:table:select', { bubbles: true, detail: { id: entry.node.id, keys, count: keys.length } }));
};

OG.table.selected = function (id) {
  const entry = OG.table._reg[id];
  if (!entry || !entry.sel || !entry.sel.size) return [];
  const k = entry.selCol._key;
  return (OG.table._pgRows(entry.raw) || []).filter((r) => entry.sel.has(String(r[k] ?? '')));
};

OG.table.selectClear = function (id) {
  const entry = OG.table._reg[id];
  if (!entry || !entry.sel) return;
  const had = entry.sel.size;
  entry.sel.clear();
  entry.tbody.querySelectorAll('input[data-og-sel]:checked').forEach((c) => { c.checked = false; });
  OG.table._selSync(entry);
  if (had) OG.table._selEmit(entry);
};
