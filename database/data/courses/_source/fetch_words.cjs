// Word-by-word data (Uthmani word + Urdu + English meaning) from api.quran.com,
// for the "Words of the Quran" course. Merges into words.json; never typed by hand.
// Usage: node fetch_words.cjs 1:1-7 112:1-4 ...
const fs = require('fs');
const file = __dirname + '/words.json';
const out = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
(async () => {
  for (const k of process.argv.slice(2)) {
    const [s, range] = k.split(':');
    const [a, b] = range.split('-').map(Number);
    for (let v = a; v <= (b || a); v++) {
      const key = `${s}:${v}`;
      const get = async (lang) => (await (await fetch(`https://api.quran.com/api/v4/verses/by_key/${key}?language=${lang}&words=true&word_fields=text_uthmani&word_translation_language=${lang}`)).json()).verse.words.filter((w) => w.char_type_name === 'word');
      const ur = await get('ur');
      const en = await get('en');
      ur.forEach((w, i) => { out[`${key}:${w.position}`] = { key: `${key}:${w.position}`, ar: w.text_uthmani, ur: w.translation.text, en: en[i].translation.text }; });
      console.log(key, ur.map((w) => `${w.position}:${w.text_uthmani}=${w.translation.text}`).join(' | '));
    }
  }
  fs.writeFileSync(file, JSON.stringify(out, null, 1));
})();
