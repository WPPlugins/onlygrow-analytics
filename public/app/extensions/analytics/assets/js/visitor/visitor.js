window.ogAnalyticsVisitorModal = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const svg = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const ICON = {
    view: svg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>'),
    dot:  svg('<circle cx="12" cy="12" r="4"/>'),
    conversion: svg('<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>'),
  };
  const CONNECTORS_URL = 'https://wordpress.org/plugins/onlygrow-connections/';

  const TYPES = {
    view: (it, ctx) => ({
      icon: ICON.view,
      html: `<a href="${esc(it.url)}" target="_blank" rel="noopener noreferrer">${esc(it.title || it.path)}</a>`
        + (it.status === 404 || it.status === 410 ? ` <span class="oga-visitor-404">${esc(ctx.t('not_found'))}</span>` : '')
        + `<span class="oga-visitor-path">${esc(it.path)}</span>`,
    }),
  };
  TYPES.conversion = (it, ctx) => {
    const word = w => (w ? `<i class="oga-visitor-word">${esc(ctx.t('w_' + w))}</i> ` : '');
    const detail = Array.isArray(it.parts) && it.parts.length
      ? it.parts.map(([w, v]) => word(w) + esc(v)).join(' · ')
      : esc(it.detail || '');
    return {
      icon: ICON.conversion,
      html: `<b>${esc(it.label)}</b> <span class="oga-visitor-conv">${esc(ctx.t('conversion'))}</span>`
        + (detail ? `<span class="oga-visitor-path">${detail}</span>` : ''),
    };
  };
  const type = (name, fn) => { if (name && typeof fn === 'function') TYPES[name] = fn; };

  async function mount(inst, body) {
    const box = (body && body.querySelector('[data-oga-visitor-body]')) || document.querySelector('[data-oga-visitor-body]');
    const req = window.ogAnalyticsVisitor && window.ogAnalyticsVisitor.take();
    if (!box || !req) return;
    const t = key => inst.t('{{analytics.visitor.' + key + '}}');
    const msg = key => { box.innerHTML = `<p class="oga-visitor-msg">${esc(t(key))}</p>`; };
    let d;
    try {
      d = await window.ogAnalyticsApi.get(inst, 'stats/visitor?session=' + req.session);
    } catch (e) {
      msg(e && e.status === 404 ? 'not_found_visit' : 'error');
      return;
    }
    if (!box.isConnected || !d || !d.visits) return;
    const R = window.ogAnalyticsVisitorsRecent;
    R.bind(inst);
    const num = window.ogAnalyticsFormat.number(inst);
    const ctx = { inst, t, esc };
    const cur = d.visits.find(v => v.id === d.current) || d.visits[0];
    const v = d.visitor;

    const row = (k, html) => `<tr><th>${esc(t(k))}</th><td>${html}</td></tr>`;
    const muted = s => `<span class="oga-muted">${esc(s)}</span>`;
    const where = R.csvPlace(null, cur);
    const ref = cur.referrer ? esc(cur.referrer) : muted('—');
    const overview = `<div class="oga-visitor-card"><h3>${esc(t('overview'))}</h3><table class="oga-visitor-kv"><tbody>`
      + row('visitor', `<code>${esc(v.hash)}</code>` + (v.user ? ` · ${esc(v.user)}` : ''))
      + row('first_seen', esc(R.when(v.first_seen)))
      + row('visits', num.format(v.visits))
      + row('views', num.format(v.views))
      + row('location', cur.cc ? R.place(null, cur) + (where && where !== cur.city ? `<div class="oga-muted">${esc(where)}</div>` : '') : muted('—'))
      + row('device', device(cur))
      + row('os', R.os(null, cur))
      + row('browser', R.browser(null, cur))
      + row('language', R.language(cur.language))
      + row('screen', R.screen(cur.screen))
      + row('source', R.source(null, cur))
      + row('referrer', ref)
      + row('entry', R.page(cur.entry))
      + row('exit', R.page(cur.exit))
      + '</tbody></table>'
      + (v.ips && v.ips.length ? `<div class="oga-visitor-erase"><button type="button" class="og-btn og-btn-outline og-btn-sm" data-oga-visitor-erase>`
        + `${esc(t('erase'))}</button>${v.anonymized ? `<p>${esc(t('erase_anon'))}</p>` : ''}</div>` : '')
      + '</div>';

    function device(r) {
      const ty = window.ogAnalyticsDevices.type(inst, r.type);
      return `<span class="oga-recent-cell">${ty.icon}<span>${esc([ty.label, r.brand].filter(Boolean).join(' · '))}</span></span>`;
    }
    const pages = n => esc(t(n === 1 ? 'pages_1' : 'pages_n').replace('%s', num.format(n)));

    const hhmm = at => String(at).split(' ')[1] || '';
    const item = it => {
      const paint = TYPES[it.type];
      const out = paint ? paint(it, ctx) : { icon: ICON.dot, html: esc(it.label || it.type) };
      return `<li class="oga-visitor-item is-${esc(it.type)}"><span class="oga-visitor-ico">${out.icon || ICON.dot}</span>`
        + `<time>${esc(hhmm(it.at))}</time><div class="oga-visitor-what">${out.html}</div></li>`;
    };
    const dur = x => x.bounce && (x.items || []).some(it => it.type === 'conversion')
      ? `<span class="oga-muted oga-visitor-bounce" data-og-tooltip="${esc(t('bounce_conv_tip'))}">${esc(t('bounce_conv'))}</span>`
      : R.duration(null, x);
    const visit = x => {
      const isCur = x.id === cur.id;
      return `<details class="oga-visitor-visit${isCur ? ' is-current' : ''}"${isCur ? ' open' : ''}>`
        + `<summary><span class="oga-visitor-when">${esc(R.when(x.at))}</span>${R.source(null, x)}`
        + `<span class="oga-visitor-meta">${pages(x.pages)} · ${dur(x)}</span>`
        + R.kind(null, x) + (isCur ? `<span class="oga-visitor-this">${esc(t('this_visit'))}</span>` : '') + '</summary>'
        + `<ol class="oga-visitor-items">${(x.items || []).map(item).join('') || `<li class="oga-muted">${esc(t('no_items'))}</li>`}</ol></details>`;
    };
    const journey = `<div class="oga-visitor-card oga-visitor-journey"><h3>${esc(t('journey'))}</h3>${d.visits.map(visit).join('')}`
      + (d.more > 0 ? `<p class="oga-visitor-more">${esc(t('more').replace('%s', num.format(d.visits.length)))}</p>` : '') + '</div>';

    const suggest = d.connectors === false
      ? `<div class="oga-visitor-suggest">${ICON.conversion}<span>${esc(t('suggest_connectors'))}</span>`
        + `<a class="og-btn og-btn-sm og-btn-outline" href="${CONNECTORS_URL}" target="_blank" rel="noopener">${esc(t('suggest_cta'))}</a></div>`
      : '';
    box.innerHTML = `${suggest}<div class="oga-visitor-grid">${overview}${journey}</div>`;
    const erase = box.querySelector('[data-oga-visitor-erase]');
    if (erase) erase.addEventListener('click', () => {
      OG.modal.closeAll();
      location.hash = '#/delete/erase/' + encodeURIComponent(v.ips.join(','));
    });
  }

  return { mount, type };
})();
