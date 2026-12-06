// Checks ../ayat.json against api.quran.com again: every verse's Uthmani
// text must match exactly.
const ayat = require('../ayat.json');
(async () => {
  let bad = 0, n = 0;
  for (const a of ayat) {
    const [s, range] = a.key.split(':');
    const [x, y] = range.split('-').map(Number);
    const parts = [];
    for (let v = x; v <= (y || x); v++) {
      const j = await (await fetch(`https://api.quran.com/api/v4/verses/by_key/${s}:${v}?fields=text_uthmani`)).json();
      parts.push(j.verse.text_uthmani);
      n++;
    }
    if (parts.join(' ') !== a.arabic) { bad++; console.log('MISMATCH', a.key); }
  }
  console.log(`verses checked: ${n}, entries: ${ayat.length}, mismatches: ${bad}`);
})();
