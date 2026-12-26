window.ogAnalyticsData = {
  async load(inst) {
    const data = await window.ogAnalyticsApi.get(inst, 'settings/data');
    window.ogAnalyticsData.myIp = data.my_ip || '';
    window.ogAnalyticsData.ready(!!data.delete_on_uninstall);
    return data;
  },

  async loadIp(inst) {
    try { window.ogAnalyticsData.myIp = (await window.ogAnalyticsApi.get(inst, 'settings/data')).my_ip || ''; } catch (e) {  }
  },

  ready(on, tries = 0) {
    const el = document.querySelector('[data-oga-uninstall-ready]');
    if (!el) {
      if (tries < 20) setTimeout(() => window.ogAnalyticsData.ready(on, tries + 1), 50);
      return;
    }
    el.hidden = !on;
    const holder = el.closest('.og-cond');
    if (holder) holder.style.display = on ? '' : 'none';
  },

  async save(inst, form) {
    const t = key => inst.t('{{analytics.settings.data.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    try {
      const data = OG.form.collect(form);
      const saved = await window.ogAnalyticsApi.post(inst, 'settings/data', {
        delete_on_uninstall: !!data.delete_on_uninstall,
        uninstall_confirm:   data.uninstall_confirm || '',
        anonymize_ip:        !!data.anonymize_ip,
      });
      window.ogAnalyticsData.ready(!!saved.delete_on_uninstall);
      const confirm = form.querySelector('[name="uninstall_confirm"]');
      if (confirm) {
        confirm.value = saved.uninstall_confirm || '';
        OG.form.validation.unmark(confirm);
      }
      OG.toast.success(t('saved'));
    } catch (err) {
      OG.toast.error(t('save_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },

  async reset(inst, form) {
    const t = key => inst.t('{{analytics.settings.data.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    const input = form.querySelector('[name="reset_confirm"]');
    if (btn) btn.disabled = true;
    try {
      await window.ogAnalyticsApi.post(inst, 'settings/reset', { reset_confirm: input ? input.value : '' });
      if (input) { input.value = ''; OG.form.validation.unmark(input); }
      OG.toast.success(t('reset_done'));
    } catch (err) {
      OG.toast.error(t(err && err.status === 409 ? 'reset_busy' : 'reset_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },

  myIp: '',
  pending: null,

  findMode(inst, form) {
    const t   = key => inst.t('{{analytics.settings.data.' + key + '}}');
    const btn = form.querySelector('[type="submit"]');
    window.ogAnalyticsData.pending = null;
    if (btn) { btn.textContent = t('erase_find'); btn.classList.replace('og-btn-danger', 'og-btn-primary'); }
  },

  async routeErase(inst, params) {
    const ips = decodeURIComponent((params && params.ips) || '').split(',').map(x => x.trim()).filter(Boolean);
    let box = null;
    for (let i = 0; i < 60 && !box; i++) {
      box = document.querySelector('form#oga-erase-ip [name="erase_ips"], [name="erase_ips"]');
      if (!box) await new Promise(r => setTimeout(r, 50));
    }
    if (box && ips.length) {
      box.value = ips.join('\n');
      window.ogAnalyticsData.findMode(inst, box.closest('form'));
      box.closest('form').scrollIntoView({ behavior: 'smooth', block: 'start' });
      const btn = box.closest('form').querySelector('[type="submit"]');
      if (btn) btn.focus({ preventScroll: true });
    }
    if (OG.core.router && OG.core.router.exitAction) OG.core.router.exitAction({ replace: true });
  },

  addMyIp(inst, btn) {
    const form = btn.closest('form');
    const box  = form && form.querySelector('[name="erase_ips"]');
    const ip   = window.ogAnalyticsData.myIp;
    if (!box || !ip) return;
    const list = box.value.split(/[\s,]+/).filter(Boolean);
    if (!list.some(x => x.toLowerCase() === ip.toLowerCase())) list.push(ip);
    box.value = list.join('\n');
    window.ogAnalyticsData.findMode(inst, form);
  },

  async erase(inst, form) {
    const t   = key => inst.t('{{analytics.settings.data.' + key + '}}');
    const fmt = (key, ...v) => v.reduce((s, x, i) => s.replace('%' + (i + 1) + '$s', x), t(key));
    const num = window.ogAnalyticsFormat.number(inst);
    const btn = form.querySelector('[type="submit"]');
    const box = form.querySelector('[name="erase_ips"]');
    const out = form.querySelector('[data-oga-erase-result]');
    const ips = box ? box.value.trim() : '';
    if (!box.dataset.ogaErase) {
      box.dataset.ogaErase = '1';
      box.addEventListener('input', () => window.ogAnalyticsData.findMode(inst, form));
    }
    if (!ips) { OG.toast.warning(t('erase_empty')); return; }
    const p     = window.ogAnalyticsData.pending;
    const erase = !!(p && p.ips === ips && p.visits > 0);
    const show  = (kind, text) => { out.className = 'og-alert og-alert-' + kind + ' oga-erase-result'; out.textContent = text; out.hidden = false; };
    if (btn) btn.disabled = true;
    try {
      const r = await window.ogAnalyticsApi.post(inst, 'settings/erase-ips', { ips, erase });
      if (r.dropped && r.dropped.length) OG.toast.warning(t('erase_dropped').replace('%s', r.dropped.join(', ')));
      if (erase) {
        show('success', fmt('erase_done', num.format(r.visits), num.format(r.views), num.format(r.days || 0)));
        box.value = '';
        window.ogAnalyticsData.findMode(inst, form);
      } else if (!r.visits) {
        show('info', t('erase_none'));
        window.ogAnalyticsData.findMode(inst, form);
      } else {
        show('warning', fmt(r.ips === 1 ? 'erase_found_one' : 'erase_found', num.format(r.visits), num.format(r.views), num.format(r.ips)));
        window.ogAnalyticsData.pending = { ips, visits: r.visits };
        if (btn) { btn.textContent = t('erase_button').replace('%s', num.format(r.visits)); btn.classList.replace('og-btn-primary', 'og-btn-danger'); }
      }
    } catch (err) {
      OG.toast.error(t(err && err.status === 409 ? 'erase_busy' : 'erase_error'));
    } finally {
      if (btn) btn.disabled = false;
    }
  },
};
