window.ogAnalyticsDefaults = {
  async restore(inst, form) {
    const t = key => inst.t('{{analytics.tools.defaults.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    const input = form.querySelector('[name="defaults_confirm"]');
    if (btn) btn.disabled = true;
    try {
      await window.ogAnalyticsApi.post(inst, 'tools/restore-defaults', { defaults_confirm: input ? input.value : '' });
      OG.toast.success(t('done'));
      setTimeout(() => location.reload(), 900);
    } catch (err) {
      OG.toast.error(t('error'));
      if (btn) btn.disabled = false;
    }
  },
};
