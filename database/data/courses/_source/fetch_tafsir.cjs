// Tafsir Bayan ul Quran (Dr. Israr Ahmad, Urdu, quran.com tafsir id 159) for the
// Juz Amma course. Saved per verse group exactly as quran.com serves it (HTML
// stripped to paragraphs); never written by hand. Merges into tafsir.json.
// Usage: node fetch_tafsir.cjs 96:1-5 103:1-3 ...
const fs = require('fs');
const file = __dirname + '/tafsir.json';
const out = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
const clean = (h) => h.replace(/<\/p>|<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').split('\n').map((s) => s.replace(/\s+/g, ' ').trim()).filter(Boolean);
(async () => {
  for (const k of process.argv.slice(2)) {
    const [s, range] = k.split(':');
    const [a, b] = range.split('-').map(Number);
    for (let v = a; v <= (b || a); v++) {
      const key = `${s}:${v}`;
      const j = await (await fetch(`https://api.quran.com/api/v4/tafsirs/159/by_ayah/${key}`)).json();
      const verses = Object.keys(j.tafsir.verses || { [key]: 1 });
      out[key] = { key, verses, paragraphs: clean(j.tafsir.text), source: `https://quran.com/${s}/${v}/tafsirs/tafsir-bayan-ul-quran` };
      console.log(key, 'group', verses.join(','), 'chars', out[key].paragraphs.join(' ').length);
    }
  }
  fs.writeFileSync(file, JSON.stringify(out, null, 1));
})();
