window.ogAnalyticsDesign = {
  load(inst) {
    return { ...(inst.config.ui || {}) };
  },

  async save(inst, form) {
    const t = key => inst.t('{{analytics.settings.design.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      inst.config.ui = await window.ogAnalyticsApi.post(inst, 'settings/ui', OG.form.collect(form));
      if (window.OG && OG.hooks) OG.hooks.apply('analytics:design_saved', inst.config.ui, { inst });
      OG.toast.success(t('saved'));
    } catch (err) {
      OG.toast.error(t('save_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};
