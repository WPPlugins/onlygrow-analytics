window.ogAnalyticsExport = {
  mount(inst, el) {
    const box = el.querySelector('[data-oga-export-filters]');
    if (!box || box._ogaReady || !window.ogAnalyticsReportFilters) return;
    box._ogaReady = window.ogAnalyticsReportFilters.mount(inst, box, { report: 'export', onChange: (q) => { box._ogaQuery = q; } })
      .then((f) => { box._ogaQuery = f.query(); return f; })
      .catch((e) => { console.error('[OG Analytics] export filters', e); return null; });
  },

  async download(inst, form) {
    const tr = key => inst.t('{{analytics.tools.export.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    const v = OG.form.collect(form);
    const range = (OG.dateRange && OG.dateRange.value(form.querySelector('#oga-export-range'))) || {};
    const box = form.querySelector('[data-oga-export-filters]');
    if (box && box._ogaReady) await box._ogaReady;
    if (btn) btn.disabled = true;
    try {
      const res = await window.ogAnalyticsApi.get(inst, 'tools/export?set=' + encodeURIComponent(v.set || 'daily')
        + '&from=' + encodeURIComponent(range.from || '') + '&to=' + encodeURIComponent(range.to || '') + ((box && box._ogaQuery) || ''));
      if (!res || !res.rows) { OG.toast.warning(tr('empty')); return; }
      const url = URL.createObjectURL(new Blob([res.csv], { type: 'text/csv;charset=utf-8' }));
      const a = Object.assign(document.createElement('a'), { href: url, download: res.filename });
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      OG.toast.success(tr('done').replace('%s', res.rows));
    } catch (e) {
      OG.toast.error(tr('error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};

Object.assign(window.ogAnalyticsExport, {
  async exportSettings(inst) {
    const tr = key => inst.t('{{analytics.tools.settings.' + key + '}}');
    try {
      const res = await window.ogAnalyticsApi.get(inst, 'settings/export');
      const d = new Date();
      const day = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
      const name = 'og-analytics-settings-' + location.host.replace(/[^\w.-]+/g, '-') + '-' + day + '.json';
      const url = URL.createObjectURL(new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' }));
      const a = Object.assign(document.createElement('a'), { href: url, download: name });
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      OG.toast.success(tr('exported'));
    } catch (e) {
      OG.toast.error(tr('error'));
    }
  },

  async importSettings(inst, form) {
    const tr = key => inst.t('{{analytics.tools.settings.' + key + '}}');
    const input = form.querySelector('[data-oga-settings-file]');
    const file = input && input.files && input.files[0];
    if (!file) { OG.toast.warning(tr('pick')); return; }
    let json = null;
    try { json = JSON.parse(await file.text()); } catch (e) {  }
    if (!json || json.plugin !== 'onlygrow-analytics' || json.type !== 'settings') { OG.toast.error(tr('invalid')); return; }
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      await window.ogAnalyticsApi.post(inst, 'settings/import', { file: json });
      OG.toast.success(tr('done'));
      setTimeout(() => location.reload(), 1200);
    } catch (e) {
      OG.toast.error(e && e.status === 422 ? tr('invalid') : tr('error'));
      if (btn) btn.disabled = false;
    }
  },
});
