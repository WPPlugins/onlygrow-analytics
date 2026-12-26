OG.uploader.folderNew = {

  MAX_DEPTH: 4,

  slug(path) {
    return String(path || '')
      .replace(/\\/g, '/')
      .split('/')
      .map(seg => seg
        .normalize('NFD').replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9_\-]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, ''))
      .filter(Boolean)
      .slice(0, this.MAX_DEPTH)
      .join('/');
  },

  row(state) {
    const up    = state.up;
    const t     = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const depth = state.level ? state.level.split('/').length : 0;
    const full  = depth >= this.MAX_DEPTH;

    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'og-up-fnew';
    b.innerHTML = `<span class="og-up-fnew-plus">＋</span><span></span>`;
    b.querySelector('span:last-child').textContent = t('dest.new');
    if (full) {
      b.disabled = true;
      b.title = t('dest.new-max', { max: this.MAX_DEPTH });
    } else {
      b.title = t('dest.new-in', { folder: state.level || t('dest.root') });
      b.addEventListener('click', () => this.ask(state));
    }
    return b;
  },

  async ask(state) {
    const up = state.up;
    const t  = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    const seed = state.find.value.trim();

    const entry = await OG.openModal({
      inst:  up.inst,
      title: t('dest.new'),
      size:  'sm',
      focus: '.og-up-newf-in',
      html:
        `<div class="og-up-newf">`
      +   `<label class="og-field-label">${t('dest.new-in', { folder: state.level || t('dest.root') })}</label>`
      +   `<input type="text" class="og-input og-up-newf-in" placeholder="${t('dest.new-ph')}">`
      +   `<div class="og-up-newf-prev"></div>`
      +   `<div class="og-up-newf-note">${t('dest.new-lazy')}</div>`
      + `</div>`,
      footer: { right: [{ type: 'html', html:
          `<button type="button" class="og-btn" data-act="cancel">${up.inst.t('{{common.cancel}}')}</button>`
        + `<button type="button" class="og-btn og-btn-primary" data-act="create" data-og-default>${t('dest.new-go')}</button>` }] }
    });

    const box   = entry.layer.querySelector('.og-up-newf');
    const input = box.querySelector('.og-up-newf-in');
    const prev  = box.querySelector('.og-up-newf-prev');

    const preview = () => {
      const full = this.slug(OG.uploader.folders.join(state.level, input.value));
      prev.textContent = input.value.trim() ? t('dest.new-prev', { folder: full }) : '';
    };
    input.addEventListener('input', preview);
    input.value = seed;
    preview();

    const create = () => {
      const full = this.slug(OG.uploader.folders.join(state.level, input.value));
      if (!full || full === this.slug(state.level)) {
        OG.toast.warning(t('dest.new-empty'), { inst: up.inst });
        input.focus();
        return;
      }
      OG.modal.close(entry);

      OG.uploader.folders.remember(up, full);
      OG.uploader.folders.enter(state, full);

      OG.toast.success(t('dest.new-ok', { folder: full }), { inst: up.inst });
    };

    entry.layer.querySelector('[data-act="create"]').addEventListener('click', create);
    entry.layer.querySelector('[data-act="cancel"]').addEventListener('click', () => OG.modal.close(entry));
    return entry;
  }
};
