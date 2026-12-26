OG.uploader.gallery = {

  build(up, host) {
    const t   = (k) => up.inst.t('{{core.uploader.' + k + '}}');
    const box = document.createElement('div');
    box.className = 'og-up-gal';
    box.innerHTML =
      `<div class="og-up-crumbs"></div>`
    + `<input class="og-input" placeholder="${t('gal.search')}">`
    + `<div class="og-up-grid"></div>`
    + `<div class="og-up-gal-hint">${t('gal.' + up.cfg.pickOn + '.hint')}</div>`;
    host.appendChild(box);

    const state = { folder: up.dest.folder || '', search: '', el: box };
    up.gal = state;

    const search = box.querySelector('input');
    let timer = null;
    search.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => { state.search = search.value.trim(); this.load(up); }, 300);
    });

    this.load(up);
    return box;
  },

  async load(up) {
    const st   = up.gal;
    const grid = st.el.querySelector('.og-up-grid');
    grid.innerHTML = `<div class="og-up-empty">${up.inst.t('{{core.uploader.loading}}')}</div>`;
    this.crumbs(up);

    const h   = { headers: OG.auth.headers(up.inst) };
    const ctx = up.dest.context || '';
    const qs  = new URLSearchParams({ folder: st.folder, per_page: '60' });
    if (st.search) qs.set('search', st.search);
    if (ctx) qs.set('context', ctx);

    const fqs = new URLSearchParams();
    if (st.search)       fqs.set('search', st.search);
    else if (st.folder)  fqs.set('folder', st.folder);
    if (ctx)             fqs.set('context', ctx);

    try {
      const [files, folders] = await Promise.all([
        OG.http.get(up.inst.apiUrl('media?' + qs.toString()), h),
        OG.http.get(up.inst.apiUrl('media-folders' + (fqs.toString() ? '?' + fqs : '')), h)
      ]);
      const list = st.search
        ? (folders.folders || [])
        : OG.uploader.folders.pending(up, st.folder, folders.folders || []).concat(folders.folders || []);
      this.paint(up, grid, list, files.media || []);
    } catch (e) {
      grid.innerHTML = `<div class="og-up-empty">${up.inst.t('{{core.uploader.err.catalog}}')}</div>`;
    }
  },

  crumbs(up) {
    const st   = up.gal;
    const el   = st.el.querySelector('.og-up-crumbs');
    const root = up.inst.t('{{core.uploader.gal.root}}');
    el.innerHTML = '';

    const go = (folder, label, last) => {
      if (last) { el.insertAdjacentHTML('beforeend', `<span>${label}</span>`); return; }
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = label;
      b.addEventListener('click', () => { st.folder = folder; this.load(up); });
      el.appendChild(b);
      el.insertAdjacentHTML('beforeend', '<span>/</span>');
    };

    const parts = st.folder ? st.folder.split('/') : [];
    go('', root, parts.length === 0);
    parts.forEach((p, i) => go(parts.slice(0, i + 1).join('/'), p, i === parts.length - 1));
  },

  paint(up, grid, folders, files) {
    grid.innerHTML = '';
    if (!folders.length && !files.length) {
      grid.innerHTML = `<div class="og-up-empty">${up.inst.t('{{core.uploader.gal.empty}}')}</div>`;
      return;
    }

    for (const f of folders) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'og-up-tile is-folder' + (f.isNew ? ' is-new' : '');
      b.innerHTML = OG.uploader.ico('folder')
        + `<span class="og-up-cap"></span><span class="og-up-n">${f.isNew ? '·' : f.files}</span>`;
      b.querySelector('.og-up-cap').textContent = f.name;
      b.addEventListener('click', () => {
        up.gal.folder = f.folder;
        if (up.gal.search) { up.gal.search = ''; const i = up.gal.el.querySelector('input'); if (i) i.value = ''; }
        this.load(up);
      });
      grid.appendChild(b);
    }

    for (const m of files) {
      grid.appendChild(this.tile(up, m));
    }
  },

  tile(up, media) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'og-up-tile';
    b.dataset.id = media.id;
    b.classList.toggle('is-sel', up.picked.some(p => p.id === media.id));
    b.innerHTML = media.media_type === 'image'
      ? `<img alt="">`
      : `<div class="og-up-ph">${OG.uploader.ico(OG.uploader.kindIcon(media))}</div>`;
    if (media.media_type === 'image') b.querySelector('img').src = media.url;

    const cap = document.createElement('span');
    cap.className = 'og-up-cap';
    cap.textContent = media.original_name || media.filename;
    b.appendChild(cap);

    const del = document.createElement('span');
    del.className = 'og-up-del';
    del.setAttribute('role', 'button');
    del.title = up.inst.t('{{core.uploader.gal.del.tip}}');
    del.textContent = '×';
    del.addEventListener('click', (e) => {
      e.stopPropagation();
      OG.uploader.gallery.askDelete(up, media);
    });
    b.appendChild(del);

    b.title = up.inst.t('{{core.uploader.gal.' + up.cfg.pickOn + '.tip}}');

    b.addEventListener('click', () => {
      const on = up.api.toggle(up, media);
      b.classList.toggle('is-sel', on);
    });

    if (up.cfg.pickOn !== 'dblclick') return b;
    b.addEventListener('dblclick', () => {
      up.api.pick(up, media);
      const on = up.picked.some(p => p.id === media.id);
      b.classList.toggle('is-sel', on);
      if (!on) {
        OG.toast.warning(up.inst.t('{{core.uploader.err.max}}', { max: up.cfg.max }), { inst: up.inst });
        return;
      }
      up.api.closePicker(up);
    });
    return b;
  },

  askDelete(up, media) {
    const t = (k, p) => up.inst.t('{{core.uploader.gal.' + k + '}}', p);
    OG.openModal({
      inst: up.inst, size: 'sm', title: t('del.title'),
      children: [ { type: 'html', html: `<p>${t('del.body', { name: media.original_name || media.filename })}</p>` } ],
      footer: { right: [{ type: 'html', html:
          `<button type="button" class="og-btn" data-act="no">${up.inst.t('{{common.cancel}}')}</button>`
        + `<button type="button" class="og-btn og-btn-danger" data-act="yes" data-og-default>`
        + `${up.inst.t('{{common.delete}}')}</button>` }] }
    }).then((entry) => {
      entry.layer.querySelector('[data-act="no"]').addEventListener('click', () => OG.modal.close(entry));
      entry.layer.querySelector('[data-act="yes"]').addEventListener('click', () => {
        OG.modal.close(entry);
        OG.uploader.gallery.remove(up, media);
      });
    });
  },

  async remove(up, media) {
    const wait = OG.toast.loading(up.inst.t('{{core.uploader.gal.del.doing}}'), { inst: up.inst });
    try {
      await OG.http.delete(up.inst.apiUrl('media/' + media.id), { headers: OG.auth.headers(up.inst) });

      if (up.picked.some(p => p.id === media.id)) up.api.unpick(up, media.id);
      if (OG.cache && OG.cache.delete) OG.cache.delete('uploader.folders.*');

      wait.success(up.inst.t('{{core.uploader.gal.del.done}}'));
      this.load(up);
    } catch (e) {
      wait.error((e.data && (e.data.message || e.data.error)) || e.message);
    }
  },

  sync(up) {
    if (!up.gal || !up.gal.el.isConnected) return;
    up.gal.el.querySelectorAll('.og-up-tile:not(.is-folder)').forEach(el => {
      const id = Number(el.dataset.id);
      if (id) el.classList.toggle('is-sel', up.picked.some(p => p.id === id));
    });
  }
};
