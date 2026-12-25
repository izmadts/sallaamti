// Surah recitation links from api.quran.com (never typed by hand), for the
// kids' hifz course: 168 = Minshawi with children repeating, 7 = Mishary Alafasy.
// Usage: node fetch_audio.cjs 1 112 113 ...
const fs = require('fs');
const file = __dirname + '/audio.json';
const out = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, 'utf8')) : {};
const RECITERS = { 168: 'محمد صدیق المنشاوی (بچوں کے ساتھ دہرائی) · Minshawi, with children repeating', 7: 'مشاری راشد العفاسی · Mishary Rashid Alafasy' };
(async () => {
  for (const s of process.argv.slice(2)) {
    out[s] = [];
    for (const [id, name] of Object.entries(RECITERS)) {
      const j = await (await fetch(`https://api.quran.com/api/v4/chapter_recitations/${id}/${s}`)).json();
      if (j.audio_file && j.audio_file.audio_url) out[s].push({ reciter: name, url: j.audio_file.audio_url });
    }
    console.log(s, out[s].map((x) => x.url).join(' | '));
  }
  fs.writeFileSync(file, JSON.stringify(out, null, 1));
})();
