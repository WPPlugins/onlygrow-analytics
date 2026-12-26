OG.table = OG.table || {};

OG.table._fn = function (ref) {
  return (typeof ref === 'function') ? ref
       : (typeof ref === 'string')   ? ref.split('.').reduce((o, k) => (o ? o[k] : null), window)
       : null;
};

OG.table.esc = function (s) {
  return String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
};

OG.table.cell = function (col, row) {
  if (col._sel) return OG.table._selCell(col, row);
  const v = row[col.key];
  const fmt = OG.table._fn(col.format);
  if (fmt) return fmt(v, row, col);
  if (v == null || v === '') return '<span class="og-td-null">—</span>';
  return OG.table.esc(v);
};

OG.table._css = function (c, head) {
  const s = (c.align ? `text-align:${c.align};` : '') + (head && c.width ? `width:${c.width};` : '');
  return s ? ` style="${s}"` : '';
};

OG.table._cls = function (c) {
  return ' class="og-col-' + OG.core.render.identSlug(c.key) + '"';
};

OG.table.head = function (cols, sort, inst) {
  return '<tr>' + cols.map(c => {
    if (c._sel) return OG.table._selHead(inst);
    const label = OG.table.esc(c.label != null ? c.label : c.key);
    if (!c.sortable) return `<th${OG.table._cls(c)}${OG.table._css(c, true)}>${label}</th>`;
    const dir = sort && sort.key === c.key ? sort.dir : '';
    const aria = dir ? ` aria-sort="${dir === 'asc' ? 'ascending' : 'descending'}"` : '';
    return `<th${OG.table._cls(c)}${OG.table._css(c, true)}${aria}><button type="button" class="og-th-sort${dir ? ' is-' + dir : ''}" data-og-sort="${OG.table.esc(c.key)}">`
      + `${label}<span class="og-th-sort-ico" aria-hidden="true">${dir === 'asc' ? '▲' : dir === 'desc' ? '▼' : '↕'}</span></button></th>`;
  }).join('') + '</tr>';
};

OG.table._sortNext = function (col, sort) {
  const first = col.sortable === 'asc' ? 'asc' : 'desc';
  if (!sort || sort.key !== col.key) return { key: col.key, dir: first };
  if (sort.dir === first) return { key: col.key, dir: first === 'asc' ? 'desc' : 'asc' };
  return null;
};
OG.table._sortRows = function (rows, sort) {
  if (!sort || !Array.isArray(rows)) return rows;
  const k = sort.key, m = sort.dir === 'asc' ? 1 : -1;
  const empty = v => v == null || v === '';
  return rows.slice().sort((a, b) => {
    const x = a[k], y = b[k];
    if (empty(x) || empty(y)) return empty(x) - empty(y);
    const nx = Number(x), ny = Number(y);
    return m * (!isNaN(nx) && !isNaN(ny) ? nx - ny : String(x).localeCompare(String(y), undefined, { numeric: true }));
  });
};
OG.table._sortServer = function (entry) {
  return !!(entry.pg && entry.pg.mode === 'api');
};
OG.table._sortClick = function (entry, key) {
  const col = entry.cols.find(c => c.key === key);
  if (!col) return;
  entry.sort = OG.table._sortNext(col, entry.sort);
  entry.thead.innerHTML = OG.table.head(entry.cols, entry.sort, entry.inst);
  if (OG.table._sortServer(entry) || !entry.raw) {
    if (entry.pg) { entry.pg.page = 1; entry.pg.allRows = null; }
    return OG.table.fillBody(entry);
  }
  return OG.table._paint(entry, entry.raw);
};

OG.table._msg = function (inst, key, fallback) {
  return (inst && inst.t) ? inst.t('{{core.' + key + '}}') : fallback;
};

OG.table.notice = function (cols, text) {
  return `<tr><td class="og-td-empty" colspan="${cols.length}">${OG.table.esc(text)}</td></tr>`;
};

OG.table.body = function (cols, rows, inst, node) {
  if (!rows || !rows.length) return OG.table.notice(cols, (node && node.empty) || OG.table._msg(inst, 'table_empty', 'Sin datos'));
  const detail = node && OG.table._fn(node.detail);
  return rows.map(row => {
    const tr = '<tr>' + cols.map(c =>
      `<td${OG.table._cls(c)}${OG.table._css(c)}>${OG.table.cell(c, row)}</td>`
    ).join('') + '</tr>';
    const d = detail ? detail(row, inst) : '';
    return d ? tr + `<tr class="og-table-detail"><td colspan="${cols.length}">${d}</td></tr>` : tr;
  }).join('');
};

OG.table.skeleton = function (cols, n) {
  return (`<tr>${'<td><span class="og-skeleton"></span></td>'.repeat(cols.length)}</tr>`).repeat(n);
};

OG.table._reg = OG.table._reg || {};

OG.table.fillBody = async function (entry, quiet = false) {
  const { tbody, cols, node, inst, pg } = entry;
  let res = node.rows;

  const table = tbody.closest('table');
  const hasRows = !!tbody.querySelector('tr:not(.og-table-detail) td:not(.og-td-empty)');
  if (!res && node.load) {
    if (!quiet && hasRows) table.classList.add('is-loading');
    else if (!quiet) tbody.innerHTML = OG.table.skeleton(cols, node.skeleton || 5);
    const fn = OG.table._fn(node.load);
    try {
      const arg = (pg && pg.mode === 'api') ? { page: pg.page, perPage: pg.size, sort: entry.sort || null, columns: entry.cols.map(c => c.key) } : undefined;
      res = fn ? await fn(inst, node, arg) : [];
    } catch (e) {
      console.error('[OG] datatable load', e);
      table.classList.remove('is-loading');
      if (quiet) return;
      const key = e && e.status ? 'table_error' : 'table_offline';
      tbody.innerHTML = OG.table.notice(cols, OG.http.message(e,
        OG.table._msg(inst, key, key === 'table_offline' ? 'Sin conexión con el servidor'
                                                         : 'No se pudieron cargar los datos')));
      if (entry.foot) entry.foot.innerHTML = '';
      return;
    }
  }

  entry.raw = res;
  OG.table._paint(entry, res);
};

OG.table._paint = function (entry, res) {
  const { tbody, cols, node, inst, pg } = entry;
  const table = tbody.closest('table');
  if (entry.sort && !OG.table._sortServer(entry)) {
    res = OG.table._sortRows(OG.table._pgRows(res), entry.sort);
    if (pg) pg.allRows = null;
  }
  const rows = pg ? OG.table._pgApply(pg, res)
                  : OG.table._pgRows(res);
  tbody.innerHTML = OG.table.body(cols, rows || [], inst, node);
  OG.table._tail(entry, rows || []);
  if (entry.sel) OG.table._selSync(entry);
  table.classList.remove('is-loading');
  if (entry.foot) OG.table._renderFoot(entry);
};

OG.table._tail = function (entry, rows) {
  const { tbody, cols, node, inst, pg } = entry;
  const fn = node && OG.table._fn(node.tail);
  if (!fn || !rows.length || (pg && pg.page < (pg.lastPage || 1))) return;
  const html = fn(inst, node, { rows, total: pg ? pg.total : rows.length, page: pg ? pg.page : 1, lastPage: pg ? (pg.lastPage || 1) : 1 });
  if (html) tbody.insertAdjacentHTML('beforeend', `<tr class="og-table-tail"><td colspan="${cols.length}">${html}</td></tr>`);
};

OG.table.reload = function (id, opts = {}) {
  const entry = OG.table._reg[id];
  if (!entry) return Promise.resolve();
  if (entry.pg) { if (!opts.keepPage) entry.pg.page = 1; entry.pg.allRows = null; }
  if (entry.sel && entry.sel.size && !(opts.quiet && opts.keepPage)) OG.table.selectClear(id);
  return OG.table.fillBody(entry, !!opts.quiet);
};

OG.core.render.register('datatable', async (node, el, inst) => {
  const cols = (OG.table._colsInit ? OG.table._colsInit(node) : (node.columns || [])).slice();
  const selCol = OG.table._selCol(node, new Set());
  if (selCol) cols.unshift(selCol);
  const wrap = document.createElement('div');
  wrap.className = 'og-table-wrap';
  OG.core.render.ident(wrap, 'og-datatable', node.id);
  const tcls = node.class ? ' ' + String(node.class).replace(/[^\w\s-]/g, '') : '';
  const sort = node.sort && node.sort.key ? { key: node.sort.key, dir: node.sort.dir === 'asc' ? 'asc' : 'desc' } : null;
  wrap.innerHTML = `<table class="og-table${tcls}"><thead>${OG.table.head(cols, sort, inst)}</thead><tbody></tbody></table>`;
  const frame = document.createElement('div');
  frame.className = 'og-table-frame';
  frame.appendChild(wrap);
  el.appendChild(frame);
  OG.scrollFade.watch(wrap);

  const pg = OG.table._pgInit(node);
  let foot = null;
  if (pg) {
    foot = document.createElement('div');
    foot.className = 'og-table-foot';
    el.appendChild(foot);
  }

  const entry = { tbody: wrap.querySelector('tbody'), thead: wrap.querySelector('thead'), cols, node, inst, foot, pg, sort, raw: null, selCol };
  if (selCol) OG.table._selWire(entry, wrap, frame);
  if (cols.some(c => c.sortable)) {
    entry.thead.addEventListener('click', (e) => {
      const b = e.target.closest('[data-og-sort]');
      if (b) OG.table._sortClick(entry, b.dataset.ogSort);
    });
  }
  OG.table.moreHint(wrap, frame, node, inst);
  OG.table.truncateTips(entry.tbody, node, inst);
  if (node.id) OG.table._reg[node.id] = entry;
  if (node.columnPicker && node.id) OG.table._colsPicker(entry, frame).catch(e => console.error('[OG] datatable columns', e));
  if (node.export && node.id) OG.table._exportWire(entry, frame).catch(e => console.error('[OG] datatable export', e));
  await OG.table.fillBody(entry);
});
