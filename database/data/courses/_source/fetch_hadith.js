// Hadith in Arabic, English and Urdu from the open hadith-api dataset
// (github.com/fawazahmed0/hadith-api), matched by the Arabic number that
// sunnah.com uses in its links (sunnah.com/<collection>:<number>).
const fs = require('fs');
const want = process.argv.slice(2); // e.g. bukhari:5027 muslim:804
const cache = {};
async function edition(name) {
  if (!cache[name]) {
    const r = await fetch(`https://cdn.jsdelivr.net/gh/fawazahmed0/hadith-api@1/editions/${name}.min.json`);
    if (!r.ok) throw new Error(name + ' ' + r.status);
    cache[name] = await r.json();
  }
  return cache[name];
}
(async () => {
  const out = {};
  for (const w of want) {
    const [col, num] = w.split(':');
    const row = { key: w, sunnah_url: `https://sunnah.com/${col}:${num}` };
    for (const lang of ['eng', 'ara', 'urd']) {
      try {
        const ed = await edition(`${lang}-${col}`);
        const cands = ed.hadiths.filter((x) => Math.floor(Number(x.arabicnumber)) === Number(num)).sort((a, b) => Number(a.arabicnumber) - Number(b.arabicnumber));
        const h = cands[0] || null;
        row[lang] = h ? h.text.trim() : null;
        if (lang === 'eng' && h) { row.grades = h.grades; row.reference = h.reference; row.hadithnumber = h.hadithnumber; row.arabicnumber = h.arabicnumber; }
      } catch (e) { row[lang] = null; row[lang + '_error'] = e.message; }
    }
    out[w] = row;
    console.log('\n== ' + w, '| hadith#', row.hadithnumber, 'arabic#', row.arabicnumber, '| grades:', JSON.stringify(row.grades || []));
    console.log('EN:', (row.eng || 'MISSING').slice(0, 400));
    console.log('UR:', row.urd ? 'ok (' + row.urd.length + ' chars)' : 'MISSING', '| AR:', row.ara ? 'ok' : 'MISSING');
  }
  fs.writeFileSync(__dirname + '/hadith.json', JSON.stringify(out, null, 1));
})();
