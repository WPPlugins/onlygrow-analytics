window.ogAnalyticsCards = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function create(cfg) {
    async function fill(inst, el, period, live) {
      const seq = (el._ogaSeq || 0) + 1;
      el._ogaSeq = seq;
      if (!live) el.classList.add('is-loading');
      let data = null;
      let err = null;
      try { data = await window.ogAnalyticsApi.get(inst, cfg.endpoint + '&period=' + encodeURIComponent(period)); } catch (e) { err = e; }
      if (seq !== el._ogaSeq || !el.isConnected) return;
      el.classList.remove('is-loading');
      if (!data || !Array.isArray(data.rows)) {
        el.innerHTML = `<p class="oga-dev-empty">${esc(OG.http.message(err, inst.t('{{analytics.devices.error}}')))}</p>`;
        return;
      }
      paint(inst, el, data);
    }

    function paint(inst, el, data) {
      const rows = data.rows.filter(r => r.n > 0);
      if (!rows.length) {
        el.innerHTML = `<p class="oga-dev-empty">${esc(inst.t('{{analytics.reports.devices.empty}}'))}</p>`;
        return;
      }
      const total = data.total || rows.reduce((a, r) => a + r.n, 0);
      const int = window.ogAnalyticsFormat.number(inst);
      const pct = window.ogAnalyticsFormat.number(inst, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
      const chosen = window.ogAnalyticsReportFilters ? window.ogAnalyticsReportFilters.selected(el.closest('.og-view'), cfg.filter) : [];
      const hint = inst.t('{{analytics.' + cfg.hint + '}}');
      if (el.querySelector('.oga-dev-empty')) el.innerHTML = '';
      const seen = new Set();
      rows.forEach((r, i) => {
        const t = cfg.item(inst, r);
        const share = total ? r.n / total * 100 : 0;
        let card = el.querySelector(`.oga-dev-card[data-key="${CSS.escape(r.key)}"]`);
        if (!card) {
          card = document.createElement('button');
          card.type = 'button';
          card.className = 'oga-dev-card';
          card.dataset.key = r.key;
          card.title = hint;
          card.innerHTML = `<span class="oga-dev-head"><span class="oga-dev-ico">${t.icon}</span><span class="oga-dev-name">${esc(t.label)}</span></span>`
            + '<span class="oga-dev-n"></span><span class="oga-dev-pct"></span><span class="oga-dev-bar"><i></i></span>';
          card.addEventListener('click', () => window.ogAnalyticsReportFilters.toggle(card.closest('.og-view'), cfg.filter, r.key));
        }
        card.querySelector('.oga-dev-n').textContent = int.format(r.n);
        card.querySelector('.oga-dev-pct').textContent = pct.format(share) + ' %';
        card.querySelector('.oga-dev-bar i').style.width = share.toFixed(1) + '%';
        card.setAttribute('aria-pressed', chosen.includes(r.key) ? 'true' : 'false');
        if (el.children[i] !== card) el.insertBefore(card, el.children[i] || null);
        seen.add(card);
      });
      [...el.querySelectorAll('.oga-dev-card')].forEach((c) => { if (!seen.has(c)) c.remove(); });
    }

    function stage(inst, box) {
      const el = box.querySelector('[data-oga-scene]');
      if (!el) return null;
      let period = null;
      return {
        load(next) { period = next; return fill(inst, el, next); },
        refresh() { if (period && el.isConnected) return fill(inst, el, period, true); },
      };
    }

    return { stage };
  }

  return { create };
})();

window.ogAnalyticsDeviceCards = window.ogAnalyticsCards.create({
  endpoint: 'stats/devices?list=devices&limit=50', filter: 'device', hint: 'reports.devices.filter_hint',
  item: (inst, r) => (r.key === 'Unknown' ? { label: inst.t('{{analytics.devices.unknown}}'), icon: window.ogAnalyticsDevices.type(inst, 'Unknown').icon }
    : window.ogAnalyticsDevices.type(inst, r.key)),
});

window.ogAnalyticsChannelCards = (() => {
  const ICON = { direct: 'mouse-pointer', organic_search: 'search', paid_search: 'target', paid_ai: 'cpu', ai_assistants: 'bot', organic_social: 'users',
    paid_social: 'megaphone', email: 'mail', affiliates: 'tag', paid_other: 'bolt', referral: 'link', unassigned: 'help-circle' };
  return window.ogAnalyticsCards.create({
    endpoint: 'stats/sources?list=channels&limit=50', filter: 'channel', hint: 'reports.sources.filter_hint',
    item: (inst, r) => ({ label: inst.t('{{analytics.sources.ch_' + r.key + '}}'),
      icon: window.OG && OG.icons ? OG.icons.get(ICON[r.key] || 'link') : '' }),
  });
})();

window.ogAnalyticsContentCards = (() => {
  const ICON = { post: 'file-text', page: 'layers', product: 'tag', attachment: 'image' };
  return window.ogAnalyticsCards.create({
    endpoint: 'stats/content?list=types&limit=50', filter: 'page_type', hint: 'reports.content.filter_hint',
    item: (inst, r) => ({ label: r.name, icon: window.OG && OG.icons ? OG.icons.get(ICON[r.key] || 'file-text') : '' }),
  });
})();
