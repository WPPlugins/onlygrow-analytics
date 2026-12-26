OG.uploader = OG.uploader || {};

(function () {
  const api = OG.uploader;

  api.presets = {
    image:    { mimes: ['image/*'], accept: 'image/*' },
    video:    { mimes: ['video/*'], accept: 'video/*' },
    audio:    { mimes: ['audio/*'], accept: 'audio/*' },
    document: { mimes: ['application/pdf'], accept: '.pdf,application/pdf' }
  };

  api.ico = (name) => (OG.icons && OG.icons.get(name)) || '';
  api.ensureIcons = async function () {
    if (OG.icons) return;
    try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  }
  };

  api.kindIcon = function (media, file) {
    const t = (media && media.media_type) || (file && file.type.split('/')[0]) || '';
    return t === 'image' ? 'image' : t === 'video' ? 'video' : t === 'audio' ? 'mic' : 'box';
  };

  api.bytes = function (v) {
    if (typeof v === 'number') return v;
    const m = String(v || '').trim().match(/^([\d.]+)\s*(B|KB|MB|GB)?$/i);
    if (!m) return 0;
    const mult = { b: 1, kb: 1024, mb: 1048576, gb: 1073741824 };
    return Math.round(parseFloat(m[1]) * (mult[(m[2] || 'b').toLowerCase()]));
  };

  api.normalize = function (node, inst) {
    const types  = Array.isArray(node.accept) ? node.accept : (node.accept ? [node.accept] : ['image']);
    const known  = types.filter(t => api.presets[t]);
    const custom = types.filter(t => !api.presets[t]);
    const mimes  = [...new Set([...known.flatMap(t => api.presets[t].mimes), ...custom])];

    const display = node.display || (node.name ? 'field' : 'inline');
    return {
      display,
      endpoint: node.endpoint || 'media-upload',
      fromUrl:     node.fromUrl !== false,
      endpointUrl: node.endpointUrl || 'media-import',
      mimes,
      accept:     [...known.map(t => api.presets[t].accept), ...custom].join(','),
      typesLabel: types.map(t => api.presets[t] ? inst.t('{{core.uploader.type.' + t + '}}') : t).join(' · '),
      min:      Number(node.min || 0),
      max:      display === 'input' ? 1 : Number(node.max || 0),
      maxBytes: api.bytes(node.maxSize || 0),
      parallel: Number(node.parallel || 3),
      paste:    node.paste !== false,
      compact:  node.compact === true,
      gallery:  node.gallery !== false,
      value:    display === 'input' ? 'url' : (node.value || 'object'),
      pickOn:   node.pickOn === 'click' || node.pickOn === 'dblclick'
        ? node.pickOn
        : (Number(node.max || 0) === 1 || display === 'input' ? 'click' : 'dblclick'),
      askDestination: node.askDestination != null
        ? node.askDestination !== false
        : !(node.context && node.folder != null)
    };
  };

  api.create = function (node, inst) {
    const up = {
      uid:  'up' + (++api._n),
      node,
      inst,
      cfg:   api.normalize(node, inst),
      dest: {
        context:   node.context || '',
        folder:    node.folder != null ? node.folder : '',
        folderSet: node.folder != null,
        parentId:  node.parentId || '',
        contextRef: node.contextRef || '',
        tags:      node.tags || ''
      },
      items:  [],
      picked: [],
      api
    };
    return up;
  };

  api.openPicker = async function (up) {
    const t    = (k) => up.inst.t('{{core.uploader.' + k + '}}');
    const host = document.createElement('div');
    up.items = [];

    const entry = await OG.openModal({
      inst:  up.inst,
      title: up.node.title || t('picker.title'),
      size:  'lg',
      html:  '<div class="og-up-picker"></div>',
      footer: { right: [
        { type: 'button', label: up.inst.t('{{common.close}}'), variant: 'primary', close: true, default: true }
      ] }
    });

    up.pickerEntry = entry;
    entry.layer.addEventListener('og:modal:close', () => { up.pickerEntry = null; });

    const box = entry.layer.querySelector('.og-up-picker');
    box.appendChild(host);

    if (!up.cfg.gallery) { api.buildBox(up, host); return entry; }

    await OG.core.render.node({
      type: 'tabs',
      tabs: [
        { id: 'upload',  label: t('tab.upload'),  children: [{ type: 'html', html: '<div data-up-tab="upload"></div>' }] },
        { id: 'gallery', label: t('tab.gallery'), children: [{ type: 'html', html: '<div data-up-tab="gallery"></div>' }] }
      ]
    }, host, up.inst);

    api.buildBox(up, host.querySelector('[data-up-tab="upload"]'));
    host.addEventListener('click', (e) => {
      if (!e.target.closest('[data-tab="gallery"]')) return;
      const g = host.querySelector('[data-up-tab="gallery"]');
      if (g && !g.dataset.on) { g.dataset.on = '1'; OG.uploader.gallery.build(up, g); }
    });
    return entry;
  };

  api.closePicker = function (up) {
    if (!up.pickerEntry) return false;
    if (up.items.some(i => i.state === 'uploading' || i.state === 'queued')) return false;
    const entry = up.pickerEntry;
    up.pickerEntry = null;
    OG.modal.close(entry);
    return true;
  };

  api.closeOnPick = function (up) {
    if (up.cfg.pickOn !== 'click' || !up.picked.length) return;
    api.closePicker(up);
  };

  api.buildBox = function (up, host) {
    const box = document.createElement('div');
    box.className = 'og-up' + (up.cfg.compact ? ' og-up--compact' : '');
    OG.core.render.ident(box, 'og-up', up.node.id || up.node.name);
    host.appendChild(box);
    up.el = box;
    OG.uploader.zone.build(up, box);
    return box;
  };


  OG.core.render.register('uploader', async (node, el, inst) => {
    await api.ensureIcons();
    const target = OG.core.render.target(node, el);
    const up     = api.create(node, inst);
    const t      = (k, p) => inst.t('{{core.uploader.' + k + '}}', p);

    const wrap = document.createElement('div');
    wrap.className = 'og-field' + (node.class ? ' ' + node.class : '');
    target.appendChild(wrap);
    up.rootEl = wrap;

    if (node.label) {
      const lab = document.createElement('span');
      lab.className = 'og-field-label';
      lab.textContent = node.label + (node.required ? ' *' : '');
      const cnt = document.createElement('span');
      cnt.className = 'og-up-count';
      lab.appendChild(document.createTextNode(' '));
      lab.appendChild(cnt);
      up.countEl = cnt;
      wrap.appendChild(lab);
    }

    if (node.name && up.cfg.display !== 'input') {
      up.hidden = document.createElement('input');
      up.hidden.type  = 'hidden';
      up.hidden.name  = node.name;
      up.hidden.value = '[]';
      wrap.appendChild(up.hidden);
      api.adopt(up);
    }

    if (up.cfg.display === 'input') {
      OG.uploader.input.row(up, node, wrap);
    } else if (up.cfg.display === 'inline') {
      api.buildBox(up, wrap);
      if (node.name) {
        const tiles = document.createElement('div');
        tiles.className = 'og-up-picked';
        wrap.appendChild(tiles);
        up.tilesEl = tiles;
        up.noAdd   = true;
        api.tiles(up);
      }
    } else {
      up.el = wrap;
      if (up.cfg.display === 'button') {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'og-btn og-btn-primary og-btn-sm';
        btn.textContent = node.buttonLabel || t('picker.open');
        btn.addEventListener('click', () => api.openPicker(up));
        wrap.appendChild(btn);
        up.noAdd = true;
      }
      const tiles = document.createElement('div');
      tiles.className = 'og-up-picked';
      wrap.appendChild(tiles);
      up.tilesEl = tiles;
      api.tiles(up);
    }

    if (node.hint) {
      const h = document.createElement('span');
      h.className = 'og-field-hint';
      h.textContent = node.hint;
      wrap.appendChild(h);
    }

    wrap._ogUploader = up;
    return up;
  });

  api._n = api._n || 0;
})();
