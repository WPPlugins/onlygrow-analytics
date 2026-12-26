window.ogAnalyticsHistory = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const fill = (str, args) => { let i = 0; return String(str).replace(/%(\d+)\$s|%s/g, (m, n) => String(args[n ? n - 1 : i++] ?? '')); };

  async function mount(inst, el) {
    const box = (el && el.querySelector('[data-oga-history]')) || document.querySelector('[data-oga-history]');
    if (!box) return;
    const t = key => inst.t('{{analytics.tools.history.' + key + '}}');
    const num = window.ogAnalyticsFormat.number(inst);
    const day = d => window.ogAnalyticsFormat.date(inst, Date.parse(d + 'T12:00:00Z') / 1000);
    const at = ts => window.ogAnalyticsFormat.date(inst, ts);

    const paint = async () => {
      let d;
      try {
        d = await window.ogAnalyticsApi.get(inst, 'tools/history');
      } catch (e) {
        box.classList.remove('is-loading');
        box.removeAttribute('aria-busy');
        box.classList.add('is-empty');
        box.innerHTML = `<div class="og-alert og-alert-error oga-history-empty">${esc(t('error'))}</div>`;
        return;
      }
      if (!box.isConnected) return;
      box.classList.remove('is-loading');
      box.removeAttribute('aria-busy');
      const list = d.sources || [];
      if (!list.length) {
        box.classList.add('is-empty');
        box.innerHTML = `<div class="og-alert og-alert-info oga-history-empty"><strong>${esc(t('none_title'))}</strong><br>${esc(t('none'))}</div>`;
        return;
      }
      box.classList.remove('is-empty');
      const n = (key, count, rest) => fill(t(count === 1 ? key + '_one' : key), [num.format(count), ...rest]);
      box.innerHTML = list.map(s => {
        const data = n('days', daysBetween(s.from, s.to), [day(s.from), day(s.to)]);
        const can = s.pending > 0 ? n('days_to', s.pending, [day(s.import_to)]) : t(s.imported ? 'all_done' : 'nothing');
        const status = s.imported ? n('imported', s.imported.days, [at(s.imported.at)]) : t('not_yet');
        const actions = (s.pending > 0 ? `<button type="button" class="og-btn og-btn-sm og-btn-primary" data-oga-import="${esc(s.slug)}" data-name="${esc(s.name)}">${esc(t(s.imported ? 'again' : 'import'))}</button>` : '')
          + (s.imported ? `<button type="button" class="og-btn og-btn-sm og-btn-outline" data-oga-undo="${esc(s.slug)}">${esc(t('undo'))}</button>` : '');
        return `<div class="oga-history-row"><div class="oga-history-info"><p class="oga-history-name">${esc(s.name)}</p>
          <p class="oga-history-meta">${esc(t('col_data'))}: ${esc(data)}<br>${esc(t('col_import'))}: ${esc(can)}<br>
          <span class="oga-history-status${s.imported ? ' is-done' : ''}">${esc(status)}</span></p></div>
          <div class="oga-history-actions">${actions}</div></div>`;
      }).join('');
    };

    box.addEventListener('click', async (e) => {
      const imp = e.target.closest('[data-oga-import]');
      const und = e.target.closest('[data-oga-undo]');
      if (imp && !imp.disabled) {
        await run(inst, imp.dataset.ogaImport, imp.dataset.name, t, num, box);
        await paint();
      } else if (und && !und.disabled) {
        if (!und.dataset.armed) {
          und.dataset.armed = '1';
          und.textContent = t('undo_confirm');
          setTimeout(() => { if (und.isConnected) { delete und.dataset.armed; und.textContent = t('undo'); } }, 4000);
          return;
        }
        und.disabled = true;
        try {
          const r = await window.ogAnalyticsApi.post(inst, 'tools/history/undo', { source: und.dataset.ogaUndo });
          OG.toast.success(fill(t('undone'), [num.format(r.days || 0)]), { inst });
        } catch (err) {
          OG.toast.error(t('fail'), { inst });
        }
        await paint();
      }
    });
    await paint();
  }

  async function run(inst, source, name, t, num, box) {
    box.querySelectorAll('button').forEach(b => { b.disabled = true; });
    const bar = OG.toast.progress(fill(t('importing'), [name]), { inst });
    let cursor = '';
    let written = 0;
    try {
      for (let guard = 0; guard < 500; guard++) {
        const r = await window.ogAnalyticsApi.post(inst, 'tools/history/run', { source, cursor });
        written += r.written || 0;
        if (r.total) bar.set(Math.round(100 * (r.done || 0) / r.total), fill(t('progress'), [name, num.format(r.done || 0), num.format(r.total)]));
        if (!r.next) break;
        cursor = r.next;
      }
      bar.success(written ? fill(t('done'), [num.format(written), name]) : fill(t('done_none'), [name]));
    } catch (err) {
      bar.error(t('fail'));
    }
  }

  function daysBetween(a, b) {
    return Math.round((Date.parse(b + 'T12:00:00Z') - Date.parse(a + 'T12:00:00Z')) / 86400000) + 1;
  }

  return { mount };
})();
