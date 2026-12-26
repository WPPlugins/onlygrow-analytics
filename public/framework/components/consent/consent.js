OG.consent = {
  granted(inst) { return !!(inst && inst.config.consent && inst.config.consent.state === 'yes'); },

  save(inst, state, where) {
    inst.config.consent = { state };
    document.dispatchEvent(new CustomEvent('og:consent', { detail: { state } }));
    return OG.http.post(inst.apiUrl('_og/consent'), { body: { state, where: where || 'screen' }, headers: OG.auth.headers(inst) });
  },

  build(node, inst) {
    const wrap = document.createElement('div');
    if (this.granted(inst)) return wrap;
    const wp = document.body.classList.contains('wp-admin');
    const t = k => inst.t('{{core.wizard.consent.' + k + '}}', { plugin: inst.config.title || '' });
    wrap.className = 'og-consent';
    OG.core.render.ident(wrap, 'og-consent', node.id || node.where);
    const h = document.createElement('h3');
    h.className = 'og-consent-title';
    h.textContent = t('title');
    const p = document.createElement('p');
    p.className = 'og-consent-text';
    p.textContent = t('text');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = wp ? 'button button-primary og-consent-yes og-consent-focus' : 'og-btn og-btn-primary og-consent-yes og-consent-focus';
    btn.textContent = t('yes');
    btn.addEventListener('click', () => {
      btn.disabled = true;
      this.save(inst, 'yes', node.where).then(() => {
        wrap.classList.add('is-done');
        wrap.replaceChildren(Object.assign(document.createElement('p'), { className: 'og-consent-thanks', textContent: t('thanks') }));
      }, (e) => {
        console.warn('[OG] consent', e);
        inst.config.consent = null;
        btn.disabled = false;
        if (OG.toast) OG.toast.error(t('error'));
      });
    });
    const more = document.createElement('details');
    more.className = 'og-consent-more';
    more.append(Object.assign(document.createElement('summary'), { textContent: t('more') }));
    const [intro, ...items] = t('details').split('\n').filter(Boolean);
    const ul = document.createElement('ul');
    items.forEach(x => ul.append(Object.assign(document.createElement('li'), { textContent: x })));
    more.append(Object.assign(document.createElement('p'), { textContent: intro || '' }), ul);
    const ben = document.createElement('div');
    ben.className = 'og-consent-benefits';
    ben.append(Object.assign(document.createElement('strong'), { textContent: t('benefits_title') }));
    const bl = document.createElement('ul');
    t('benefits').split('\n').filter(Boolean).forEach(x => bl.append(Object.assign(document.createElement('li'), { textContent: x })));
    ben.append(bl);
    wrap.append(h, p, more, ben, btn);
    return wrap;
  },
};

OG.core.render.register('consent', (node, el, inst) => {
  el.appendChild(OG.consent.build(node, inst));
});
