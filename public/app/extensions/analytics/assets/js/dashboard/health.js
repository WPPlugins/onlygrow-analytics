window.ogAnalyticsHealth = {
  async mount(inst, box) {
    const t = key => inst.t('{{analytics.dashboard.health.' + key + '}}');
    const d = key => inst.t('{{analytics.tools.diagnose.' + key + '}}');
    const fill = (str, args) => { let i = 0; return String(str).replace(/%(\d+)\$s|%s/g, (m, n) => String(args[n ? n - 1 : i++] ?? '')); };
    const dur = s => (s < 3600 ? fill(d('min'), [Math.max(1, Math.round(s / 60))]) : s < 172800 ? fill(d('hours'), [Math.round(s / 3600)]) : fill(d('days'), [Math.round(s / 86400)]));
    let h;
    try { h = await window.ogAnalyticsApi.get(inst, 'stats/health'); } catch (e) { return; }
    if (!box.isConnected || !h || !['stopped', 'behind', 'paused'].includes(h.state)) return;
    const num = window.ogAnalyticsFormat.number(inst);
    const msg = h.state === 'paused' ? t('paused')
      : h.state === 'stopped' ? fill(t('stopped'), [dur(h.quiet_minutes * 60), num.format(Math.round(h.expected))])
      : fill(t('behind'), [num.format(h.oldest_queue_hours)]);
    const link = h.state === 'paused' ? ['#/track', t('action_paused')] : ['#/diagnose', t('action')];
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    box.innerHTML = `<div class="og-alert og-alert-${h.state === 'stopped' ? 'error' : 'warning'} oga-health" role="alert">`
      + `<p>${esc(msg)}</p><a href="${link[0]}">${esc(link[1])} →</a></div>`;
    box.hidden = false;
  },
};
