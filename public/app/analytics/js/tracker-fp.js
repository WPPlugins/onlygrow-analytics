(function () {
  'use strict';

  async function canvas_fingerprint() {
    try {
      const canvas_element = document.createElement('canvas');
      const context        = canvas_element.getContext('2d');
      context.textBaseline = 'top';
      context.font         = '14px Arial';
      context.fillStyle    = '#f60';
      context.fillRect(0, 0, 100, 50);
      context.fillStyle    = '#069';
      context.fillText('Analytics Core', 2, 15);
      context.fillStyle    = 'rgba(102, 204, 0, 0.7)';
      context.fillText('Fingerprint', 4, 35);
      return canvas_element.toDataURL().slice(-50);
    } catch (error) {
      return 'unsupported';
    }
  }

  function webgl_fingerprint() {
    try {
      const canvas_element = document.createElement('canvas');
      const webgl_context  = canvas_element.getContext('webgl') || canvas_element.getContext('experimental-webgl');
      if (!webgl_context) return 'unsupported';
      const debug_info = webgl_context.getExtension('WEBGL_debug_renderer_info');
      if (debug_info) {
        return webgl_context.getParameter(debug_info.UNMASKED_VENDOR_WEBGL) + '~' +
               webgl_context.getParameter(debug_info.UNMASKED_RENDERER_WEBGL);
      }
      return 'supported';
    } catch (error) {
      return 'unsupported';
    }
  }

  function hash(string) {
    let hash_value = 0;
    for (let i = 0; i < string.length; i++) {
      hash_value = ((hash_value << 5) - hash_value) + string.charCodeAt(i);
      hash_value = hash_value & hash_value;
    }
    return Math.abs(hash_value).toString(36);
  }

  window.ogAnalyticsFp = {
    async print() {
      return hash([
        screen.width, screen.height, screen.colorDepth,
        navigator.language, navigator.platform, navigator.hardwareConcurrency || 0,
        new Date().getTimezoneOffset(), await canvas_fingerprint(), webgl_fingerprint()
      ].join('|'));
    },

    cookie(key, value, days) {
      if (value !== undefined) {
        const expiry_date = new Date(Date.now() + days * 864e5);
        document.cookie = `${key}=${value};expires=${expiry_date.toUTCString()};path=/;SameSite=Lax`;
        return value;
      }
      const match = document.cookie.match(new RegExp('(^| )' + key + '=([^;]+)'));
      return match ? match[2] : null;
    },
  };
})();
