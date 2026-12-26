(function () {
  var cfg = window.onlygrowFarewell;
  if (!cfg || !cfg.plugins) return;

  var dialog, current;

  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    for (var k in attrs || {}) n.setAttribute(k, attrs[k]);
    if (text) n.textContent = text;
    return n;
  }

  function build() {
    dialog = el('dialog', { 'class': 'og-farewell', 'aria-labelledby': 'og-farewell-title' });
    var close = el('button', { type: 'button', 'class': 'og-farewell-close', autofocus: '' });
    close.appendChild(el('span', { 'class': 'screen-reader-text' }, cfg.t.close));
    close.addEventListener('click', function () { dialog.close(); });
    dialog.appendChild(close);
    var form = el('form', { method: 'dialog' });
    form.appendChild(el('h2', { id: 'og-farewell-title' }, cfg.t.title));
    form.appendChild(el('p', { 'class': 'og-farewell-intro' }));
    var list = el('div', { 'class': 'og-farewell-reasons', role: 'radiogroup' });
    cfg.reasons.forEach(function (r) {
      var label = el('label', { 'class': 'og-farewell-reason' });
      var input = el('input', { type: 'radio', name: 'reason', value: r.id });
      label.appendChild(input);
      label.appendChild(el('span', {}, r.label));
      list.appendChild(label);
      if (r.ask) {
        var ask = el('textarea', { 'class': 'og-farewell-ask', name: 'details_' + r.id, rows: '2', maxlength: '1000', placeholder: r.ask });
        ask.hidden = true;
        list.appendChild(ask);
      }
    });
    form.appendChild(list);
    form.appendChild(el('p', { 'class': 'og-farewell-error', role: 'alert' }));
    var actions = el('div', { 'class': 'og-farewell-actions' });
    var skip = el('a', { 'class': 'button og-farewell-skip', href: '#' }, cfg.t.skip);
    var send = el('button', { type: 'submit', 'class': 'button button-primary og-farewell-send', value: 'send' }, cfg.t.send);
    actions.appendChild(skip);
    actions.appendChild(send);
    form.appendChild(actions);
    form.appendChild(el('p', { 'class': 'og-farewell-sent' }, cfg.t.sent));
    dialog.appendChild(form);
    document.body.appendChild(dialog);

    list.addEventListener('change', function (e) {
      if (e.target.name !== 'reason') return;
      dialog.querySelector('.og-farewell-error').textContent = '';
      list.querySelectorAll('.og-farewell-ask').forEach(function (t) {
        t.hidden = t.name !== 'details_' + e.target.value;
        if (!t.hidden) t.focus();
      });
    });
    skip.addEventListener('click', function (e) { e.preventDefault(); leave(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); submit(form, send); });
    dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
  }

  function leave() {
    if (current) window.location.href = current.href;
  }

  function submit(form, send) {
    var picked = form.querySelector('input[name="reason"]:checked');
    if (!picked) {
      dialog.querySelector('.og-farewell-error').textContent = cfg.t.pick;
      return;
    }
    var details = form.querySelector('[name="details_' + picked.value + '"]');
    var body = new FormData();
    body.append('action', cfg.action);
    body.append('nonce', cfg.nonce);
    body.append('plugin', current.slug);
    body.append('reason', picked.value);
    body.append('details', details ? details.value : '');
    send.disabled = true;
    send.textContent = cfg.t.sending;
    var done = false;
    var go = function () { if (!done) { done = true; leave(); } };
    setTimeout(go, 7000);
    fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(go, go);
  }

  function open(link, plugin) {
    if (!dialog) build();
    current = { href: link.href, slug: plugin.slug };
    var form = dialog.querySelector('form');
    form.reset();
    form.querySelectorAll('.og-farewell-ask').forEach(function (t) { t.hidden = true; });
    dialog.querySelector('.og-farewell-error').textContent = '';
    var send = dialog.querySelector('.og-farewell-send');
    send.disabled = false;
    send.textContent = cfg.t.send;
    dialog.querySelector('.og-farewell-intro').textContent = cfg.t.intro.replace('{plugin}', plugin.name);
    dialog.showModal();
    dialog.querySelector('.og-farewell-close').focus();
  }

  document.addEventListener('click', function (e) {
    var link = e.target.closest && e.target.closest('tr[data-plugin] .deactivate a');
    if (!link) return;
    var plugin = cfg.plugins[link.closest('tr').getAttribute('data-plugin')];
    if (!plugin) return;
    e.preventDefault();
    open(link, plugin);
  });
})();
