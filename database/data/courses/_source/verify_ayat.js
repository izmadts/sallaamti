// Independent check: every ayah block in the seeded lesson HTML is compared,
// character for character, with a fresh copy from api.quran.com.
const fs = require('fs');
const root = 'C:/xampp/htdocs/sallaamti/database/data/courses/';
const unesc = (s) => s.replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
(async () => {
  let checked = 0, bad = 0;
  for (const slug of ['tawheed-quran-ki-roshni-mein', 'quran-ke-ahkam-kya-karein-kya-na-karein', 'adab-e-quran', 'quran-ke-ahkam-kya-karein-para-ba-para', 'quran-ki-mamnuat-kya-na-karein-para-ba-para']) {
    const c = JSON.parse(fs.readFileSync(root + slug + '/course.json', 'utf8'));
    for (const l of c.lessons) {
      const re = /<blockquote class="ayah">\s*<p class="ar"[^>]*>([\s\S]*?)<\/p>\s*<p class="ur"[^>]*>([\s\S]*?)<\/p>\s*<p class="en"[^>]*>([\s\S]*?)<\/p>\s*<p class="ref"><a href="https:\/\/quran.com\/(\d+)\/(\d+)">/g;
      let m;
      while ((m = re.exec(l.content))) {
        const key = `${m[4]}:${m[5]}`;
        const j = await (await fetch(`https://api.quran.com/api/v4/verses/by_key/${key}?translations=234,20&fields=text_uthmani`)).json();
        const t = Object.fromEntries(j.verse.translations.map((x) => [x.resource_id, x.text]));
        const clean = (h) => (h || '').replace(/<sup[^>]*>.*?<\/sup>/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
        const okAr = unesc(m[1]) === j.verse.text_uthmani;
        const okUr = unesc(m[2]) === clean(t[234]);
        const okEn = unesc(m[3]) === clean(t[20]);
        checked++;
        if (!(okAr && okUr && okEn)) { bad++; console.log('MISMATCH', slug, 'lesson', l.order, key, { okAr, okUr, okEn }); }
      }
    }
  }
  console.log(`verses checked: ${checked}, mismatches: ${bad}`);
})();
