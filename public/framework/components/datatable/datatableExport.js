OG.table = OG.table || {};

OG.table._exportCfg = node => (node.export === true ? {} : (node.export || {}));

OG.table._exportRows = async function (entry, columns) {
  const { node, inst, pg } = entry;
  const cfg = OG.table._exportCfg(node);
  const max = cfg.max || 5000;
  const own = OG.table._fn(cfg.load);
  if (own) return OG.table._pgRows(await own(inst, node, { sort: entry.sort || null, columns, max })).slice(0, max);
  const api = pg && pg.mode === 'api';
  if (!api) {
    const rows = OG.table._pgRows(node.rows || entry.raw || []);
    return entry.sort ? OG.table._sortRows(rows, entry.sort) : rows;
  }
  const fn = OG.table._fn(node.load);
  const per = cfg.perPage || pg.size;
  const out = [];
  for (let page = 1; out.length < max; page++) {
    const res = await fn(inst, node, { page, perPage: per, sort: entry.sort || null, columns });
    const rows = OG.table._pgRows(res);
    out.push(...rows);
    const last = res && (res.last_page || res.lastPage);
    if (!rows.length || (last && page >= last) || (!last && rows.length < per)) break;
  }
  return out.slice(0, max);
};

OG.table._plain = function (html) {
  const t = document.createElement('template');
  t.innerHTML = String(html).replace(/<br\s*\/?>/gi, ' ').replace(/></g, '> <');
  t.content.querySelectorAll('.og-td-null').forEach(n => n.remove());
  return (t.content.textContent || '').replace(/\s+/g, ' ').trim();
};

OG.table._csvValue = function (col, row) {
  const v = row[col.key];
  const own = OG.table._fn(col.csv);
  if (own) return own(v, row, col);
  if (col.format) return OG.table._plain(OG.table.cell(col, row));
  return v == null ? '' : (typeof v === 'object' ? JSON.stringify(v) : v);
};

OG.table._csvCell = function (v) {
  if (v == null) return '';
  if (typeof v === 'number') return Number.isFinite(v) ? String(v) : '';
  if (typeof v === 'boolean') return v ? 'true' : 'false';
  let s = String(v);
  if (/^[=+\-@\t\r]/.test(s) && !/^-?\d+([.,]\d+)?$/.test(s)) s = "'" + s;
  return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
};

OG.table._exportKey = node => 'table.export.' + (OG.table._exportCfg(node).persist || node.id || 'table');
OG.table.exportColumns = function (id) {
  const entry = OG.table._reg[id];
  if (!entry) return [];
  const all = (entry.node.columns || []).filter(c => c.export !== false && !c.fixed);
  let saved = null;
  try { saved = OG.cache.local.get(OG.table._exportKey(entry.node)); } catch (e) {  }
  const keys = all.map(c => c.key);
  if (Array.isArray(saved)) return saved.filter(k => keys.includes(k));
  const pick = OG.table._exportCfg(entry.node).pick;
  return Array.isArray(pick) ? pick.filter(k => keys.includes(k)) : keys.slice(0, pick || 5);
};

OG.table.csv = async function (id, keys) {
  const entry = OG.table._reg[id];
  if (!entry) return '';
  const want = keys || OG.table.exportColumns(id);
  const cols = (entry.node.columns || []).filter(c => c.export !== false && (c.fixed || want.includes(c.key)));
  if (!cols.length) return '';
  const rows = await OG.table._exportRows(entry, cols.map(c => c.key));
  const head = cols.map(c => OG.table._csvCell(c.menuLabel || (c.label != null && c.label !== '' ? c.label : c.key)));
  const lines = [head.join(',')].concat(rows.map(r => cols.map(c => OG.table._csvCell(OG.table._csvValue(c, r))).join(',')));
  return lines.join('\r\n') + '\r\n';
};

OG.table._download = function (name, text, type) {
  const blob = new Blob(['﻿' + text], { type: type + ';charset=utf-8' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
};

OG.table.export = async function (id, format = 'csv', keys) {
  const entry = OG.table._reg[id];
  if (!entry) return;
  const cfg = OG.table._exportCfg(entry.node);
  const d = new Date();
  const day = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const base = String(cfg.name || id).replace(/[^\w.-]+/g, '-') + '-' + day;
  const btn = entry.exportBtn;
  if (btn) { btn.classList.add('is-busy'); btn.setAttribute('aria-busy', 'true'); }
  try {
    if (format === 'csv') { const text = await OG.table.csv(id, keys); if (text) OG.table._download(base + '.csv', text, 'text/csv'); }
  } catch (e) {
    console.error('[OG] datatable export', e);
    if (OG.toast) OG.toast.error(OG.table._msg(entry.inst, 'table_export_error', 'No se pudo descargar'));
  } finally {
    if (btn) { btn.classList.remove('is-busy'); btn.removeAttribute('aria-busy'); }
  }
};

OG.table._exportNode = function (entry) {
  const id = entry.node.id;
  const made = OG.table._colsNode({ ...entry, node: { ...entry.node, columns: (entry.node.columns || []).filter(c => c.export !== false) } });
  const text = OG.table._msg(entry.inst, 'table_export', 'Descargar');
  return {
    all: made.all, text,
    node: { ...made.node, class: 'og-table-export', placeholder: text, countLabel: text + ' · {n}', value: OG.table.exportColumns(id),
      done: { label: OG.table._msg(entry.inst, 'table_export_csv_btn', 'Descargar CSV'), onDone: (inst, wrap) => {
        const keys = OG.picker.value(wrap) || [];
        if (!keys.length) return;
        try { OG.cache.local.set(OG.table._exportKey(entry.node), keys); } catch (e) {  }
        OG.table.export(id, 'csv', keys);
      } } },
  };
};

OG.table.exportButton = async function (id, btn) {
  const entry = OG.table._reg[id];
  if (!entry || !btn || btn._ogPicker) return;
  await OG.core.components.ensure('picker');
  const made = OG.table._exportNode(entry);
  if (!made.all.length) return;
  if (!btn.title && !btn.getAttribute('aria-label')) btn.setAttribute('aria-label', made.text);
  entry.exportBtn = btn;
  await OG.picker.attach(btn, made.node, entry.inst);
};

OG.table._exportWire = async function (entry, frame) {
  const cfg = OG.table._exportCfg(entry.node);
  let btn = null;
  if (cfg.button) {
    const find = () => (typeof cfg.button === 'string' ? document.querySelector(cfg.button) : cfg.button);
    for (let i = 0; i < 60 && !(btn = find()); i++) await new Promise(r => requestAnimationFrame(r));
  }
  if (!btn) {
    let tools = frame.previousElementSibling;
    if (!tools || !tools.classList.contains('og-table-tools')) {
      tools = document.createElement('div');
      tools.className = 'og-table-tools';
      frame.parentNode.insertBefore(tools, frame);
    }
    if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
    btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'og-btn og-btn-ghost og-btn-sm og-btn-icon';
    btn.innerHTML = `<span class="og-btn-ico">${(OG.icons && OG.icons.get('download')) || '⬇'}</span>`;
    btn.title = OG.table._msg(entry.inst, 'table_export', 'Descargar');
    tools.insertBefore(btn, tools.firstChild);
  }
  return OG.table.exportButton(entry.node.id, btn);
};
