OG.picker = OG.picker || {};

const _pkIco = (name) => (OG.icons && OG.icons.get(name)) || '';
const _pkImg = (it) => it && it.image
  ? `<img class="og-picker-img" src="${OG.picker.esc(it.image)}" alt="" loading="lazy">` : '';

OG.picker.renderControl = (p) => {
  const n   = p.node;
  const esc = OG.picker.esc;
  const sel = p.selectedItems();
  const inline = n.search === 'inline';
  const input  = inline
    ? `<input type="text" class="og-picker-input" autocomplete="off" spellcheck="false" placeholder="${esc(sel.length && p.display !== 'stack' ? '' : p.placeholder())}" value="${esc(p.query)}" aria-label="${esc(n.label || p.placeholder())}">`
    : '';
  let body = '';
  if (!n.multiple) {
    const it = sel[0];
    body = inline
      ? (it && !p.open ? `<span class="og-picker-single">${_pkImg(it)}<span class="og-picker-label">${esc(it.label)}</span></span>` : '') + input
      : (it ? `<span class="og-picker-single">${_pkImg(it)}<span class="og-picker-label">${esc(it.label)}</span></span>`
            : `<span class="og-picker-ph">${esc(p.placeholder())}</span>`);
  } else if (p.display === 'count') {
    const txt = !sel.length ? '' : (n.summary === 'items'
      ? sel.map(i => i.label).join(', ')
      : n.countLabel ? String(n.countLabel).split('{n}').join(sel.length)
      : p.t('core.picker.selected', '{n} seleccionados', { n: sel.length }));
    body = (txt ? `<span class="og-picker-summary">${esc(txt)}</span>` : (inline ? '' : `<span class="og-picker-ph">${esc(p.placeholder())}</span>`)) + input;
  } else if (p.display === 'stack') {
    body = inline ? input : `<span class="og-picker-ph">${esc(p.placeholder())}</span>`;
  } else {
    const cut  = n.maxTags && sel.length > n.maxTags ? n.maxTags : sel.length;
    const more = sel.length - cut;
    body = sel.slice(0, cut).map(it =>
      `<span class="og-picker-tag" data-value="${esc(it.value)}">${_pkImg(it)}<span>${esc(it.label)}</span>`
      + `<button type="button" class="og-picker-tag-x" data-remove="${esc(it.value)}" aria-label="${esc(p.t('core.picker.remove', 'Quitar'))} ${esc(it.label)}">${_pkIco('x')}</button></span>`).join('')
      + (more ? `<span class="og-picker-more">+${more}</span>` : '')
      + (inline ? input : (sel.length ? '' : `<span class="og-picker-ph">${esc(p.placeholder())}</span>`));
  }
  const clear = n.clearAll && sel.length && n.multiple
    ? `<button type="button" class="og-picker-clear" data-clear aria-label="${esc(p.t('core.picker.clear', 'Quitar todo'))}">${_pkIco('x')}</button>` : '';
  return `<div class="og-picker-values">${body}</div>${clear}<span class="og-picker-caret" aria-hidden="true">${_pkIco('chevron-down')}</span>`;
};

OG.picker.renderStack = (p) => {
  const esc = OG.picker.esc;
  return p.selectedItems().map(it =>
    `<div class="og-picker-stack-row" data-value="${esc(it.value)}">${_pkImg(it)}<span class="og-picker-stack-text">`
    + `<span class="og-picker-label">${esc(it.label)}</span>${it.desc ? `<span class="og-picker-desc">${esc(it.desc)}</span>` : ''}</span>`
    + `<button type="button" class="og-picker-tag-x" data-remove="${esc(it.value)}" aria-label="${esc(p.t('core.picker.remove', 'Quitar'))}">${_pkIco('x')}</button></div>`).join('');
};

OG.picker.renderList = (p) => {
  const n   = p.node;
  const esc = OG.picker.esc;
  const vis = p.visibleItems();
  const full = n.multiple && n.maxItems && p.selected.length >= n.maxItems;
  let html = '', group;
  vis.forEach((it, i) => {
    if (it.group && it.group !== group) {
      group = it.group;
      const all = n.multiple && n.groupSelect;
      html += `<li class="og-picker-group${all ? ' is-action' : ''}" role="presentation"${all ? ` data-group="${esc(group)}"` : ''}>${esc(group)}`
        + (all ? `<span class="og-picker-group-all">${p.items.filter(x => x.group === group && !x.disabled).every(x => p.isSelected(x.value))
          ? esc(p.t('core.picker.none', 'quitar todos')) : esc(p.t('core.picker.all', 'elegir todos'))}</span>` : '') + '</li>';
    }
    const on  = p.isSelected(it.value);
    const off = it.disabled || (full && !on);
    html += `<li class="og-picker-opt${on ? ' is-selected' : ''}${off ? ' is-disabled' : ''}${i === p.active ? ' is-active' : ''}"`
      + ` role="option" id="${p.uid}-o${i}" data-i="${i}" aria-selected="${on}"${off ? ' aria-disabled="true"' : ''}>`
      + (p.marker === 'check' ? `<span class="og-picker-box" aria-hidden="true">${on ? _pkIco('check') : ''}</span>` : '')
      + _pkImg(it)
      + `<span class="og-picker-text"><span class="og-picker-label">${OG.picker.highlight(it.label, p.query)}</span>`
      + (it.desc ? `<span class="og-picker-desc">${OG.picker.highlight(it.desc, p.query)}</span>` : '') + '</span>'
      + (p.marker === 'tick' && on ? `<span class="og-picker-tick" aria-hidden="true">${_pkIco('check')}</span>` : '')
      + '</li>';
  });
  const busy = p.srcBusy ? `<li class="og-picker-loading" role="presentation">${esc(p.t('core.picker.loading', 'Buscando…'))}</li>` : '';
  if (!vis.length) html = busy || `<li class="og-picker-empty" role="presentation">${esc(p.t('core.picker.empty', 'Sin resultados'))}</li>`;
  else html += busy;
  const search = n.search === true || n.search === 'list'
    ? `<div class="og-picker-search">${_pkIco('search')}<input type="text" class="og-picker-input" autocomplete="off" spellcheck="false"`
      + ` placeholder="${esc(p.t('core.picker.search', 'Buscar…'))}" value="${esc(p.query)}"></div>` : '';
  const more = p.src && !p.query && p.srcTotal > p.items.length
    ? p.t('core.picker.more', 'Mostrando {n} de {total} · escribe para buscar', { n: p.items.length, total: p.srcTotal }) : '';
  const foot = full ? `<div class="og-picker-foot">${esc(p.t('core.picker.max', 'Máximo {n}', { n: n.maxItems }))}</div>`
    : (more ? `<div class="og-picker-foot">${esc(more)}</div>` : '');
  const d = n.done ? (typeof n.done === 'object' ? n.done : { label: typeof n.done === 'string' ? n.done : '' }) : null;
  const done = d ? `<div class="og-picker-actions"><button type="button" class="og-btn og-btn-${esc(d.variant || 'primary')} og-btn-sm og-picker-done" data-done>`
    + `${esc(d.label || p.t('core.picker.done', 'OK'))}</button></div>` : '';
  return search + `<ul class="og-picker-list" role="listbox" id="${p.uid}-list"${n.multiple ? ' aria-multiselectable="true"' : ''}>${html}</ul>` + foot + done;
};
