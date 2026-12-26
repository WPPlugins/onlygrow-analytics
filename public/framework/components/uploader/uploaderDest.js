OG.uploader.dest = {

  render(up) {
    if (!up.cfg.askDestination) return null;

    const t   = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const bar = document.createElement('div');
    bar.className = 'og-up-dest';
    bar.innerHTML =
      `<span>${t('dest.what')}</span>`
    + `<button type="button" class="og-up-pill" data-pill="context">`
    +   `<span class="og-up-pill-v"></span> <span class="og-up-caret">▾</span></button>`
    + `<span>${t('dest.where')}</span>`
    + `<button type="button" class="og-up-pill" data-pill="folder">${OG.uploader.ico('folder')}`
    +   `<span class="og-up-pill-v"></span> <span class="og-up-caret">▾</span></button>`
    + `<button type="button" class="og-up-more">${t('dest.adv')} ▾</button>`;

    bar.querySelectorAll('[data-pill]').forEach(btn => {
      btn.addEventListener('click', () => this.pop(up, bar, btn, btn.dataset.pill));
    });
    bar.querySelector('.og-up-more').addEventListener('click', () => {
      up.el.classList.toggle('is-adv');
      if (!up.el.querySelector('.og-up-adv')) up.el.insertBefore(this.advanced(up), up.zoneEl);
    });

    up.destBar = bar;
    this.sync(up);
    this.prefill(up);
    return bar;
  },

  prefill(up) {
    if (up.dest.context) return;
    OG.http.get(up.inst.apiUrl('media-contexts'),
      { headers: OG.auth.headers(up.inst), cache: 'uploader.contexts' })
      .then(data => {
        if (up.dest.context || !data.default) return;
        up.dest.context = data.default;
        this.sync(up);
      })
      .catch(() => {  });
  },

  sync(up) {
    if (!up.destBar) return;
    const t   = (k) => up.inst.t('{{core.uploader.' + k + '}}');
    const val = { folder: up.dest.folder || t('dest.root'), context: up.dest.context || t('dest.pick') };
    up.destBar.querySelectorAll('[data-pill]').forEach(btn => {
      btn.querySelector('.og-up-pill-v').textContent = val[btn.dataset.pill];
    });
  },

  advanced(up) {
    const t   = (k) => up.inst.t('{{core.uploader.' + k + '}}');
    const box = document.createElement('div');
    box.className = 'og-up-adv';
    box.innerHTML =
      `<label class="og-field"><span class="og-field-label">${t('dest.parent')}</span>`
    + `<input class="og-input" type="number" min="1" data-adv="parentId"`
    + ` value="${up.dest.parentId || ''}" placeholder="${t('dest.parent-ph')}"></label>`
    + `<label class="og-field"><span class="og-field-label">${t('dest.tags')}</span>`
    + `<input class="og-input" data-adv="tags" value="${up.dest.tags || ''}"></label>`;
    box.querySelectorAll('[data-adv]').forEach(inp => {
      inp.addEventListener('change', () => { up.dest[inp.dataset.adv] = inp.value.trim(); });
    });
    return box;
  },

  place(pop, btn) {
    const b = btn.getBoundingClientRect();
    const M = 8;
    const w = pop.offsetWidth, h = pop.offsetHeight;

    let left = Math.min(b.left, window.innerWidth - w - M);
    left = Math.max(M, left);

    let top = b.bottom + 4;
    if (top + h > window.innerHeight - M && b.top - h - 4 > M) top = b.top - h - 4;

    pop.style.left = Math.round(left) + 'px';
    pop.style.top  = Math.round(top) + 'px';
  },

  killPop(pop) {
    if (!pop) return;
    if (pop._place) {
      window.removeEventListener('scroll', pop._place, true);
      window.removeEventListener('resize', pop._place);
    }
    pop.remove();
  },

  async pop(up, bar, btn, kind) {
    const open = document.querySelector('.og-up-pop');
    if (open) { const same = open.dataset.kind === kind; this.killPop(open); if (same) return; }

    const pop = document.createElement('div');
    const root = (up.inst && up.inst.root) || document.querySelector('.og-instance');
    pop.className = 'og-instance og-up-pop';
    if (root) {
      if (root.dataset.theme) pop.dataset.theme = root.dataset.theme;
      if (root.dataset.mode)  pop.dataset.mode  = root.dataset.mode;
      if (root.dataset.ogSlug) pop.dataset.ogSlug = root.dataset.ogSlug;
    }
    pop.dataset.kind = kind;
    pop.innerHTML  = `<span class="og-up-pop-t">${up.inst.t('{{core.uploader.loading}}')}</span>`;
    document.body.appendChild(pop);

    const layer = btn.closest('.og-modal-layer');
    if (layer) {
      const z = parseInt(getComputedStyle(layer).zIndex, 10);
      if (!isNaN(z)) pop.style.zIndex = String(z + 1);
    }

    const place = () => this.place(pop, btn);
    place();
    pop._place = place;
    window.addEventListener('scroll', place, true);
    window.addEventListener('resize', place);

    setTimeout(() => {
      const away = (e) => {
        const path = e.composedPath ? e.composedPath() : [];
        if (path.includes(pop) || path.includes(btn) || pop.contains(e.target) || btn.contains(e.target)) return;
        if (path.some(n => n && n.classList && n.classList.contains('og-modal-layer')
              && (pop.compareDocumentPosition(n) & Node.DOCUMENT_POSITION_FOLLOWING))) return;
        this.killPop(pop);
        document.removeEventListener('click', away);
      };
      document.addEventListener('click', away);
    }, 0);

    try {
      pop.innerHTML = '';
      pop.appendChild(kind === 'folder'
        ? await OG.uploader.folders.build(up, pop)
        : await this.contextBox(up, pop));
    } catch (e) {
      pop.innerHTML = `<span class="og-up-pop-t">${up.inst.t('{{core.uploader.err.catalog}}')}</span>`;
    }
    place();
  },

  async contextBox(up, pop) {
    const t    = (k) => up.inst.t('{{core.uploader.' + k + '}}');
    const data = await OG.http.get(up.inst.apiUrl('media-contexts'),
      { headers: OG.auth.headers(up.inst), cache: 'uploader.contexts' });

    const box = document.createElement('div');
    const cur = up.dest.context || data.default || '';
    box.innerHTML =
      `<span class="og-up-pop-t">${t('dest.context-hint')}</span>`
    + `<select class="og-select">`
    + Object.entries(data.contexts || {}).map(([k, v]) =>
        `<option value="${k}" title="${(v.about || '').replace(/"/g, '&quot;')}"`
      + `${k === cur ? ' selected' : ''}>${k}</option>`).join('')
    + `</select>`;

    const sel = box.querySelector('select');
    up.dest.context = sel.value;
    this.sync(up);
    sel.addEventListener('change', () => { up.dest.context = sel.value; this.sync(up); OG.uploader.dest.killPop(pop); });
    return box;
  },

  missing(up) {
    if (!up.dest.context) return '{{core.uploader.err.no-context}}';
    if (!up.dest.folderSet && up.cfg.askDestination) return '{{core.uploader.err.no-folder}}';
    return null;
  }
};
