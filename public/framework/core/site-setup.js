OG.siteSetup = OG.siteSetup || {
  TYPES: [['agency', 'building'], ['store', 'tag'], ['local', 'map-pin'], ['digital', 'download'], ['company', 'globe'],
    ['blog', 'file-text'], ['restaurant', 'calendar'], ['personal', 'user'], ['nonprofit', 'users']],

  async open(inst) {
    if (!inst || !inst.el || inst.el.querySelector(':scope > .og-site-setup')) return;
    let chosen;
    const picked = new Promise(res => { chosen = res; });
    const t = k => inst.t('{{core.site.' + k + '}}');
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    try { await OG.core.loader.style(OG.base + 'core/site-setup.css', OG.version); } catch (e) {  }
    if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
    const icon = name => (OG.icons && OG.icons.get(name)) || '';
    const id = 'og-site-setup-' + (inst.slug || 'x');

    const box = document.createElement('div');
    box.className = 'og-site-setup';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-labelledby', id);
    box.innerHTML = `<div class="og-site-setup-box">
        <h2 id="${id}">${esc(t('title'))}</h2>
        <p class="og-site-setup-intro">${esc(t('intro'))}</p>
        <div class="og-site-setup-grid" role="radiogroup" aria-labelledby="${id}">${this.TYPES.map(([type, ico]) => `
          <button type="button" role="radio" aria-checked="false" class="og-site-type" data-type="${type}">
            <span class="og-site-type-ico">${icon(ico)}</span>
            <b>${esc(t('type_' + type))}</b>
            <small>${esc(t('type_' + type + '_desc'))}</small>
          </button>`).join('')}
        </div>
        <p class="og-site-setup-note">${esc(t('note'))}</p>
        <p class="og-site-setup-status" role="status" hidden></p>
      </div>`;
    inst.el.classList.add('og-has-site-setup');
    inst.el.appendChild(box);

    const status = box.querySelector('.og-site-setup-status');
    const cards = [...box.querySelectorAll('.og-site-type')];
    box.addEventListener('click', async (e) => {
      const card = e.target.closest('.og-site-type');
      if (!card || box.classList.contains('is-saving')) return;
      cards.forEach(c => c.setAttribute('aria-checked', c === card ? 'true' : 'false'));
      box.classList.add('is-saving');
      status.hidden = false;
      status.textContent = t('saving');
      try {
        const res = await OG.http.post(inst.apiUrl('_og/site'), {
          body: { type: card.dataset.type },
          headers: inst.config.wpNonce ? { 'X-WP-Nonce': inst.config.wpNonce } : {},
        });
        inst.config.site = (res && res.site) || { type: card.dataset.type };
        chosen();
        box.classList.add('is-done');
        setTimeout(() => { box.remove(); inst.el.classList.remove('og-has-site-setup'); }, 350);
      } catch (err) {
        box.classList.remove('is-saving');
        status.textContent = t('error');
      }
    });
    return picked;
  },
};
