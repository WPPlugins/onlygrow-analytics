OG.picker = OG.picker || {};

OG.picker.source = {
  cfg(node) {
    const s = typeof node.source === 'string' ? { url: node.source } : (node.source || {});
    return {
      url: String(s.url || ''), limit: s.limit || 50, query: s.query || 'q', ids: s.ids || 'ids',
      value: s.value || 'value', label: s.label || 'label', desc: s.desc || 'desc', image: s.image || 'image',
      debounce: s.debounce != null ? s.debounce : 250, minChars: s.minChars != null ? s.minChars : 1,
    };
  },

  async fetch(p, params) {
    const c = p.src;
    const qs = Object.entries(params).map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v)).join('&');
    const path = c.url + (c.url.includes('?') ? '&' : '?') + qs;
    const data = await OG.http.get(p.inst.apiUrl(path), { headers: OG.auth.headers(p.inst), cache: 'picker.' + path });
    const rows = Array.isArray(data) ? data : (data && typeof data === 'object' ? (Object.values(data).find(Array.isArray) || []) : []);
    return { rows, total: data && typeof data === 'object' && !Array.isArray(data) ? (data.total ?? null) : null };
  },

  merge(p, rows) {
    const c = p.src;
    let added = 0;
    for (const r of rows) {
      const it = typeof r === 'object' && r ? r : { [c.value]: r, [c.label]: r };
      const value = String(it[c.value] ?? '');
      if (value === '' || p.byValue.has(value)) continue;
      const item = { value, label: it[c.label] != null ? String(it[c.label]) : value, desc: it[c.desc] ? String(it[c.desc]) : '',
        image: it[c.image] || null, group: null, disabled: !!it.disabled };
      p.items.push(item);
      p.byValue.set(value, item);
      added++;
    }
    return added;
  },

  async initial(p) {
    if (p.srcLoaded || p.srcBusy) return;
    p.srcBusy = true; OG.picker.source.paint(p);
    try {
      const r = await OG.picker.source.fetch(p, { limit: p.src.limit });
      OG.picker.source.merge(p, r.rows);
      p.srcTotal = r.total;
      p.srcLoaded = true;
    } catch (e) { console.error('[OG] picker source', p.src.url, e); }
    p.srcBusy = false;
    OG.picker.source.paint(p);
    OG.picker.reveal(p);
  },

  search(p) {
    clearTimeout(p.srcTimer);
    const q = p.query.trim();
    if (q.length < p.src.minChars) { p.srcBusy = false; return; }
    p.srcBusy = true; OG.picker.source.paint(p);
    const seq = (p.srcSeq = (p.srcSeq || 0) + 1);
    p.srcTimer = setTimeout(async () => {
      try {
        const r = await OG.picker.source.fetch(p, { [p.src.query]: q, limit: p.src.limit });
        if (seq !== p.srcSeq) return;
        OG.picker.source.merge(p, r.rows);
      } catch (e) { console.error('[OG] picker source', p.src.url, e); }
      if (seq === p.srcSeq) { p.srcBusy = false; OG.picker.source.paint(p); }
    }, p.src.debounce);
  },

  async labels(p, values) {
    const missing = (values || []).map(String).filter(v => v !== '' && !p.byValue.has(v));
    if (!missing.length) return;
    try {
      const r = await OG.picker.source.fetch(p, { [p.src.ids]: missing.join(',') });
      if (OG.picker.source.merge(p, r.rows) && p._pendingValue) OG.picker._apply(p, p._pendingValue, false);
    } catch (e) { console.error('[OG] picker source ids', p.src.url, e); }
  },

  paint(p) {
    if (!p.open) return;
    p.active = Math.max(0, p.visibleItems().findIndex(i => !i.disabled));
    OG.picker._list(p);
  },
};
