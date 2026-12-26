OG.uploader.zone = {

  build(up, host) {
    const t   = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const cfg = up.cfg;

    const dest = OG.uploader.dest.render(up);
    if (dest) host.appendChild(dest);

    const zone = document.createElement('div');
    zone.className = 'og-up-zone';
    zone.tabIndex  = 0;
    zone.setAttribute('role', 'button');
    zone.innerHTML =
      `<div class="og-up-zone-icon">${OG.uploader.ico('upload')}</div>`
    + `<div class="og-up-zone-t">${t('drop')}</div>`
    + `<div class="og-up-zone-h">${this.hint(up)}</div>`
    + `<input type="file" hidden ${cfg.max === 1 ? '' : 'multiple'}`
    + `${cfg.accept ? ` accept="${cfg.accept}"` : ''}>`;
    host.appendChild(zone);

    OG.uploader.url.render(up, host);

    const list = document.createElement('div');
    list.className = 'og-up-list';
    host.appendChild(list);

    const foot = document.createElement('div');
    foot.className = 'og-up-foot';
    foot.hidden = true;
    host.appendChild(foot);

    up.zoneEl = zone;
    up.listEl = list;
    up.footEl = foot;
    this.bind(up, zone);
    return zone;
  },

  hint(up) {
    const t = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const parts = [up.cfg.typesLabel];
    if (up.cfg.maxBytes) parts.push(t('hint.size', { max: OG.uploader.queue.size(up.cfg.maxBytes) }));
    if (up.cfg.max > 0)  parts.push(t('hint.max', { max: up.cfg.max }));
    if (up.cfg.paste)    parts.push(t('hint.paste'));
    return parts.filter(Boolean).join(' · ');
  },

  bind(up, zone) {
    const input = zone.querySelector('input[type=file]');
    zone.addEventListener('click', () => input.click());
    zone.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
    });
    input.addEventListener('change', () => { this.take(up, input.files); input.value = ''; });

    ['dragenter', 'dragover'].forEach(ev => zone.addEventListener(ev, (e) => {
      e.preventDefault(); zone.classList.add('is-drag');
    }));
    ['dragleave', 'drop'].forEach(ev => zone.addEventListener(ev, (e) => {
      e.preventDefault(); zone.classList.remove('is-drag');
    }));
    zone.addEventListener('drop', (e) => {
      if (e.dataTransfer && e.dataTransfer.files.length) this.take(up, e.dataTransfer.files);
    });

    if (up.cfg.paste) this.paste(up, zone);
  },

  paste(up, zone) {
    let active = false;
    zone.addEventListener('mouseenter', () => { active = true; });
    zone.addEventListener('mouseleave', () => { active = false; });
    zone.addEventListener('focusin',    () => { active = true; });
    zone.addEventListener('focusout',   () => { active = false; });

    const handler = (e) => {
      if (!zone.isConnected) { document.removeEventListener('paste', handler); return; }
      if (!active) return;
      const files = Array.from(e.clipboardData?.items || [])
        .filter(i => i.kind === 'file')
        .map(i => i.getAsFile())
        .filter(Boolean);
      if (!files.length) return;
      e.preventDefault();
      this.take(up, files);
    };
    document.addEventListener('paste', handler);
  },

  take(up, files) {
    const missing = OG.uploader.dest.missing(up);
    if (missing) {
      OG.toast.warning(up.inst.t(missing), { inst: up.inst });
      const pill = up.destBar && up.destBar.querySelector(
        `[data-pill="${missing.indexOf('folder') > 0 ? 'folder' : 'context'}"]`);
      if (pill) pill.click();
      return;
    }
    OG.uploader.queue.add(up, files);
  },

  addItem(up, item) {
    const el = document.createElement('div');
    el.className = 'og-up-item';
    el.innerHTML =
      `<div class="og-up-thumb"></div>`
    + `<div class="og-up-meta"><div class="og-up-name"></div><div class="og-up-sub"></div></div>`
    + `<button type="button" class="og-up-x" aria-label="×">×</button>`
    + `<div class="og-up-bar"></div>`;
    el.querySelector('.og-up-name').textContent = item.name;
    el.querySelector('.og-up-x').addEventListener('click', () => OG.uploader.queue.drop(up, item));
    item.el = el;
    up.listEl.appendChild(el);
    this.syncItem(up, item);
  },

  syncItem(up, item) {
    if (!item.el) return;
    const el = item.el;
    el.classList.toggle('is-done',  item.state === 'done');
    el.classList.toggle('is-dupe',  item.state === 'dupe');
    el.classList.toggle('is-error', item.state === 'error');
    el.classList.toggle('is-wait',  item.state === 'uploading' && !!item.url);

    const sub = item.state === 'uploading' && !item.url
      ? item.msg + ' · ' + up.inst.t('{{core.uploader.uploading}}', { pct: item.pct })
      : item.msg;
    el.querySelector('.og-up-sub').textContent = sub;
    el.querySelector('.og-up-bar').style.width = el.classList.contains('is-wait') ? '' : item.pct + '%';

    const thumb = el.querySelector('.og-up-thumb');
    const src   = item.thumb || (item.media && item.media.media_type === 'image' ? item.media.url : null);
    if (src && !thumb.querySelector('img')) {
      thumb.innerHTML = `<img alt="">`;
      thumb.querySelector('img').src = src;
    } else if (!src && !thumb.textContent) {
      thumb.innerHTML = OG.uploader.ico(OG.uploader.kindIcon(item.media, item.file));
    }
    this.syncFoot(up);
  },

  removeItem(up, item) {
    if (item.thumb) URL.revokeObjectURL(item.thumb);
    if (item.el) item.el.remove();
    up.items = up.items.filter(i => i !== item);
    this.syncFoot(up);
  },

  syncFoot(up) {
    const foot = up.footEl;
    if (!foot) return;
    const n = {
      up:   up.items.filter(i => i.state === 'uploading' || i.state === 'queued').length,
      ok:   up.items.filter(i => i.state === 'done' || i.state === 'dupe').length,
      bad:  up.items.filter(i => i.state === 'error' && (i.file || i.url) && !i.rejected).length
    };
    foot.hidden = up.items.length === 0;
    if (foot.hidden) return;

    foot.innerHTML =
      `<span>${up.inst.t('{{core.uploader.foot}}', { ok: n.ok, up: n.up })}</span>`
    + `<span class="og-up-foot-sp"></span>`;
    if (n.bad) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'og-btn og-btn-sm';
      btn.textContent = up.inst.t('{{core.uploader.retry}}');
      btn.addEventListener('click', () => OG.uploader.queue.retry(up));
      foot.appendChild(btn);
    }
  }
};
