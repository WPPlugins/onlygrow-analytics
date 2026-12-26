window.ogAnalyticsNotices = {
  ID: 'analytics-geo',
  _polling: false,

  async geoDownload(inst, h) {
    const self = window.ogAnalyticsNotices;
    h.update({ notice: 'info', loading: true, text: '{{analytics.notices.geo_downloading}}', buttons: [] });
    try {
      await ogAnalyticsApi.post(inst, 'settings/geo/download', {});
    } catch (e) {
      return self._failed(inst, h);
    }
    self._kick(inst);
    self._poll(inst);
  },

  _kick(inst) {
    if (!inst.config.ajaxUrl) return;
    fetch(inst.config.ajaxUrl, {
      method: 'POST', keepalive: true, credentials: 'same-origin',
      body: new URLSearchParams({ action: 'onlygrow_analytics_process' }),
    }).catch(() => {});
  },

  _poll(inst) {
    const self = window.ogAnalyticsNotices;
    if (self._polling) return;
    self._polling = true;
    let n = 0;
    const tick = async () => {
      n++;
      let s = null;
      try { s = await ogAnalyticsApi.get(inst, 'settings/geo'); } catch (e) {  }
      const h = OG.notice.get(self.ID, inst.el);
      if (s && (s.state === 'ok' || s.state === 'failed')) {
        self._polling = false;
        inst.config.notices = [].concat(inst.config.notices || []).filter(x => x.id !== self.ID);
        if (!h) return;
        return s.state === 'ok'
          ? h.update({ notice: 'success', loading: false, buttons: [], dismissible: true, text: '{{analytics.notices.geo_ready}}' })
          : self._failed(inst, h);
      }
      if (s && s.state === 'queued' && n % 5 === 0) self._kick(inst);
      if (n >= 300) { self._polling = false; return; }
      setTimeout(tick, 3000);
    };
    setTimeout(tick, 3000);
  },

  async geoFromHere(inst, btn) {
    const self = window.ogAnalyticsNotices;
    const n = [].concat(inst.config.notices || []).find(x => x && x.id === self.ID);
    if (n) n.loading = true;
    btn.disabled = true;
    btn.closest('p').outerHTML = `<p class="oga-list-empty">${inst.t('{{analytics.geo.empty_downloading}}').replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]))}</p>`;
    const h = OG.notice.get(self.ID, inst.el);
    if (h) return self.geoDownload(inst, h);
    try { await ogAnalyticsApi.post(inst, 'settings/geo/download', {}); } catch (e) { if (n) n.loading = false; return; }
    self._kick(inst);
    self._poll(inst);
  },

  _failed(inst, h) {
    h.update({ notice: 'error', loading: false, text: '{{analytics.notices.geo_failed}}',
      buttons: [{ label: '{{analytics.notices.geo_retry}}', primary: true, onClick: 'ogAnalyticsNotices.geoDownload' }] });
  },
};

OG.hooks.on('layout:content_top', (nodes, ctx) => {
  if (ctx && ctx.inst && nodes.some(n => n && n.id === window.ogAnalyticsNotices.ID && n.loading)) {
    setTimeout(() => window.ogAnalyticsNotices._poll(ctx.inst), 0);
  }
  return nodes;
}, 99);

document.addEventListener('click', (e) => {
  const btn = e.target.closest && e.target.closest('[data-oga-geo-download]');
  if (!btn) return;
  const inst = Object.values(OG.instances || {}).find(i => i && i.el && i.el.contains(btn));
  if (inst) window.ogAnalyticsNotices.geoFromHere(inst, btn);
});
