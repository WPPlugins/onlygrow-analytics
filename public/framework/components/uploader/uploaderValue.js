OG.uploader = OG.uploader || {};

(function () {
  const api = OG.uploader;

  api.pick = function (up, media) {
    if (up.picked.some(p => p.id === media.id)) return;
    if (up.cfg.max === 1) up.picked = [];
    else if (up.cfg.max > 0 && up.picked.length >= up.cfg.max) return;
    up.picked.push(media);
    api.changed(up);
  };

  api.toggle = function (up, media) {
    if (up.picked.some(p => p.id === media.id)) { api.unpick(up, media.id); return false; }
    api.pick(up, media);
    return up.picked.some(p => p.id === media.id);
  };

  api.unpick = function (up, id) {
    up.picked = up.picked.filter(p => p.id !== id);
    api.changed(up);
  };

  api.value = function (up) {
    if (up.cfg.value === 'id')  return up.picked.map(m => m.id);
    if (up.cfg.value === 'url') return up.picked.map(m => m.url);
    return up.picked.map(m => ({
      id: m.id, url: m.url, media_type: m.media_type, mime_type: m.mime_type,
      filename: m.filename, original_name: m.original_name, size_bytes: m.size_bytes
    }));
  };

  api.changed = function (up) {
    api.input.write(up);
    if (up.hidden) {
      up._writing = true;
      up.hidden.value = JSON.stringify(api.value(up));
      up.hidden.dispatchEvent(new Event('change', { bubbles: true }));
      up._writing = false;
    }
    api.tiles(up);
    api.gallery.sync(up);
    if (up.node.onChange) up.inst._runHook(up.node.onChange, up.rootEl || up.el);
    api.closeOnPick(up);
  };

  api.adopt = function (up) {
    if (!up.hidden) return;
    up.hidden.addEventListener('change', () => {
      if (up._writing) return;
      let v = [];
      try { v = JSON.parse(up.hidden.value || '[]'); } catch (e) { v = []; }
      if (!Array.isArray(v)) v = v ? [v] : [];
      up.picked = v.map(x => (typeof x === 'object'
        ? x
        : { id: x, url: String(x), original_name: String(x) }));
      api.tiles(up);
    });
  };

  api.tiles = function (up) {
    if (!up.tilesEl) return;
    const t = (k, p) => up.inst.t('{{core.uploader.' + k + '}}', p);
    up.tilesEl.innerHTML = '';

    up.picked.forEach((m, i) => {
      const card = document.createElement('div');
      card.className = 'og-up-card';
      card.draggable = up.cfg.max !== 1 && up.picked.length > 1;
      card.dataset.i = i;
      const isImg = m.media_type === 'image' && m.url;
      card.innerHTML = isImg ? '<img alt="">' : `<div class="og-up-ph">${api.ico(api.kindIcon(m))}</div>`;
      if (isImg) card.querySelector('img').src = m.url;

      const cap = document.createElement('div');
      cap.className = 'og-up-cap';
      cap.textContent = m.original_name || m.filename || m.url || m.id;
      card.appendChild(cap);

      const del = document.createElement('button');
      del.type = 'button';
      del.className = 'og-up-del';
      del.textContent = '×';
      del.title = t('remove');
      del.addEventListener('click', () => api.unpick(up, m.id));
      card.appendChild(del);

      api.dragSort(up, card);
      up.tilesEl.appendChild(card);
    });

    if (!up.noAdd && (up.cfg.max === 0 || up.picked.length < up.cfg.max)) {
      const add = document.createElement('button');
      add.type = 'button';
      add.className = 'og-up-add';
      add.innerHTML = '＋<br>' + t('add');
      add.addEventListener('click', () => api.openPicker(up));
      up.tilesEl.appendChild(add);
    }

    if (up.countEl) {
      up.countEl.textContent = t('count', { n: up.picked.length, max: up.cfg.max || '∞' })
        + (up.cfg.min ? ' · ' + t('count-min', { min: up.cfg.min }) : '');
      up.countEl.classList.toggle('is-bad', up.cfg.min > 0 && up.picked.length < up.cfg.min);
    }
  };

  api.dragSort = function (up, card) {
    card.addEventListener('dragstart', (e) => {
      e.dataTransfer.setData('text/plain', card.dataset.i);
      card.classList.add('is-drag');
    });
    card.addEventListener('dragend',  () => card.classList.remove('is-drag'));
    card.addEventListener('dragover', (e) => e.preventDefault());
    card.addEventListener('drop', (e) => {
      e.preventDefault();
      const from = Number(e.dataTransfer.getData('text/plain'));
      const to   = Number(card.dataset.i);
      if (isNaN(from) || from === to) return;
      const [m] = up.picked.splice(from, 1);
      up.picked.splice(to, 0, m);
      api.changed(up);
    });
  };
})();
