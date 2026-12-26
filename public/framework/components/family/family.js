OG.family = {
  build(node, inst) {
    const wrap = document.createElement('div');
    wrap.className = 'og-family';
    OG.core.render.ident(wrap, 'og-family', node.id);
    const granted = () => !!(inst.config.consent && inst.config.consent.state === 'yes');
    if (granted()) {
      this.load(inst, wrap);
    } else {
      const onYes = (e) => {
        if (!e.detail || e.detail.state !== 'yes') return;
        document.removeEventListener('og:consent', onYes);
        setTimeout(() => this.load(inst, wrap), 1200);
      };
      document.addEventListener('og:consent', onYes);
    }
    return wrap;
  },

  async load(inst, wrap) {
    const t = k => inst.t('{{core.family.' + k + '}}');
    wrap.innerHTML = `<p class="og-family-msg">${this.esc(t('loading'))}</p>`;
    let data = null;
    try {
      data = await OG.http.get(inst.apiUrl('_og/family'), { headers: OG.auth.headers(inst) });
    } catch (e) {
      wrap.innerHTML = `<p class="og-family-msg">${this.esc(t('error'))}</p>`;
      return;
    }
    const list = [].concat((data && data.plugins) || []).filter(p => p && p.slug && p.slug !== data.current);
    if (!list.length) {
      wrap.innerHTML = `<p class="og-family-msg">${this.esc(t('empty'))}</p>`;
      return;
    }
    wrap.innerHTML = `<div class="og-family-grid">${list.map((p, i) => this.card(inst, p, i)).join('')}</div>`;
  },

  card(inst, p, i) {
    const esc = s => this.esc(s);
    const t = k => inst.t('{{core.family.' + k + '}}');
    const lang = inst.lang === 'es' ? 'es' : 'en';
    const pick = v => (v && typeof v === 'object' ? (v[lang] || v.en || '') : (v || ''));
    const color = c => (/^#[0-9a-f]{3,8}$/i.test(String(c || '')) ? c : '#3858e9');
    const full = (p.prefix || 'OG') + ' ' + (p.name || '');
    const tags = [].concat(pick(p.tags) || []);
    if (p.active) tags.unshift(t('active'));
    else if (p.installed) tags.unshift(t('installed'));
    const slug = encodeURIComponent(p.slug);
    const cta = p.active
      ? { href: 'admin.php?page=' + slug, label: t('open').replace('{plugin}', full) }
      : p.installed
        ? { href: 'plugins.php?plugin_status=inactive', label: t('activate').replace('{plugin}', full) }
        : { href: 'plugin-install.php?s=' + slug + '&tab=search&type=term', label: t('install').replace('{plugin}', full) };
    return `<article class="og-family-card" style="--og-family-accent:${color(p.accent)};--og-family-accent-text:${color(p.accent_text || p.accent)}">
      <header class="og-family-top"><span class="og-family-num">${String(i + 1).padStart(2, '0')}</span><span class="og-family-cat">${esc(pick(p.category))}</span></header>
      <div class="og-family-banner">${p.banner ? `<img src="${esc(p.banner)}" alt="" loading="lazy">` : ''}</div>
      <div class="og-family-body">
        ${p.icon ? `<img class="og-family-icon" src="${esc(p.icon)}" alt="" loading="lazy">` : ''}
        <h3 class="og-family-name">${esc(p.prefix || 'OG')}<span>${esc(p.name || '')}</span></h3>
        <p class="og-family-desc">${esc(pick(p.description))}</p>
        <ul class="og-family-tags">${tags.map((x, n) => `<li${n === 0 && (p.active || p.installed) ? ' class="is-on"' : ''}>${esc(x)}</li>`).join('')}</ul>
        <a class="og-family-cta" href="${esc(cta.href)}">${esc(cta.label)} <span aria-hidden="true">↗</span></a>
      </div>
    </article>`;
  },

  esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  },
};

OG.core.render.register('family', (node, el, inst) => {
  el.appendChild(OG.family.build(node, inst));
});
