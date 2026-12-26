window.ogAnalyticsDiagnose = (() => {
  const ICON = { ok: '✓', warn: '!', error: '✕', info: 'i' };
  const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const fill = (str, args) => { let i = 0; return String(str).replace(/%(\d+)\$s|%s/g, (m, n) => String(args[n ? n - 1 : i++] ?? '')); };

  function ignoredBrowser() {
    try { return window.localStorage.getItem('og_analytics_ignore') === '1'; } catch (e) { return false; }
  }

  async function mount(inst, el) {
    const box = (el && el.querySelector('[data-oga-diag]')) || document.querySelector('[data-oga-diag]');
    if (!box) return;
    const t = key => inst.t('{{analytics.tools.diagnose.' + key + '}}');
    box.innerHTML = `<p class="og-text-muted">${esc(t('loading'))}</p>`;
    let d;
    try {
      d = await window.ogAnalyticsApi.get(inst, 'tools/diagnose');
    } catch (e) {
      box.innerHTML = `<p class="og-text-muted">${esc(t('error'))}</p>`;
      return;
    }
    if (!box.isConnected) return;
    const num = window.ogAnalyticsFormat.number(inst);
    const now = Date.now() / 1000;
    const dur = s => (s < 3600 ? fill(t('min'), [Math.max(1, Math.round(s / 60))]) : s < 172800 ? fill(t('hours'), [Math.round(s / 3600)]) : fill(t('days'), [Math.round(s / 86400)]));
    const day = ts => window.ogAnalyticsFormat.date(inst, ts);
    const sqlTs = sql => Date.parse(String(sql).replace(' ', 'T') + 'Z') / 1000;

    const text = (c) => {
      const x = c.data || {};
      const key = c.id + '_' + c.status;
      switch (c.id) {
        case 'tracker':
          if (c.status === 'warn' && x.reason === 'stale') return fill(t(x.days != null ? 'tracker_warn_stale' : 'tracker_warn_stale_nodays'), [x.url, x.days]);
          if (c.status === 'warn') return fill(t(key + '_' + x.reason), [x.reason === 'delayed' ? x.type : x.reason === 'http' ? x.code : x.script]);
          if (c.status === 'error' && x.reason === 'script') return fill(t('tracker_error_script'), [x.code, x.script]);
          if (c.status === 'error' && x.reason === 'stale_dead') return fill(t('tracker_error_stale_dead'), [x.url]);
          return t(key);
        case 'endpoint': return c.status === 'warn' ? t('endpoint_warn_ajax') : fill(t(key), [x.url]);
        case 'state': return c.status === 'warn' ? t('state_warn_unreachable') : fill(t(key), [x.code]);
        case 'traffic':
          if (c.status === 'ok') return x.last_hit ? fill(t(key), [dur(now - x.last_hit)]) : t('traffic_ok_none');
          return c.status === 'error' ? fill(t(key), [dur(x.quiet_minutes * 60), num.format(Math.round(x.expected))]) : t(key);
        case 'cycle':
          if (c.status === 'ok') return x.last ? fill(t(key), [dur(now - x.last)]) : t('cycle_ok_never');
          return fill(t(key), [num.format(x.oldest_hours)]);
        case 'periodic': return fill(t(key), [(x.late || []).join(', ')]);
        case 'writable': return fill(t(key), [(x.dirs || []).join(', ')]);
        case 'cache': return fill(t(key), [(x.plugins || []).join(', ')]);
        case 'you': {
          const from = x.ip ? ' ' + fill(t('ip_from_' + (x.from || 'remote')), [x.ip]) : '';
          if (c.status === 'ok') return t(key) + from;
          const why = (x.why || []).map(w => (w === 'ip' ? fill(t('you_ip'), [x.ip]) : t('you_' + w))).join(' ');
          return fill(t('you_info'), [why]) + from;
        }
        case 'php': return fill(t(key), [x.version, x.memory]);
        case 'errors': {
          const last = x.last && x.last[0] ? day(sqlTs(x.last[0].time)) : '';
          if (c.status === 'ok') return t(key);
          return x.errors ? fill(t('errors_error'), [x.errors, x.warnings, last]) : fill(t('errors_warn'), [x.warnings, last]);
        }
        default: return t(key);
      }
    };

    const checks = (d.checks || []).map(c => {
      if (c.id !== 'you' || !ignoredBrowser()) return c;
      return { ...c, status: 'info', data: { ...c.data, why: [...((c.data && c.data.why) || []), 'browser'] } };
    });
    const count = s => checks.filter(c => c.status === s).length;
    const errors = count('error'), warns = count('warn');
    const summary = errors ? ['error', fill(t('summary_error'), [errors])] : warns ? ['warn', fill(t('summary_warn'), [warns])] : ['ok', t('summary_ok')];

    const rows = checks.map(c => `<li class="is-${esc(c.status)}"><span class="oga-diag-ico" aria-hidden="true">${ICON[c.status] || ''}</span>`
      + `<div><strong>${esc(t(c.id + '_label'))}</strong> <span class="oga-diag-tag">${esc(t('s_' + c.status))}</span>`
      + `<p>${esc(text(c))}</p></div></li>`).join('');

    const ex = d.excluded || {};
    const exRows = (ex.rows || []).map(r => `<tr><td>${esc(t('reason_' + r.reason))}</td><td>${num.format(r.today)}</td>`
      + `<td>${num.format(r.d7)}</td><td>${num.format(r.d30)}</td></tr>`).join('');
    const exTable = exRows
      ? `<div class="og-table-wrap"><table class="og-table og-table-flat"><thead><tr><th>${esc(t('ex_reason'))}</th><th>${esc(t('ex_today'))}</th><th>${esc(t('ex_7'))}</th>`
        + `<th>${esc(t('ex_30'))}</th></tr></thead><tbody>${exRows}</tbody></table></div>`
      : `<p class="og-text-muted">${esc(t('ex_none'))}</p>`;

    box.innerHTML = `<div data-oga-diag-consent></div><p class="oga-diag-intro">${esc(t('intro'))}</p>`
      + `<div class="oga-diag-bar"><p class="oga-diag-summary is-${summary[0]}">${esc(summary[1])}</p>`
      + `<button type="button" class="og-btn og-btn-outline" data-oga-diag-again>${esc(t('again'))}</button>`
      + `<button type="button" class="og-btn og-btn-primary" data-oga-diag-copy>${esc(t('copy'))}</button></div>`
      + `<div class="og-card og-card-static oga-diag-card"><ul class="oga-diag-list">${rows}</ul></div>`
      + `<div class="og-card og-card-static oga-diag-card oga-diag-ex"><h3>${esc(t('ex_title'))}</h3><p class="og-text-muted">${esc(t('ex_intro'))}`
      + (ex.since ? ' ' + esc(fill(t('ex_since'), [day(sqlTs(ex.since + ' 12:00:00'))])) : '') + `</p>${exTable}`
      + `<p class="oga-diag-note">${esc(t('ex_note'))}</p></div>`;

    box.querySelector('[data-oga-diag-again]').addEventListener('click', () => mount(inst, el));
    OG.core.render.node({ type: 'consent', where: 'diagnose' }, box.querySelector('[data-oga-diag-consent]'), inst)
      .catch(e => console.warn('[OG Analytics] consent', e));
    box.querySelector('[data-oga-diag-copy]').addEventListener('click', () => copy(report(d, checks, text, t, ex)).then(
      () => OG.toast.success(t('copied')), () => OG.toast.error(t('copy_error'))));
  }

  function report(d, checks, text, t, ex) {
    const r = d.report || {};
    const out = [
      'OG Analytics — ' + t('title') + ' — ' + new Date().toISOString().slice(0, 16).replace('T', ' ') + ' UTC',
      `plugin ${r.plugin} · framework ${r.framework} · WordPress ${r.wordpress} · PHP ${r.php} · ${r.timezone} · ${r.mode}${r.ghost ? ' · ghost' : ''}`,
      '',
      ...checks.map(c => `[${c.status.toUpperCase()}] ${c.id} — ${text(c)}`),
    ];
    const log = (checks.find(c => c.id === 'errors') || {}).data;
    if (log && log.last && log.last.length) {
      out.push('', 'log:', ...log.last.map(e => `${e.time} ${e.level} ${e.module} — ${e.message}`));
    }
    if (ex.rows && ex.rows.length) {
      out.push('', 'excluded (today / 7d / 30d):', ...ex.rows.map(x => `${x.reason}: ${x.today} / ${x.d7} / ${x.d30}`));
    }
    return out.join('\n');
  }

  function copy(str) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(str);
    return new Promise((resolve, reject) => {
      const ta = document.createElement('textarea');
      ta.value = str;
      ta.setAttribute('readonly', '');
      ta.style.cssText = 'position:fixed;top:-1000px;opacity:0';
      document.body.appendChild(ta);
      ta.select();
      let ok = false;
      try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      ta.remove();
      if (ok) resolve(); else reject(new Error('copy'));
    });
  }

  return { mount };
})();
