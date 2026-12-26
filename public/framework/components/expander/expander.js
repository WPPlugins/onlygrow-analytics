OG.expander = (function () {
  const SEL  = 'textarea[data-og-expand]';
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
             + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
             + '<path d="M15 3h6v6"/><path d="M21 3l-7 7"/><path d="M9 21H3v-6"/><path d="M3 21l7-7"/></svg>';
  const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                              .replace(/</g, '&lt;').replace(/>/g, '&gt;');

  const api = { _open: [] };

  api._inst = function (ta) {
    if (ta._ogInst) return ta._ogInst;
    const all = Object.values(OG.instances || {});
    return all.find(i => i.el && i.el.contains(ta)) || all[0];
  };

  api._title = function (ta, inst) {
    if (ta.dataset.ogExpand) return ta.dataset.ogExpand;
    const lbl = ta.closest('.og-field') && ta.closest('.og-field').querySelector('.og-field-label');
    const txt = lbl ? lbl.textContent.replace('*', '').trim() : '';
    return txt || inst.t('{{core.expander.title}}');
  };

  api.scan = function (root, inst) {
    const r = root || document;
    if (r.matches && r.matches(SEL)) api.attach(r, inst);
    if (r.querySelectorAll) r.querySelectorAll(SEL).forEach(ta => api.attach(ta, inst));
  };

  api.attach = function (ta, inst) {
    if (inst) ta._ogInst = inst;
    if (ta.dataset.ogExpandOn) return;
    ta.dataset.ogExpandOn = '1';

    let wrap = ta.parentElement;
    if (!wrap || !wrap.classList.contains('og-expander-wrap')) {
      wrap = document.createElement('div');
      wrap.className = 'og-expander-wrap';
      ta.parentNode.insertBefore(wrap, ta);
      wrap.appendChild(ta);
    }

    const label = api._inst(ta).t('{{core.expander.open}}');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'og-expander-btn';
    btn.title = label;
    btn.setAttribute('aria-label', label);
    btn.innerHTML = ICON;
    btn.addEventListener('click', () => api.open(ta));
    wrap.appendChild(btn);
  };

  api.open = async function (ta, inst) {
    const i   = inst || api._inst(ta);
    const max = ta.maxLength > 0 ? ta.maxLength : 0;

    const entry = await OG.openModal({
      inst: i,
      title: api._title(ta, i),
      size: 'lg',
      focus: '.og-expander-input',
      html: '<div class="og-expander-box">'
          + '<textarea class="og-input og-expander-input"'
          + (max ? ' maxlength="' + max + '"' : '')
          + (ta.placeholder ? ' placeholder="' + esc(ta.placeholder) + '"' : '')
          + '></textarea>'
          + (max ? '<div class="og-expander-meta"><span class="og-expander-count"></span></div>' : '')
          + '</div>',
      footer: { right: [
        { type: 'button', label: i.t('{{common.cancel}}'), variant: 'ghost',   close: true },
        { type: 'button', label: i.t('{{common.save}}'),   variant: 'primary', default: true,
          onClick: 'OG.expander.save' }
      ] }
    });

    const box = entry.layer.querySelector('.og-expander-input');
    box.value = ta.value || '';
    api._open.push({ ta, entry, box });
    entry.layer.addEventListener('og:modal:close',
      () => { api._open = api._open.filter(s => s.entry !== entry); });

    if (max) {
      const out = entry.layer.querySelector('.og-expander-count');
      const upd = () => {
        const n = box.value.length;
        out.textContent = i.t('{{core.expander.count}}', { n, max })
          + (n >= max ? ' · ' + i.t('{{core.expander.limit}}') : '');
        out.classList.toggle('is-limit', n >= max);
      };
      box.addEventListener('input', upd);
      upd();
    }

    box.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); api.save(); }
    });

    try { box.setSelectionRange(box.value.length, box.value.length); } catch (e) {  }
    return entry;
  };

  api.save = function () {
    const s = api._open[api._open.length - 1];
    if (!s) return;
    s.ta.value = s.box.value;
    s.ta.dispatchEvent(new Event('input',  { bubbles: true }));
    s.ta.dispatchEvent(new Event('change', { bubbles: true }));
    OG.modal.close(s.entry);
  };

  return api;
})();
