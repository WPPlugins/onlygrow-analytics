OG.uploader = OG.uploader || {};

OG.uploader.queue = {

  size(bytes) {
    const b = Number(bytes) || 0;
    if (b < 1024) return b + ' B';
    const u = ['KB', 'MB', 'GB'];
    let v = b / 1024, i = 0;
    while (v >= 1024 && i < u.length - 1) { v /= 1024; i++; }
    return (v >= 10 || v % 1 < 0.05 ? Math.round(v) : v.toFixed(1)) + ' ' + u[i];
  },

  validate(file, cfg) {
    if (cfg.maxBytes && file.size > cfg.maxBytes) {
      return { key: '{{core.uploader.err.size}}', params: { max: this.size(cfg.maxBytes) } };
    }
    if (cfg.mimes && cfg.mimes.length && !this.mimeOk(file.type, cfg.mimes)) {
      return { key: '{{core.uploader.err.type}}', params: { types: cfg.typesLabel } };
    }
    return null;
  },

  mimeOk(mime, list) {
    if (!mime) return true;
    return list.some(m => m.endsWith('/*') ? mime.startsWith(m.slice(0, -1)) : m === mime);
  },

  add(up, fileList) {
    const files = Array.from(fileList || []);
    if (!files.length) return;

    const cfg  = up.cfg;
    const room = cfg.max > 0 ? cfg.max - up.picked.length - up.items.filter(i => i.live).length : Infinity;
    if (room <= 0) {
      OG.toast.warning(up.inst.t('{{core.uploader.err.max}}', { max: cfg.max }), { inst: up.inst });
      return;
    }

    for (const file of files.slice(0, room === Infinity ? files.length : room)) {
      const bad  = this.validate(file, cfg);
      const item = {
        uid:   'u' + (++OG.uploader._n),
        file,
        name:  file.name,
        state: bad ? 'error' : 'queued',
        msg:   bad ? up.inst.t(bad.key, bad.params) : this.size(file.size),
        pct:   0,
        live:  !bad,
        rejected: !!bad,
        thumb: null
      };
      if (!bad && file.type.startsWith('image/')) item.thumb = URL.createObjectURL(file);
      up.items.push(item);
      OG.uploader.zone.addItem(up, item);
    }
    if (files.length > room) {
      OG.toast.warning(up.inst.t('{{core.uploader.err.max}}', { max: cfg.max }), { inst: up.inst });
    }
    this.pump(up);
  },

  pump(up) {
    const running = up.items.filter(i => i.state === 'uploading').length;
    let free = Math.max(0, (up.cfg.parallel || 3) - running);
    for (const item of up.items) {
      if (free <= 0) break;
      if (item.state !== 'queued') continue;
      free--;
      this.send(up, item);
    }
    OG.uploader.zone.syncFoot(up);
  },

  send(up, item) {
    if (item.url) return OG.uploader.url.send(up, item);

    const cfg  = up.cfg;
    const form = new FormData();
    form.append('file', item.file);
    form.append('context', up.dest.context || '');
    form.append('folder', up.dest.folder || '');
    if (up.dest.parentId)   form.append('parent_id', up.dest.parentId);
    if (up.dest.contextRef) form.append('context_ref', up.dest.contextRef);
    if (up.dest.tags)       form.append('tags', up.dest.tags);

    const xhr = new XMLHttpRequest();
    item.xhr   = xhr;
    item.state = 'uploading';
    item.msg   = this.size(item.file.size);
    OG.uploader.zone.syncItem(up, item);

    xhr.open('POST', up.inst.apiUrl(cfg.endpoint));
    const h = OG.auth.headers(up.inst);
    Object.keys(h).forEach(k => xhr.setRequestHeader(k, h[k]));

    xhr.upload.onprogress = (e) => {
      if (!e.lengthComputable) return;
      item.pct = Math.round((e.loaded / e.total) * 100);
      OG.uploader.zone.syncItem(up, item);
    };
    xhr.onerror = () => this.finish(up, item, 'error', up.inst.t('{{core.uploader.err.net}}'));
    xhr.onabort  = () => { item.live = false; OG.uploader.zone.removeItem(up, item); this.pump(up); };
    xhr.onload   = () => {
      let data = {};
      try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) {  }
      this.resolve(up, item, xhr.status, data);
    };
    xhr.send(form);
  },

  resolve(up, item, status, data) {
    const failed = (data.failed || [])[0];
    if (failed) return this.finish(up, item, 'error', failed.message || failed.error);

    const dupe  = (data.duplicates || [])[0];
    const media = (data.media || [])[0] || dupe;
    if (!media) {
      return this.finish(up, item, 'error',
        data.message || data.error || up.inst.t('{{core.uploader.err.net}}'));
    }

    item.media = media;
    this.finish(up, item, dupe ? 'dupe' : 'done',
      dupe ? up.inst.t('{{core.uploader.dupe}}') : this.size(media.size_bytes || item.file.size));
    up.api.pick(up, media);

    if (OG.cache && OG.cache.delete) OG.cache.delete('uploader.folders.*');
  },

  finish(up, item, state, msg) {
    item.state = state;
    item.msg   = msg;
    item.pct   = 100;
    item.live  = false;
    item.xhr   = null;
    OG.uploader.zone.syncItem(up, item);
    this.pump(up);
  },

  drop(up, item) {
    if (item.xhr) { item.xhr.abort(); return; }
    OG.uploader.zone.removeItem(up, item);
  },

  retry(up) {
    up.items.filter(i => i.state === 'error' && (i.file || i.url) && !i.rejected).forEach(i => {
      i.state = 'queued'; i.pct = 0; i.live = true;
      i.msg = i.file ? this.size(i.file.size) : up.inst.t('{{core.uploader.url.queued}}');
      OG.uploader.zone.syncItem(up, i);
    });
    this.pump(up);
  }
};

OG.uploader._n = OG.uploader._n || 0;
