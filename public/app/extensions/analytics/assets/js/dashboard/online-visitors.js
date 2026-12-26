window.ogAnalyticsOnlineVisitors = (() => {
  const TABLE = 'online-visitors-table';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let inst = null;

  let timeReady = null;
  const time = () => timeReady || (timeReady = (window.OG && OG.time ? Promise.resolve()
    : OG.core.loader.script(OG.base + 'utils/time/time.js')).then(() => OG.time.use(inst.lang, inst.fallbackLang)).catch(() => {}));

  async function load(i) {
    if (!inst) inst = i;
    window.ogAnalyticsVisitorsRecent.bind(inst);
    const [rows] = await Promise.all([window.ogAnalyticsApi.get(inst, 'stats/visitors?list=online'), time()]);
    requestAnimationFrame(() => { if (window.OG && OG.time) OG.time.live(document); });
    const list = Array.isArray(rows) ? rows : [];
    const count = document.querySelector('[data-oga-online-count]');
    if (count) count.textContent = list.length ? inst.t('{{analytics.online.count}}').replace('%s', list.length) : '';
    return list;
  }

  const starts = new Map();
  function duration(v, r) {
    const fromServer = Date.now() - (r.duration || 0) * 1000;
    const start = Math.min(starts.get(r.id) ?? fromServer, fromServer);
    starts.set(r.id, start);
    if (starts.size > 200) starts.delete(starts.keys().next().value);
    const since = new Date(start).toISOString();
    const secs = Math.floor((Date.now() - start) / 1000);
    const text = window.OG && OG.time ? OG.time.elapsed(secs) : secs + 's';
    return `<span class="oga-online-time" data-tempo="${since}" data-elapsed>${esc(text)}</span>`;
  }

  function page(v, r) {
    if (!r.page) return '<span class="oga-muted">—</span>';
    const tip = r.page_title && r.page_title !== r.page ? r.page_title : r.page;
    return `<span class="oga-recent-cell"><a class="oga-recent-text oga-online-page" href="${esc(r.page_url)}" target="_blank" rel="noopener"`
      + ` data-og-tooltip="${esc(tip)}">${esc(r.page)}</a></span>`;
  }

  function mount(i, box) {
    inst = i;
    return {
      load: () => Promise.resolve(),
      refresh() {
        if (box.isConnected) OG.table.reload(TABLE, { quiet: true, keepPage: true });
      },
    };
  }

  return { load, page, duration, mount };
})();
