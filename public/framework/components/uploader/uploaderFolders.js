OG.uploader.folders = {

  async build(up, pop) {
    const t   = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const cur = up.dest.folder || '';

    const box = document.createElement('div');
    box.className = 'og-up-fold';
    box.innerHTML =
      `<div class="og-up-nav">`
    +   `<button type="button" class="og-up-back" hidden>‹</button>`
    +   `<div class="og-up-crumbs"></div>`
    + `</div>`
    + `<input class="og-input og-up-find" placeholder="${t('dest.find')}">`
    + `<div class="og-up-opts"></div>`
    + `<button type="button" class="og-btn og-btn-primary og-btn-sm og-up-confirm"></button>`;

    const state = {
      up, pop, box,
      ctx:   up.dest.context || '',
      level: cur.indexOf('/') > 0 ? cur.slice(0, cur.lastIndexOf('/')) : '',
      sel:   cur,
      find:  box.querySelector('.og-up-find')
    };

    state.find.addEventListener('input', () => this.paint(state));
    state.find.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const q = state.find.value.trim();
      this.choose(state, q ? this.join(state.level, q) : state.level);
    });
    box.querySelector('.og-up-back').addEventListener('click', () => this.up(state));
    box.querySelector('.og-up-confirm').addEventListener('click', () => {
      const q = state.find.value.trim();
      this.choose(state, q ? this.join(state.level, q) : state.level);
    });

    await this.load(state);
    setTimeout(() => state.find.focus(), 0);
    return box;
  },

  join(level, name) {
    const n = String(name).replace(/^\/+|\/+$/g, '');
    return level ? (n ? level + '/' + n : level) : n;
  },

  choose(state, folder) {
    this.set(state, folder);
    OG.uploader.dest.killPop(state.pop);
  },

  set(state, folder) {
    const up = state.up;
    up.dest.folder    = String(folder || '').trim();
    up.dest.folderSet = true;
    state.sel         = up.dest.folder;
    OG.uploader.dest.sync(up);
  },

  enter(state, folder) {
    this.set(state, folder);
    this.go(state, folder, 'in');
    setTimeout(() => state.box.querySelector('.og-up-confirm')?.focus(), 0);
  },

  _new: {},

  remember(up, folder) {
    const ctx = up.dest.context || '_';
    (this._new[ctx] = this._new[ctx] || []).push(String(folder || '').trim());
  },

  forget(up, folder) {
    const ctx = up.dest.context || '_';
    const f   = String(folder || '').trim();
    this._new[ctx] = (this._new[ctx] || []).filter((x) => x !== f);
  },

  pending(up, level, folders) {
    const have  = new Set((folders || []).map(f => f.folder));
    const base  = level ? level + '/' : '';
    const seen  = new Set();

    return (this._new[up.dest.context || '_'] || []).filter((full) => {
      if (!full.startsWith(base)) return false;
      const rest = full.slice(base.length);
      if (!rest || rest.indexOf('/') >= 0) return false;
      if (have.has(full) || seen.has(full)) return false;
      seen.add(full);
      return true;
    }).map(full => ({ folder: full, name: full.slice(base.length), files: 0, isNew: true }));
  },

  up(state) {
    const l = state.level;
    this.go(state, l.indexOf('/') > 0 ? l.slice(0, l.lastIndexOf('/')) : '', 'out');
  },

  go(state, level, dir) {
    state.level = level;
    state.dir   = dir;
    state.find.value = '';
    this.load(state);
  },

  async load(state) {
    const { up, ctx, level, box } = state;
    const list = box.querySelector('.og-up-opts');
    list.innerHTML = `<span class="og-up-pop-t">${up.inst.t('{{core.uploader.loading}}')}</span>`;

    const qs = new URLSearchParams();
    if (level) qs.set('folder', level);
    if (ctx)   qs.set('context', ctx);

    try {
      const data = await OG.http.get(up.inst.apiUrl('media-folders' + (qs.toString() ? '?' + qs : '')), {
        headers: OG.auth.headers(up.inst),
        cache: 'uploader.folders.' + (ctx || '_') + '.' + (level || '_')
      });
      state.folders = data.folders || [];
      state.here    = data.files_here || 0;
    } catch (e) {
      state.folders = null;
    }
    this.paint(state);
  },

  paint(state) {
    const { up, box, level } = state;
    const t    = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const list = box.querySelector('.og-up-opts');
    const q    = state.find.value.trim().toLowerCase();

    this.crumbs(state);
    box.querySelector('.og-up-back').hidden = !level;
    box.querySelector('.og-up-confirm').textContent = q
      ? t('dest.create', { folder: this.join(level, state.find.value.trim()) })
      : t('dest.here', { folder: level || t('dest.root') });

    list.innerHTML = '';
    if (state.folders === null) {
      list.innerHTML = `<span class="og-up-pop-t">${t('err.catalog')}</span>`;
      return;
    }

    list.appendChild(OG.uploader.folderNew.row(state));

    const all  = OG.uploader.folders.pending(up, level, state.folders).concat(state.folders);
    const hits = all.filter(f => !q || f.name.toLowerCase().indexOf(q) >= 0);
    if (!hits.length) {
      list.insertAdjacentHTML('beforeend',
        `<span class="og-up-pop-t">${q ? t('dest.no-match') : t('dest.no-sub')}</span>`);
    }

    for (const f of hits) {
      const row = document.createElement('button');
      row.type = 'button';
      row.className = 'og-up-frow' + (f.folder === state.sel ? ' is-sel' : '') + (f.isNew ? ' is-new' : '');
      row.innerHTML = `<span class="og-up-fico">${OG.uploader.ico('folder')}</span>`
        + `<span class="og-up-opt-n"></span>`
        + `<span class="og-up-opt-c">${f.isNew ? '·' : f.files}</span>`
        + `<span class="og-up-into" aria-hidden="true">›</span>`;
      row.querySelector('.og-up-opt-n').textContent = f.name;
      row.title = f.isNew ? t('dest.new-lazy') : t('dest.enter', { folder: f.name });
      row.addEventListener('click', () => this.go(state, f.folder, 'in'));

      if (f.isNew) {
        const x = document.createElement('span');
        x.className = 'og-up-frow-x';
        x.setAttribute('role', 'button');
        x.title = t('dest.new-forget');
        x.textContent = '×';
        x.addEventListener('click', (e) => {
          e.stopPropagation();
          OG.uploader.folders.forget(up, f.folder);
          if (up.dest.folder === f.folder) this.set(state, state.level);
          this.paint(state);
        });
        row.appendChild(x);
      }

      list.appendChild(row);
    }

    if (state.dir) {
      list.classList.remove('is-in', 'is-out');
      void list.offsetWidth;
      list.classList.add(state.dir === 'out' ? 'is-out' : 'is-in');
      state.dir = null;
    }
  },

  crumbs(state) {
    const { up, box, level } = state;
    const el = box.querySelector('.og-up-crumbs');
    el.innerHTML = '';

    const seg = (path, label, last) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = label;
      b.disabled = last;
      if (!last) b.addEventListener('click', () => this.go(state, path, 'out'));
      el.appendChild(b);
      if (!last) el.insertAdjacentHTML('beforeend', '<span class="og-up-crumb-sep">›</span>');
    };

    const parts = level ? level.split('/') : [];
    seg('', state.ctx || up.inst.t('{{core.uploader.gal.root}}'), parts.length === 0);
    parts.forEach((p, i) => seg(parts.slice(0, i + 1).join('/'), p, i === parts.length - 1));
  }
};
