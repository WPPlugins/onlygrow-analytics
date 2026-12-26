OG.tooltipRender = (() => {
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const len = (v) => (typeof v === 'number' ? v + 'px' : String(v));
  const tr = (s, inst) => (inst && typeof s === 'string' && s.indexOf('{{') !== -1 ? inst.t(s) : s);

  function build(cfg, inst) {
    const el = document.createElement('div');
    el.className = 'og-instance og-tip';
    el.setAttribute('role', 'tooltip');
    el.id = 'og-tip-' + Math.random().toString(36).slice(2, 9);
    const root = (inst && inst.el) || document.querySelector('.og-instance');
    if (root) {
      if (root.dataset.theme) el.dataset.theme = root.dataset.theme;
      if (root.dataset.mode) el.dataset.mode = root.dataset.mode;
      if (root.dataset.ogSlug) el.dataset.ogSlug = root.dataset.ogSlug;
    }
    el.innerHTML = '<div class="og-tip-box"></div><span class="og-tip-arrow" aria-hidden="true"></span>';
    fill(el, cfg, inst);
    return el;
  }

  async function fill(el, cfg, inst) {
    el.dataset.style = cfg.style || 'default';
    el.dataset.align = cfg.align || 'center';
    el.dataset.arrow = cfg.arrow || 'classic';
    el.dataset.size = cfg.size || 'md';
    el.dataset.fx = cfg.effect || 'fade';
    el.classList.toggle('og-tip-interactive', !!cfg.interactive);
    el.classList.toggle('og-tip-rich', !!(cfg.desc || cfg.image || cfg.footer || cfg.toolbar));
    const set = (k, v) => (v != null && v !== '' ? el.style.setProperty(k, v) : el.style.removeProperty(k));
    set('--og-tip-bg', cfg.color);
    set('--og-tip-fg', cfg.textColor);
    set('--og-tip-radius', cfg.radius != null ? len(cfg.radius) : null);
    set('--og-tip-max', cfg.maxWidth != null ? len(cfg.maxWidth) : null);
    set('--og-tip-glow', cfg.glow);

    const box = el.querySelector('.og-tip-box');
    let html = '';
    if (cfg.timer && cfg.duration > 0) html += '<div class="og-tip-timer"><span></span></div>';
    if (cfg.close && [].concat(cfg.close).includes('button')) html += '<button type="button" class="og-tip-x" aria-label="Close">×</button>';
    if (cfg.image) html += `<img class="og-tip-img" src="${esc(cfg.image)}" alt="">`;
    if (cfg.text) html += `<div class="og-tip-text">${esc(tr(cfg.text, inst))}</div>`;
    if (cfg.desc) html += `<div class="og-tip-desc">${tr(cfg.desc, inst)}</div>`;
    box.innerHTML = html;

    for (const [key, cls] of [['toolbar', 'og-tip-toolbar'], ['footer', 'og-tip-footer']]) {
      if (!cfg[key]) continue;
      const part = document.createElement('div');
      part.className = cls;
      box.appendChild(part);
      if (typeof cfg[key] === 'string') part.innerHTML = tr(cfg[key], inst);
      else if (cfg[key] instanceof Node) part.appendChild(cfg[key]);
      else await OG.core.render.node(cfg[key], part, inst);
    }
    return el;
  }

  function timer(el, ms) {
    const bar = el.querySelector('.og-tip-timer span');
    if (!bar) return;
    bar.style.animationDuration = ms + 'ms';
    bar.classList.remove('is-run');
    void bar.offsetWidth;
    bar.classList.add('is-run');
  }

  function place(el, pos) {
    el.dataset.side = pos.side;
    el.style.left = pos.x + 'px';
    el.style.top = pos.y + 'px';
    el.style.setProperty('--og-tip-arrow-at', pos.arrow + 'px');
  }

  return { build, fill, timer, place, esc };
})();
