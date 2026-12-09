// Fetches Uthmani text + Urdu (Jalandhari, 234) + English (Saheeh, 20) for every
// verse in dosdonts_list.json from api.quran.com, the same way fetch_ayat.js does.
const fs = require('fs');
const list = require('./dosdonts_list.json');
const keys = [...new Set([...list.do, ...list.dont].map((x) => x[0]))];
const file = __dirname + '/ayat_dosdonts.json';
const out = fs.existsSync(file) ? require(file) : {};
const clean = (h) => (h || '').replace(/<sup[^>]*>.*?<\/sup>/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
(async () => {
  for (const key of keys) {
    if (out[key]) continue;
    const r = await fetch(`https://api.quran.com/api/v4/verses/by_key/${key}?translations=234,20&fields=text_uthmani`);
    const j = await r.json();
    const t = Object.fromEntries(j.verse.translations.map((x) => [x.resource_id, x.text]));
    out[key] = { key, arabic: j.verse.text_uthmani, ur: clean(t[234]), en: clean(t[20]) };
  }
  fs.writeFileSync(file, JSON.stringify(out, null, 1));
  console.log('verses', Object.keys(out).length);
})();
