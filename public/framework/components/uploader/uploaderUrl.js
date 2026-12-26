OG.uploader.url = {

  render(up, host) {
    if (!up.cfg.fromUrl) return null;
    const t = (k) => up.inst.t('{{core.uploader.' + k + '}}');

    const box = document.createElement('div');
    box.className = 'og-up-url';
    box.innerHTML =
      `<div class="og-up-or"><span>${t('url.sep')}</span></div>`
    + `<div class="og-up-url-row">`
    +   `<input type="text" inputmode="url" class="og-input" placeholder="${t('url.ph')}" spellcheck="false">`
    +   `<button type="button" class="og-btn og-btn-primary og-up-url-go">${t('url.go')}</button>`
    + `</div>`;
    host.appendChild(box);

    const input = box.querySelector('input');
    const btn   = box.querySelector('button');
    const send  = () => { if (this.take(up, input.value)) input.value = ''; };

    btn.addEventListener('click', send);
    input.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      send();
    });

    up.urlEl = box;
    return box;
  },

  take(up, raw) {
    const url = String(raw || '').trim();
    if (!url) return false;

    if (!/^https?:\/\/\S+$/i.test(url)) {
      OG.toast.warning(up.inst.t('{{core.uploader.err.url}}'), { inst: up.inst });
      return false;
    }
    const missing = OG.uploader.dest.missing(up);
    if (missing) {
      OG.toast.warning(up.inst.t(missing), { inst: up.inst });
      const pill = up.destBar && up.destBar.querySelector(
        `[data-pill="${missing.indexOf('folder') > 0 ? 'folder' : 'context'}"]`);
      if (pill) pill.click();
      return false;
    }

    const cfg  = up.cfg;
    const room = cfg.max > 0 ? cfg.max - up.picked.length - up.items.filter(i => i.live).length : Infinity;
    if (room <= 0) {
      OG.toast.warning(up.inst.t('{{core.uploader.err.max}}', { max: cfg.max }), { inst: up.inst });
      return false;
    }

    const item = {
      uid:   'u' + (++OG.uploader._n),
      url,
      name:  this.name(url),
      state: 'queued',
      msg:   up.inst.t('{{core.uploader.url.queued}}'),
      pct:   0,
      live:  true,
      rejected: false,
      thumb: null
    };
    up.items.push(item);
    OG.uploader.zone.addItem(up, item);
    OG.uploader.queue.pump(up);
    return true;
  },

  name(url) {
    try {
      const last = decodeURIComponent(new URL(url).pathname.split('/').filter(Boolean).pop() || '');
      return last || new URL(url).hostname;
    } catch (e) {
      return url;
    }
  },

  async send(up, item) {
    const queue = OG.uploader.queue;
    item.state = 'uploading';
    item.msg   = up.inst.t('{{core.uploader.url.fetching}}');
    item.pct   = 0;
    OG.uploader.zone.syncItem(up, item);

    const body = {
      source_url: item.url,
      context:    up.dest.context || '',
      folder:     up.dest.folder || ''
    };
    if (up.dest.parentId)   body.parent_id   = up.dest.parentId;
    if (up.dest.contextRef) body.context_ref = up.dest.contextRef;
    if (up.dest.tags)       body.tags        = up.dest.tags;

    try {
      const data  = await OG.http.post(up.inst.apiUrl(up.cfg.endpointUrl),
        { body, headers: OG.auth.headers(up.inst) });
      const media = data.media;
      if (!media) {
        return queue.finish(up, item, 'error',
          data.message || data.error || up.inst.t('{{core.uploader.err.net}}'));
      }
      item.media = media;
      item.name  = media.original_name || media.filename || item.name;
      if (item.el) item.el.querySelector('.og-up-name').textContent = item.name;

      queue.finish(up, item, data.already_exists ? 'dupe' : 'done',
        data.already_exists ? up.inst.t('{{core.uploader.dupe}}') : queue.size(media.size_bytes));
      up.api.pick(up, media);
    } catch (e) {
      queue.finish(up, item, 'error', e.message || up.inst.t('{{core.uploader.err.net}}'));
    }
  }
};
