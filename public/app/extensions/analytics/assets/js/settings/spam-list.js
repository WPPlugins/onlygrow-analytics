window.ogAnalyticsSpamList = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  async function open(inst) {
    const t = key => inst.t('{{analytics.settings.spam.' + key + '}}');
    const entry = await OG.openModal({
      inst, size: 'md', title: t('title'),
      html: '<div class="oga-spam is-loading" data-oga-spam><p class="og-text-muted">' + esc(t('loading')) + '</p></div>',
    });
    const box = entry && entry.layer && entry.layer.querySelector('[data-oga-spam]');
    if (!box) return;
    let d;
    try {
      d = await window.ogAnalyticsApi.get(inst, 'settings/spam-list');
    } catch (e) {
      box.innerHTML = '<p class="og-text-muted">' + esc(t('error')) + '</p>';
      return;
    }
    const num = window.ogAnalyticsFormat.number(inst);
    const date = ts => (ts ? window.ogAnalyticsFormat.date(inst, ts) : t('never'));
    const all = d.domains || [];
    const meta = [
      [t('count'), num.format(all.length)],
      [t('copy'), t(d.copy === 'download' ? 'copy_download' : 'copy_plugin')],
      [t('changed'), date(d.changed_at)],
      ...(d.auto ? [[t('checked'), date(d.checked_at)]] : []),
      [t('next'), !d.auto ? t('next_release') : d.next_at ? t('next_from').replace('%s', date(d.next_at)) : t('next_cycle')],
    ];
    if (d.error) meta.push([t('last_error'), esc(d.error)]);

    box.classList.remove('is-loading');
    box.innerHTML = `
      <p class="oga-spam-intro">${t('intro')}</p>
      ${d.enabled ? '' : `<p class="oga-spam-off">${esc(t('disabled'))}</p>`}
      <table class="og-table og-table-flat oga-spam-meta"><tbody>
        ${meta.map(([k, v]) => `<tr><td>${esc(k)}</td><td>${v}</td></tr>`).join('')}
      </tbody></table>
      <input type="search" class="og-input oga-spam-search" placeholder="${esc(t('search'))}" data-oga-spam-q>
      <p class="oga-spam-n" data-oga-spam-n></p>
      <pre class="oga-spam-list" data-oga-spam-rows></pre>`;

    const rows = box.querySelector('[data-oga-spam-rows]');
    const n = box.querySelector('[data-oga-spam-n]');
    const paint = (q) => {
      const hit = q ? all.filter(x => x.includes(q)) : all;
      rows.textContent = hit.join('\n') || t('no_match');
      n.textContent = (q ? t('matches') : t('showing')).replace('%s', num.format(hit.length));
    };
    box.querySelector('[data-oga-spam-q]').addEventListener('input', e => paint(e.target.value.trim().toLowerCase()));
    paint('');
  }

  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('[data-oga-spam-list]');
    if (!a) return;
    e.preventDefault();
    const root = a.closest('.og-instance');
    const inst = Object.values(OG.instances || {}).find(i => i.el === root);
    if (inst) open(inst);
  });

  return { open };
})();
