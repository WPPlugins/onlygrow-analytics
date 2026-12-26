window.ogAnalyticsListWidget = (() => {
  const reduced = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function create(cfg) {
    const tr = (inst, key) => inst.t('{{analytics.' + cfg.i18n + '.' + key + '}}');

    function scale(inst, rows, total) {
      const num = window.ogAnalyticsFormat.number(inst, { notation: 'compact', maximumFractionDigits: 1 });
      const pct = window.ogAnalyticsFormat.number(inst, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
      const max = Math.max(...rows.map(r => r.n), 1);
      return {
        width: n => Math.max(2, Math.round(n / max * 100)) + '%',
        cell: n => `${num.format(n)}<span class="oga-list-pct">${total > 0 ? pct.format(n / total * 100) + '%' : ''}</span>`,
      };
    }

    const tip = (v) => v.badge ? '' : ` title="${esc(v.title || v.label)}"`;
    const label = (v) => `${v.icon || ''}<span class="oga-list-text">${esc(v.label)}</span>${v.badge || ''}`;
    const rowHtml = (v, n, s) => `<tr data-key="${esc(v.key)}" data-n="${Number(n) || 0}">
        <td class="oga-list-name"><span class="oga-list-bar" style="width:${s.width(n)}"></span><span class="oga-list-label"${tip(v)}>${label(v)}</span></td>
        <td class="oga-list-n">${s.cell(n)}</td>
      </tr>`;

    async function fill(inst, el, period, live = false) {
      const list = el.dataset.ogaList;
      const seq = (el._ogaSeq || 0) + 1;
      el._ogaSeq = seq;
      if (!live) el.classList.add('is-loading');
      let data = null;
      let err = null;
      try {
        data = await window.ogAnalyticsApi.get(inst, `${cfg.endpoint}?period=${encodeURIComponent(period)}&list=${encodeURIComponent(list)}`);
      } catch (e) { err = e;  }
      if (seq !== el._ogaSeq || !el.isConnected) return;
      el.classList.remove('is-loading');
      const rows = data && data.rows;
      const key = list + '|' + period;
      const tbody = el.querySelector('tbody');
      if (live && tbody && el._ogaKey === key && Array.isArray(rows) && rows.length) {
        update(inst, list, tbody, rows, data.total);
        return;
      }
      el.innerHTML = render(inst, list, rows, data && data.total, err);
      el._ogaKey = key;
    }

    function render(inst, list, rows, total, err) {
      if (!Array.isArray(rows)) return `<p class="oga-list-empty">${esc(OG.http.message(err, tr(inst, 'error')))}</p>`;
      if (!rows.length) return empty(inst, list);
      const s = scale(inst, rows, total);
      return `<div class="og-table-wrap"><table class="og-table og-table-flat oga-list-table">
        <thead><tr><th>${esc(tr(inst, 'col_' + list))}</th><th class="oga-list-n">${esc(tr(inst, 'n_' + list))}</th></tr></thead>
        <tbody>${rows.map(r => rowHtml(cfg.row(r, inst, list), r.n, s)).join('')}</tbody></table></div>`;
    }

    function empty(inst, list) {
      const own = cfg.empty ? cfg.empty(inst, list) : null;
      if (own) return own;
      const day = inst.config.journey ? Number(inst.config.journey.day) : NaN;
      return `<p class="oga-list-empty">${esc(tr(inst, 'empty'))}</p>`
        + (day <= 1 ? `<p class="oga-list-empty oga-list-hint">${esc(inst.t('{{analytics.list_widget.empty_new}}'))}</p>` : '');
    }

    function update(inst, list, tbody, rows, total) {
      const s = scale(inst, rows, total);
      const old = new Map([...tbody.rows].map(row => [row.dataset.key, row]));
      const before = new Map([...old].map(([k, row]) => [k, row.getBoundingClientRect().top]));

      const prevN = new Map([...old].map(([k, row]) => [k, Number(row.dataset.n)]));
      const grew  = (r, k) => (prevN.has(k) && r.n > prevN.get(k) ? 1 : 0);
      rows = rows.map((r, i) => ({ r, i, k: String(cfg.row(r, inst, list).key), z: Number(r.n) > 0 ? Math.random() : i }))
        .sort((a, b) => (b.r.n - a.r.n) || (grew(b.r, b.k) - grew(a.r, a.k)) || (a.z - b.z))
        .map(x => x.r);

      rows.forEach((r) => {
        const v = cfg.row(r, inst, list);
        let row = old.get(String(v.key));
        if (row) {
          old.delete(String(v.key));
          row.dataset.n = r.n;
          row.querySelector('.oga-list-bar').style.width = s.width(r.n);
          row.querySelector('.oga-list-label').title = v.title || v.label;
          const cell = row.querySelector('.oga-list-n');
          const html = s.cell(r.n);
          if (cell.innerHTML !== html) cell.innerHTML = html;
        } else {
          const tmp = document.createElement('tbody');
          tmp.innerHTML = rowHtml(v, r.n, s);
          row = tmp.firstElementChild;
          if (!reduced()) row.classList.add('is-new');
        }
        tbody.appendChild(row);
      });
      old.forEach(row => row.remove());

      if (reduced()) return;
      [...tbody.rows].forEach((row) => {
        const top = before.get(row.dataset.key);
        if (top == null) return;
        const dy = top - row.getBoundingClientRect().top;
        if (!dy) return;
        row.style.transition = 'none';
        row.style.transform = `translateY(${dy}px)`;
        row.getBoundingClientRect();
        row.style.transition = '';
        row.style.transform = '';
      });
    }

    function mount(inst, widget) {
      const visible = () => [...widget.querySelectorAll('[data-oga-list]')].filter(el => !el.closest('[hidden]'));
      widget.addEventListener('og:tabs:show', (e) => {
        const period = widget.dataset.ogaPeriod;
        const el = !e.detail.first && period && e.detail.panel.querySelector('[data-oga-list]');
        if (el) fill(inst, el, period, el._ogaKey === el.dataset.ogaList + '|' + period);
      });
      return {
        load(period) {
          widget.dataset.ogaPeriod = period;
          visible().forEach(el => fill(inst, el, period));
        },
        refresh() {
          if (widget.dataset.ogaPeriod) visible().forEach(el => fill(inst, el, widget.dataset.ogaPeriod, true));
        },
      };
    }

    function open(inst, box) {
      const el = box.querySelector('[data-oga-list]');
      const period = el && el.closest('.og-widget')?.dataset.ogaPeriod;
      if (el && period) fill(inst, el, period);
    }

    async function expand(inst, btn) {
      const widget = btn.closest('.og-widget');
      const tab = widget && widget.querySelector('.og-tab-btn.is-active');
      const tabId = tab ? tab.dataset.tab : '';
      const list = (cfg.expandAs && cfg.expandAs[tabId]) || tabId;
      const period = (widget && widget.dataset.ogaPeriod) || 'today';
      await OG.hooks.ready(inst);
      const cols = OG.hooks.apply('analytics:detail_columns', window.ogAnalyticsDetails.columns(inst, cfg.endpoint, list),
        { inst, endpoint: cfg.endpoint, list });
      window.ogAnalyticsDetails.open(inst, {
        view: cfg.detail,
        title: list !== tabId ? tr(inst, 'tab_' + list)
          : (tab ? ((tab.querySelector('[data-og-tooltip]') || {}).dataset || {}).ogTooltip || tab.textContent.trim() : ''),
        path: (q, page, per) => `${cfg.endpoint}?period=${encodeURIComponent(period)}&list=${encodeURIComponent(list)}&limit=${per}&page=${page}&q=${q}${cols.length ? '&cols=1' : ''}`,
        cols,
        search: typeof cfg.search === 'function' ? cfg.search(list) : (cfg.search || 'server'),
        row: r => cfg.row(r, inst, list),
        col: tr(inst, 'col_' + list),
        n: tr(inst, 'n_' + list),
      });
    }

    return { mount, open, expand, row: cfg.row };
  }

  return { create };
})();
