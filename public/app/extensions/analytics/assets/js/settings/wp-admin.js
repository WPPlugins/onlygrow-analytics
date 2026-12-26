window.ogAnalyticsWpAdmin = {
  async load(inst) {
    return window.ogAnalyticsApi.get(inst, 'settings/admin');
  },

  async save(inst, form) {
    const t = key => inst.t('{{analytics.settings.wp_admin.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      const data = OG.form.collect(form);
      await window.ogAnalyticsApi.post(inst, 'settings/admin', {
        ...data,
        views_column:       data.views_column || {},
        views_column_label: data.views_column_label,
        views_column_text:  data.views_column_text || '',
        editor_panel:       !!data.editor_panel,
        dashboard_widget:   !!data.dashboard_widget,
        admin_bar_views:    !!data.admin_bar_views,
      });
      OG.toast.success(t('saved'));
    } catch (err) {
      OG.toast.error(t('save_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};
