// Today's verse (owner, 7 Dec 2026). The Uthmani Arabic, the Urdu
// translation (Fateh Muhammad Jalandhari, quran.com 234) and the English
// (Saheeh International, quran.com 20) are copied from api.quran.com.
// Nothing is typed by hand. A range (94:5-6) is the verses one after the
// other. Run: node fetch.cjs -> ../ayat.json (reviewed before use).
const fs = require('fs');
const chapters = require('../../courses/_source/chapters_en.json').chapters;

// topic => verse keys
const WANT = {
  akhlaq: ['3:134', '31:18', '31:19', '49:11', '49:12', '25:63', '41:34', '68:4', '16:90', '17:37'],
  haqooq: ['4:36', '17:26', '4:58', '5:8', '49:10'],
  khauf: ['59:18', '3:102', '79:40-41', '22:1'],
  basharat: ['39:53', '2:186', '94:5-6', '3:139', '2:152', '13:28', '40:60'],
  dos_donts: ['17:32', '17:34', '17:35', '49:6', '2:188', '17:36', '5:90'],
  parents: ['17:23', '17:24', '31:14', '29:8'],
  humanity: ['5:32', '49:13', '2:83', '76:8-9', '2:195'],
  trading: ['2:275', '83:1-3', '4:29', '62:10', '11:85'],
  tabiat: ['7:31', '2:168', '2:172'],
  ilm: ['96:1-5', '20:114', '39:9', '58:11', '35:28'],
  quran: ['17:9', '54:17', '73:4', '38:29', '10:57'],
  akhirat: ['3:185', '57:20', '29:64', '99:7-8', '18:46'],
  jannat: ['3:133', '32:17', '55:46', '98:8'],
  dozakh: ['66:6', '4:56', '2:24', '18:29'],
};

const clean = (h) => (h || '').replace(/<sup[^>]*>.*?<\/sup>/g, '').replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();

(async () => {
  const out = [];
  for (const [topic, keys] of Object.entries(WANT)) {
    for (const k of keys) {
      const [s, range] = k.split(':');
      const [a, b] = range.split('-').map(Number);
      const verses = [];
      for (let v = a; v <= (b || a); v++) {
        const r = await fetch(`https://api.quran.com/api/v4/verses/by_key/${s}:${v}?translations=234,20&fields=text_uthmani`);
        if (!r.ok) throw new Error(`${s}:${v} ${r.status}`);
        const j = await r.json();
        const t = Object.fromEntries(j.verse.translations.map((x) => [x.resource_id, x.text]));
        verses.push({ arabic: j.verse.text_uthmani, ur: clean(t[234]), en: clean(t[20]) });
      }
      const ch = chapters.find((c) => c.id === Number(s));
      const vtxt = b ? `${a}-${b}` : `${a}`;
      out.push({
        key: k,
        topic,
        arabic: verses.map((v) => v.arabic).join(' '),
        urdu: verses.map((v) => v.ur).join(' '),
        english: verses.map((v) => v.en).join(' '),
        reference_ur: `سورۃ ${ch.name_arabic} (${s})، ${b ? 'آیات' : 'آیت'} ${vtxt}`,
        reference_en: `Surah ${ch.name_simple} (${s}), ${b ? 'verses' : 'verse'} ${vtxt}`,
        source: `https://quran.com/${s}/${vtxt}`,
      });
      console.log(`${topic} ${k} | ${out.at(-1).english.slice(0, 140)}`);
    }
  }
  fs.writeFileSync(__dirname + '/candidates.json', JSON.stringify(out, null, 1));
})();
