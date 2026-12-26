window.ogAnalyticsTrack = {
  async load(inst) {
    const data = await window.ogAnalyticsApi.get(inst, 'settings/track');
    window.ogAnalyticsTrack.endpoint(inst, data.endpoint);
    window.ogAnalyticsTrack.recognition(inst, data.visitor_mode);
    return data;
  },

  endpoint(inst, url, tries = 0) {
    const el = document.querySelector('[data-oga-track-endpoint]');
    if (!el) {
      if (tries < 20) setTimeout(() => window.ogAnalyticsTrack.endpoint(inst, url, tries + 1), 50);
      return;
    }
    el.textContent = url || '—';
  },

  recognition(inst, mode, tries = 0) {
    const el  = document.querySelector('[data-oga-recog-hint]');
    const sel = document.querySelector('select[name="visitor_mode"]');
    if (!el || !sel) {
      if (tries < 20) setTimeout(() => window.ogAnalyticsTrack.recognition(inst, mode, tries + 1), 50);
      return;
    }
    const t     = key => inst.t('{{analytics.settings.track.' + key + '}}');
    const paint = value => {
      el.textContent = t('recog_' + value + '_desc') + (value === 'storage' ? '' : ' ' + t('recog_still_storage'));
    };
    if (!sel.dataset.ogaRecog) {
      sel.dataset.ogaRecog = '1';
      sel.addEventListener('change', () => paint(sel.value));
    }
    paint(mode || sel.value || 'storage');
  },

  async save(inst, form) {
    const t = key => inst.t('{{analytics.settings.track.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      const data  = OG.form.collect(form);
      const saved = await window.ogAnalyticsApi.post(inst, 'settings/track', { ghost_mode: !!data.ghost_mode, visitor_mode: data.visitor_mode, tracking_paused: !!data.tracking_paused });
      window.ogAnalyticsTrack.endpoint(inst, saved.endpoint);
      OG.toast.success(t('saved'));
    } catch (err) {
      OG.toast.error(t('save_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};
