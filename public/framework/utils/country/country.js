(function () {
  if (window.OG && OG.country) return;

  const DIAL = {
    '591': 'BO', '592': 'GY', '593': 'EC', '594': 'GF', '595': 'PY', '597': 'SR', '598': 'UY',
    '501': 'BZ', '502': 'GT', '503': 'SV', '504': 'HN', '505': 'NI', '506': 'CR', '507': 'PA',
    '509': 'HT', '351': 'PT', '350': 'GI',
    '51': 'PE', '52': 'MX', '53': 'CU', '54': 'AR', '55': 'BR', '56': 'CL', '57': 'CO', '58': 'VE',
    '34': 'ES', '39': 'IT', '33': 'FR', '49': 'DE', '44': 'GB', '41': 'CH', '31': 'NL', '32': 'BE',
    '1': 'US'
  };

  const PREFIJOS = Object.keys(DIAL).sort((a, b) => b.length - a.length);

  OG.country = {
    flag(code) {
      const cc = String(code || '').trim().toUpperCase();
      if (!/^[A-Z]{2}$/.test(cc)) return '';
      return String.fromCodePoint(...[...cc].map(ch => 0x1F1E6 + ch.charCodeAt(0) - 65));
    },

    fromPhone(number) {
      const n = String(number || '').replace(/\D+/g, '');
      if (!n) return '';
      for (const p of PREFIJOS) {
        if (n.startsWith(p)) return DIAL[p];
      }
      return '';
    },

    flagOfPhone(number) {
      return OG.country.flag(OG.country.fromPhone(number));
    }
  };
})();
