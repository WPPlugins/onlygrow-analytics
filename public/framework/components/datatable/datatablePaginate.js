OG.table = OG.table || {};

OG.table._pgInit = function (node) {
  if (!node || !node.paginate) return null;
  if (!node.id) { console.warn('[OG] datatable: `paginate` requiere `id` en el nodo — se ignora'); return null; }
  const p = (typeof node.paginate === 'number') ? { size: node.paginate } : (node.paginate || {});
  return {
    mode:    p.mode === 'api' ? 'api' : 'local',
    size:    Math.max(1, parseInt(p.size, 10) || 25),
    page:    1,
    total:   null,
    lastPage: null,
    allRows: null
  };
};

OG.table._pgRows = function (res) {
  return Array.isArray(res) ? res
    : (res && (res.data || res.rows || res.logs || Object.values(res).find(Array.isArray))) || [];
};

OG.table._pgApply = function (pg, res) {
  const arr = OG.table._pgRows(res);

  if (pg.mode === 'api') {
    if (res && typeof res.total === 'number') {
      pg.total    = res.total;
      pg.size     = res.per_page || pg.size;
      pg.page     = res.current_page || pg.page;
      pg.lastPage = res.last_page || Math.max(1, Math.ceil(pg.total / pg.size));
    } else {
      pg.total = arr.length; pg.page = 1; pg.lastPage = 1;
    }
    return arr;
  }

  pg.allRows  = arr;
  pg.total    = arr.length;
  pg.lastPage = Math.max(1, Math.ceil(arr.length / pg.size));
  if (pg.page > pg.lastPage) pg.page = pg.lastPage;
  const start = (pg.page - 1) * pg.size;
  return arr.slice(start, start + pg.size);
};

OG.table._pgGo = function (id, page) {
  const entry = OG.table._reg[id];
  if (!entry || !entry.pg) return;
  const pg = entry.pg;
  const target = Math.min(Math.max(1, page), pg.lastPage || 1);
  if (target === pg.page) return;
  pg.page = target;

  if (pg.mode === 'local') {
    const start = (pg.page - 1) * pg.size;
    const rows = (pg.allRows || []).slice(start, start + pg.size);
    entry.tbody.innerHTML = OG.table.body(entry.cols, rows, entry.inst, entry.node);
    OG.table._tail(entry, rows);
    OG.table._renderFoot(entry);
  } else {
    OG.table.fillBody(entry);
  }
};

OG.table._renderFoot = function (entry) {
  const { pg, foot, inst, node } = entry;
  if (!pg || !foot) return;

  const total = pg.total || 0;
  const from  = total === 0 ? 0 : (pg.page - 1) * pg.size + 1;
  const to    = Math.min(pg.page * pg.size, total);
  const last  = pg.lastPage || 1;
  const t     = (k, d) => OG.table._msg(inst, k, d);
  const esc   = OG.table.esc;

  if (last <= 1) {
    foot.innerHTML = total ? `<span class="og-table-pg-count">${total}</span>` : '';
    return;
  }

  const btn = (dir, label, dis) =>
    `<button type="button" class="og-table-pg-btn" data-dir="${dir}"${dis ? ' disabled' : ''}>${esc(label)}</button>`;

  foot.innerHTML =
    btn('prev', '‹ ' + t('table_prev', 'Anterior'), pg.page <= 1)
    + `<span class="og-table-pg-count">${from}–${to} ${esc(t('table_of', 'de'))} ${total}</span>`
    + btn('next', t('table_next', 'Siguiente') + ' ›', pg.page >= last);

  foot.querySelectorAll('.og-table-pg-btn').forEach((b) => {
    b.addEventListener('click', () => OG.table._pgGo(node.id, pg.page + (b.dataset.dir === 'next' ? 1 : -1)));
  });
};
