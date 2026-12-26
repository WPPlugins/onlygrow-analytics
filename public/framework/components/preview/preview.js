OG.preview = (function () {
  const api = {};

  const EXT = {
    image: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'avif'],
    video: ['mp4', 'webm', 'ogv', 'mov', 'm4v'],
    audio: ['mp3', 'ogg', 'oga', 'wav', 'm4a', 'aac', 'opus'],
    pdf:   ['pdf']
  };

  const esc = (s) => String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/"/g, '&quot;')
    .replace(/</g, '&lt;').replace(/>/g, '&gt;');

  api.kind = function (url, hint) {
    const h = String(hint || '').toLowerCase();
    if (h) {
      if (EXT[h]) return h;
      if (h.startsWith('image/')) return 'image';
      if (h.startsWith('video/')) return 'video';
      if (h.startsWith('audio/')) return 'audio';
      if (h === 'application/pdf' || h === 'document') return 'pdf';
    }
    const clean = String(url || '').split(/[?#]/)[0];
    const ext   = (clean.split('.').pop() || '').toLowerCase();
    return Object.keys(EXT).find(k => EXT[k].includes(ext)) || 'other';
  };

  api.body = function (url, kind, t) {
    const u = esc(url);
    if (kind === 'image') return `<img class="og-pv-media" src="${u}" alt="">`;
    if (kind === 'video') return `<video class="og-pv-media" src="${u}" controls playsinline></video>`;
    if (kind === 'audio') return `<audio class="og-pv-audio" src="${u}" controls></audio>`;
    if (kind === 'pdf')   return `<iframe class="og-pv-frame" src="${u}"></iframe>`;
    return `<p class="og-pv-none">${esc(t('unknown'))}</p>`;
  };

  api.open = async function (url, opts = {}) {
    const src = String(url || '').trim();
    if (!src) return null;

    const inst = opts.inst;
    const t    = (k) => (inst ? inst.t('{{core.preview.' + k + '}}') : k);
    const kind = api.kind(src, opts.type);

    const entry = await OG.openModal({
      inst,
      title: opts.title || t('title'),
      size:  kind === 'audio' ? 'md' : 'lg',
      html:
        `<div class="og-pv og-pv--${kind}">`
      +   `<div class="og-pv-stage">${api.body(src, kind, t)}</div>`
      +   `<div class="og-pv-foot">`
      +     `<a class="og-pv-link" href="${esc(src)}" target="_blank" rel="noopener">${esc(t('open'))}</a>`
      +     `<span class="og-pv-url" title="${esc(src)}">${esc(src)}</span>`
      +   `</div>`
      + `</div>`,
      footer: { right: [
        { type: 'button', label: inst ? inst.t('{{common.close}}') : 'Cerrar',
          variant: 'primary', close: true, default: true }
      ] }
    });

    const media = entry.layer.querySelector('.og-pv-media, .og-pv-audio');
    if (media) media.addEventListener('error', () => {
      const stage = entry.layer.querySelector('.og-pv-stage');
      if (stage) stage.innerHTML = `<p class="og-pv-none">${esc(t('failed'))}</p>`;
    });

    return entry;
  };

  return api;
})();
