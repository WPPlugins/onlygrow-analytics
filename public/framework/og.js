(function () {
  if (window.OG) return;

  var me   = (document.currentScript && document.currentScript.src) || '';
  var base = me.replace(/og\.js(\?.*)?$/, '');

  var isDev = /localhost|127\.0\.0\.1|\.test$|\.local$/.test(location.hostname);

  window.OG = {
    base:      base,
    dev:       isDev,
    version:   isDev ? 'dev-' + Date.now() : (window.OG_VERSION || '1.0.0'),
    instances: {},
    core:      {},
    _ready:    false
  };

  var files = [
    'core/loader.js',
    'core/i18n.js',
    'core/render.js',
    'core/components.js',
    'core/layout.js',
    'core/nav.js',
    'core/router.js',
    'core/cache.js',
    'core/http.js',
    'core/auth.js',
    'core/hooks.js',
    'core/site-setup.js',
    'core/instance.js'
  ];

  function load(src) {
    return new Promise(function (res, rej) {
      var s = document.createElement('script');
      s.src = src + '?v=' + OG.version;
      s.onload = res;
      s.onerror = function () { rej(new Error('No se pudo cargar el núcleo: ' + src)); };
      document.head.appendChild(s);
    });
  }

  (async function () {
    try {
      for (var i = 0; i < files.length; i++) await load(base + files[i]);
      OG._ready = true;
      OG._drain();
    } catch (e) {
      console.error('[OG]', e);
    }
  })();
})();
