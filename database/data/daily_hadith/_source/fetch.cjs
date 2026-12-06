// Daily hadith (owner, 7 Dec 2026): Bukhari and Muslim only, on chosen
// topics. Arabic, English and Urdu are copied from the open hadith-api
// dataset (github.com/fawazahmed0/hadith-api), matched by the number
// sunnah.com uses (sunnah.com/<collection>:<number>). Nothing is typed by
// hand. Run: node fetch.js  -> candidates.json (reviewed before use).
const fs = require('fs');

// topic => [sunnah.com refs]
const WANT = {
  akhlaq: ['bukhari:6018', 'bukhari:6035', 'bukhari:6114', 'bukhari:6116', 'muslim:2588', 'muslim:2594', 'bukhari:13', 'bukhari:10', 'muslim:2553', 'bukhari:6094'],
  haqooq: ['bukhari:1240', 'muslim:2162', 'bukhari:6014', 'bukhari:2442', 'bukhari:2447', 'bukhari:893'],
  khauf: ['bukhari:660', 'bukhari:6485', 'bukhari:6308'],
  basharat: ['bukhari:7405', 'bukhari:6469', 'bukhari:1', 'muslim:2999', 'bukhari:6491'],
  dos_donts: ['bukhari:6064', 'muslim:2564', 'bukhari:5376', 'bukhari:6056', 'muslim:2589'],
  parents: ['bukhari:5971', 'bukhari:5970', 'bukhari:5976', 'muslim:2551', 'bukhari:5986'],
  humanity: ['bukhari:6011', 'bukhari:7376', 'bukhari:6009', 'bukhari:6021', 'bukhari:1413'],
  trading: ['bukhari:2079', 'bukhari:2076', 'muslim:102', 'bukhari:2072', 'bukhari:1471', 'bukhari:2059'],
  tabiat: ['bukhari:5678', 'bukhari:6412', 'muslim:2664'],
  ilm: ['bukhari:71', 'bukhari:3461', 'bukhari:100', 'muslim:1631', 'bukhari:73'],
  quran: ['bukhari:5027', 'muslim:804', 'muslim:798', 'bukhari:5020'],
  akhirat: ['bukhari:6416', 'bukhari:6514', 'muslim:2956', 'bukhari:6490'],
  jannat: ['bukhari:3244', 'bukhari:6474', 'muslim:2822', 'bukhari:6463'],
  dozakh: ['bukhari:3265', 'bukhari:6487', 'bukhari:6561'],
};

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
  const out = [];
  for (const [topic, refs] of Object.entries(WANT)) {
    for (const ref of refs) {
      const [col, num] = ref.split(':');
      const row = { topic, ref, sunnah_url: `https://sunnah.com/${col}:${num}` };
      for (const lang of ['eng', 'ara', 'urd']) {
        try {
          const ed = await edition(`${lang}-${col}`);
          const h = ed.hadiths.filter((x) => Math.floor(Number(x.arabicnumber)) === Number(num))
            .sort((a, b) => Number(a.arabicnumber) - Number(b.arabicnumber))[0];
          row[lang] = h ? h.text.trim() : null;
          if (lang === 'eng' && h) row.grades = h.grades;
        } catch (e) { row[lang] = null; }
      }
      out.push(row);
      console.log(`\n== ${topic} ${ref} | EN ${row.eng ? row.eng.length : 'MISSING'} | UR ${row.urd ? row.urd.length : 'MISSING'} | AR ${row.ara ? row.ara.length : 'MISSING'}`);
      console.log((row.eng || '').slice(0, 300));
    }
  }
  fs.writeFileSync(__dirname + '/candidates.json', JSON.stringify(out, null, 1));
})();
