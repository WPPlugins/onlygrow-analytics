window.ogAnalyticsTracking = {
  myIp: '',

  async load(inst) {
    const data = await window.ogAnalyticsApi.get(inst, 'settings/tracking');
    window.ogAnalyticsTracking.myIp = data.my_ip || '';
    window.ogAnalyticsTracking.paintMyIp(inst, data.exclude_ips || []);
    window.ogAnalyticsTracking.bindMode();
    if (data.exclude_ips_input === 'list') window.ogAnalyticsTracking.openFace('list');
    return data;
  },

  ips(form, face) {
    face = face || (form.querySelector('[name="exclude_ips_input"]') || {}).value || 'rows';
    if (face === 'list') {
      const area = form.querySelector('[name="exclude_ips_list"]');
      return String(area ? area.value : '').split(/[\s,]+/).filter(Boolean);
    }
    return [...form.querySelectorAll('.og-repeater-items[data-name="exclude_ips"] input')]
      .map(i => i.value.trim()).filter(Boolean);
  },

  fillIps(form, ips) {
    const list = form.querySelector('.og-repeater-items[data-name="exclude_ips"]');
    if (list && typeof list._ogFill === 'function') list._ogFill(ips.map(ip => ({ ip })));
    const area = form.querySelector('[name="exclude_ips_list"]');
    if (area) area.value = ips.join('\n');
  },

  bindMode() {
    if (window.ogAnalyticsTracking._modeBound) return;
    window.ogAnalyticsTracking._modeBound = true;
    document.addEventListener('og:tabs:show', (e) => {
      const root = e.target && e.target.closest && e.target.closest('.og-tabs');
      if (!root || !root.classList.contains('og-tabs--oga-ips-tabs')) return;
      const form = root.closest('form');
      const face = e.detail && e.detail.id === 'list' ? 'list' : 'rows';
      const input = form && form.querySelector('[name="exclude_ips_input"]');
      if (!form || !input) return;
      const before = input.value === 'list' ? 'list' : 'rows';
      const other  = face === 'list' ? 'rows' : 'list';
      const from   = before !== face ? before : (e.detail && e.detail.first ? other : '');
      const exists = from === 'list' ? form.querySelector('[name="exclude_ips_list"]') : form.querySelector('.og-repeater-items[data-name="exclude_ips"]');
      if (from && exists) window.ogAnalyticsTracking.fillIps(form, window.ogAnalyticsTracking.ips(form, from));
      input.value = face;
    });
  },

  openFace(face, tries = 0) {
    const btn = document.querySelector('.og-tabs--oga-ips-tabs .og-tab-btn[data-tab="' + face + '"]');
    if (!btn) { if (tries < 20) setTimeout(() => window.ogAnalyticsTracking.openFace(face, tries + 1), 50); return; }
    if (!btn.classList.contains('is-active')) btn.click();
  },

  paintMyIp(inst, rows, tries = 0) {
    const el = document.querySelector('[data-oga-myip]');
    if (!el) {
      if (tries < 20) setTimeout(() => window.ogAnalyticsTracking.paintMyIp(inst, rows, tries + 1), 50);
      return;
    }
    const t = key => inst.t('{{analytics.settings.tracking.' + key + '}}');
    const ip = window.ogAnalyticsTracking.myIp;
    const listed = rows.some(r => (typeof r === 'string' ? r : r.ip || '').toLowerCase() === ip.toLowerCase());
    el.textContent = (listed ? t('my_ip_ignored') : t('my_ip_counted')).replace('%s', ip || '?');
    el.classList.toggle('is-ignored', listed);
  },

  ignoreMyIp(inst, btn) {
    const form = btn.closest('form');
    const ip = window.ogAnalyticsTracking.myIp;
    if (!form || !ip) return;
    const ips = window.ogAnalyticsTracking.ips(form);
    if (!ips.some(x => x.toLowerCase() === ip.toLowerCase())) ips.push(ip);
    window.ogAnalyticsTracking.fillIps(form, ips);
    window.ogAnalyticsTracking.paintMyIp(inst, ips);
  },

  async save(inst, form) {
    const t = key => inst.t('{{analytics.settings.tracking.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      const data = OG.form.collect(form);
      const saved = await window.ogAnalyticsApi.post(inst, 'settings/tracking', {
        ...data,
        exclude_post_types: data.exclude_post_types || {},
        exclude_ips_input: data.exclude_ips_input === 'list' ? 'list' : 'rows',
        exclude_ips:       (data.exclude_ips || []).filter(r => r && r.ip),
        exclude_ips_list:  data.exclude_ips_list || '',
        exclude_rules:     data.exclude_rules || '',
        block_referrer_spam: !!data.block_referrer_spam,
        exclude_flagged:     !!data.exclude_flagged,
        bot_view_threshold:  data.bot_view_threshold === '' || data.bot_view_threshold == null ? 300 : parseInt(data.bot_view_threshold, 10) || 0,
      });
      window.ogAnalyticsTracking.fillIps(form, (saved.exclude_ips || []).map(r => r.ip));
      const rules = form.querySelector('[name="exclude_rules"]');
      if (rules) rules.value = saved.exclude_rules || '';
      window.ogAnalyticsTracking.paintMyIp(inst, saved.exclude_ips || []);
      if (saved.dropped && saved.dropped.length) OG.toast.warning(t('dropped').replace('%s', saved.dropped.join(', ')));
      else OG.toast.success(t('saved'));
    } catch (err) {
      OG.toast.error(t('save_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};
