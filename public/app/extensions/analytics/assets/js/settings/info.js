window.ogAnalyticsInfo = {
  async mount(inst, el) {
    const box = (el && el.querySelector('[data-oga-info]')) || document.querySelector('[data-oga-info]');
    if (!box) return;
    const t = key => inst.t('{{analytics.settings.info.' + key + '}}');
    let d;
    try {
      d = await window.ogAnalyticsApi.get(inst, 'settings/info');
    } catch (e) {
      box.innerHTML = `<p class="og-text-muted">${t('error')}</p>`;
      return;
    }
    const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const num = window.ogAnalyticsFormat.number(inst);
    const one = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 });
    const bytes = n => (n >= 1073741824 ? one.format(n / 1073741824) + ' GB' : n >= 1048576 ? one.format(n / 1048576) + ' MB' : one.format(n / 1024) + ' KB');
    const ago = sql => {
      if (!sql) return t('none');
      const s = Math.max(0, Math.round((Date.now() - new Date(sql.replace(' ', 'T') + 'Z').getTime()) / 1000));
      return t('ago').replace('%s', s < 120 ? s + ' s' : Math.round(s / 60) + ' min');
    };
    const section = (title, rows) => `<tr class="oga-info-head"><th colspan="2">${esc(title)}</th></tr>`
      + rows.map(([k, v]) => `<tr><td>${esc(k)}</td><td class="oga-info-v">${v}</td></tr>`).join('');

    const tr = d.traffic || {}, db = d.database || {}, da = d.data || {}, pr = d.processing || {}, su = d.setup || {};
    const ls = d.lists || {}, geo = ls.geo || {}, spam = ls.spam || {}, dev = ls.devices || {};
    const day = ts => window.ogAnalyticsFormat.date(inst, ts);
    const STORES = { woocommerce: 'WooCommerce', edd: 'Easy Digital Downloads', surecart: 'SureCart', memberpress: 'MemberPress' };
    const next = ts => (ts ? t('next_from').replace('%s', day(ts)) : t('next_cycle'));
    const priv = (d.privacy || []).map(([key, ok, n]) => `<li class="${ok ? 'is-ok' : 'is-off'}"><span aria-hidden="true">${ok ? '✓' : '!'}</span>`
      + `${esc(t(key + (ok ? '' : '_off')).replace('%s', num.format(n || 0)))}</li>`).join('');
    const allOk = (d.privacy || []).every(p => p[1]);
    const privacy = priv ? `<div class="og-card og-card-static oga-info-card oga-privacy"><h3>${esc(t('privacy'))}</h3>`
      + `<ul class="oga-privacy-list">${priv}</ul><p class="oga-privacy-note">${esc(t(allOk ? 'privacy_all' : 'privacy_some'))}</p></div>` : '';
    box.innerHTML = privacy + `<div class="og-card og-card-static oga-info-card"><table class="og-table og-table-flat"><tbody>${[
      section(t('traffic'), [
        [t('avg_day'), num.format(tr.avg_day || 0)],
        [t('max_day'), tr.max_day_date ? num.format(tr.max_day) + ' · ' + esc(tr.max_day_date) : t('none')],
        [t('peak_hour'), tr.peak_hour ? num.format(tr.peak_hour) + ' · ' + esc(tr.peak_hour_at) : t('none')],
        [t('mode'), `<span class="oga-info-wrap">${esc(t('mode_' + (pr.mode || 'balanced')))}</span>`],
      ]),
      section(t('database'), [
        [t('db_total'), '<strong>' + bytes(db.total || 0) + '</strong>'],
        [t('db_detail'), bytes(db.detail || 0)],
        [t('db_summaries'), bytes(db.summaries || 0)],
      ]),
      section(t('data'), [
        [t('detail_since'), esc(da.detail_since || t('none'))],
        [t('summary_days'), num.format(da.summary_days || 0) + (da.summary_since ? ' · ' + esc(da.summary_since) : '')],
      ]),
      section(t('processing'), [
        [t('queue'), num.format(pr.queue_lines || 0)],
        [t('last_cycle'), ago(pr.last_cycle)],
        [t('next_in'), t('seconds').replace('%s', num.format(pr.next_in || 0))],
      ]),
      section(t('setup'), [
        [t('plugin_version'), esc(su.plugin_version)],
        [t('timezone'), esc(su.timezone)],
        [t('ghost_mode'), su.ghost_mode ? t('on') : t('off')],
        [t('installed_on'), su.journey ? esc(day(Date.parse(su.journey.installed_at.replace(' ', 'T') + 'Z') / 1000)) + ' · ' + esc(t('days_ago').replace('%s', num.format(su.journey.day))) : t('none')],
        [t('store'), su.journey && su.journey.store ? esc(STORES[su.journey.store] || su.journey.store) : t('none')],
        [t('endpoint'), su.endpoint ? `<code class="oga-info-wrap oga-info-url">${esc(su.endpoint)}</code>` : t('none')],
      ]),
      section(t('lists'), [
        [t('geo'), geo.installed ? esc(day(geo.updated_at)) + ' · ' + esc(next(geo.next_at)) : t('missing')],
        [t('spam'), `${num.format(spam.count || 0)} ${esc(t('domains'))} · ${esc(t(spam.copy === 'download' ? 'spam_download' : 'spam_plugin'))}`
          + ` · <a href="#" data-oga-spam-list>${esc(t('view_list'))}</a>`],
        [t('spam_updated'), (spam.changed_at ? esc(day(spam.changed_at)) : t('none'))
          + (spam.auto && spam.checked_at && day(spam.checked_at) !== day(spam.changed_at) ? ' ' + esc(t('checked_on').replace('%s', day(spam.checked_at))) : '')
          + ' · ' + esc(spam.auto ? next(spam.next_at) : t('spam_release'))
          + (spam.error ? `<br><span class="oga-info-error">${esc(t('spam_error'))}</span>` : '')],
        ...(dev.auto || dev.version ? [[t('devices'), dev.version
          ? `${num.format(dev.browsers || 0)} ${esc(t('browsers'))} · ${num.format(dev.os || 0)} ${esc(t('systems'))} · ${esc(day(dev.changed_at))}`
            + (dev.auto ? ' · ' + esc(next(dev.next_at)) : '')
          : esc(t('devices_basic'))
          + (dev.error ? `<br><span class="oga-info-error">${esc(t('devices_error'))}</span>` : '')]] : []),
      ]),
    ].join('')}</tbody></table></div>`;
  },
};
