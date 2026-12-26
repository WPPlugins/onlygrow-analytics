OG.picker = OG.picker || {};

OG.picker.esc = (s) => String(s == null ? '' : s)
  .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

OG.picker.fold = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

OG.picker.matches = (item, q) => {
  const words = OG.picker.fold(q).split(/\s+/).filter(Boolean);
  if (!words.length) return true;
  const hay = OG.picker.fold(item.label + ' ' + (item.desc || '') + ' ' + item.value);
  return words.every(w => hay.includes(w));
};

OG.picker.highlight = (label, q) => {
  const text  = String(label == null ? '' : label);
  const words = OG.picker.fold(q).split(/\s+/).filter(Boolean);
  if (!words.length) return OG.picker.esc(text);
  const folded = OG.picker.fold(text);
  const marks  = new Array(text.length).fill(false);
  for (const w of words) {
    let i = folded.indexOf(w);
    while (i !== -1) { for (let k = i; k < i + w.length; k++) marks[k] = true; i = folded.indexOf(w, i + w.length); }
  }
  let out = '', open = false;
  for (let i = 0; i < text.length; i++) {
    if (marks[i] && !open) { out += '<mark>'; open = true; }
    if (!marks[i] && open) { out += '</mark>'; open = false; }
    out += OG.picker.esc(text[i]);
  }
  return out + (open ? '</mark>' : '');
};

OG.picker.CONTINENTS = {
  '002': 'DZ AO BJ BW BF BI CV CM CF TD KM CG CD CI DJ EG GQ ER SZ ET GA GM GH GN GW KE LS LR LY MG MW ML MR MU YT MA MZ NA NE NG RE RW SH ST SN SC SL SO ZA SS SD TZ TG TN UG EH ZM ZW',
  '019': 'AI AG AR AW BS BB BZ BM BO BQ BR VG CA KY CL CO CR CU CW DM DO EC SV FK GF GL GD GP GT GY HT HN JM MQ MX MS NI PA PY PE PR BL KN LC MF PM VC SX SR TT TC US UY VE VI UM',
  '142': 'AF AM AZ BH BD BT BN KH CN CY GE HK IN ID IR IQ IL JP JO KZ KW KG LA LB MO MY MV MN MM NP KP OM PK PS PH QA SA SG KR LK SY TW TJ TH TL TR TM AE UZ VN YE IO',
  '150': 'AX AL AD AT BY BE BA BG HR CZ DK EE FO FI FR DE GI GR GG HU IS IE IM IT JE XK LV LI LT LU MT MD MC ME NL MK NO PL PT RO RU SM RS SK SI ES SJ SE CH UA GB VA',
  '009': 'AS AU CK FJ PF GU KI MH FM NR NC NZ NU NF MP PW PG PN WS SB TK TO TV VU WF CX CC',
  '010': 'AQ BV GS HM TF'
};
OG.picker.CONTINENT_NAMES = {
  en: { '002': 'Africa', '019': 'Americas', '142': 'Asia', '150': 'Europe', '009': 'Oceania', '010': 'Antarctica' },
  es: { '002': 'África', '019': 'América', '142': 'Asia', '150': 'Europa', '009': 'Oceanía', '010': 'Antártida' },
};
OG.picker.continentName = (m49, lang) => {
  const names = OG.picker.CONTINENT_NAMES[String(lang || 'en').slice(0, 2)] || OG.picker.CONTINENT_NAMES.en;
  return names[m49] || m49;
};

OG.picker.regionName = (code, lang, fallback) => {
  try { const n = new Intl.DisplayNames([lang || 'en'], { type: 'region' }).of(code); return n && n !== code ? n : (fallback || code); }
  catch (e) { return fallback || code; }
};

OG.picker.countries = (lang, only, groupBy) => {
  const items = [];
  for (const [m49, codes] of Object.entries(OG.picker.CONTINENTS)) {
    const group = groupBy === 'continent' ? OG.picker.continentName(m49, lang) : null;
    for (const code of codes.split(' ')) {
      if (only && !only.includes(code)) continue;
      items.push({ value: code, label: OG.picker.regionName(code, lang, code), group });
    }
  }
  const coll = new Intl.Collator(lang || 'en');
  return items.sort((a, b) => (groupBy ? coll.compare(a.group, b.group) : 0) || coll.compare(a.label, b.label));
};

OG.picker.normalize = (node, lang, resolve) => {
  let raw = [];
  if (node.countries) {
    raw = OG.picker.countries(lang, Array.isArray(node.countries) ? node.countries : null, node.groupBy);
  } else {
    for (const o of (node.options || [])) {
      if (o && Array.isArray(o.options)) o.options.forEach(i => raw.push(Object.assign({}, i, { group: o.group || o.label })));
      else raw.push(o);
    }
  }
  return raw.map((o) => {
    const it = typeof o === 'object' ? o : { value: o, label: o };
    const value = String(it.value);
    let image = it.image || null;
    if (!image && node.image) image = node.image.split('{value}').join(value).split('{lower}').join(value.toLowerCase());
    if (image && resolve && !/^(https?:|\/|data:)/.test(image)) image = resolve(image);
    return { value, label: it.label != null ? String(it.label) : value, desc: it.desc || '', image,
             group: it.group || null, disabled: !!it.disabled };
  });
};
