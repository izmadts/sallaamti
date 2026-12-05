// Fetches the exact Uthmani text + Urdu (Jalandhari, 234) + English (Saheeh
// International, 20) for every verse the courses cite, from api.quran.com.
const fs = require('fs');
const keys = process.argv.slice(2);
const out = {};
(async () => {
  for (const k of keys) {
    const [s, range] = k.split(':');
    const [a, b] = range.split('-').map(Number);
    for (let v = a; v <= (b || a); v++) {
      const key = `${s}:${v}`;
      if (out[key]) continue;
      const r = await fetch(`https://api.quran.com/api/v4/verses/by_key/${key}?translations=234,20&fields=text_uthmani`);
      const j = await r.json();
      const t = Object.fromEntries(j.verse.translations.map((x) => [x.resource_id, x.text]));
      const clean = (h) => (h || '').replace(/<sup[^>]*>.*?<\/sup>/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
      out[key] = { key, arabic: j.verse.text_uthmani, ur: clean(t[234]), en: clean(t[20]) };
    }
  }
  fs.writeFileSync(__dirname + '/ayat.json', JSON.stringify(out, null, 1));
  for (const v of Object.values(out)) console.log(v.key, '|', v.en.slice(0, 110));
})();
