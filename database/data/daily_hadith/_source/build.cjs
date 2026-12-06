// Builds ../hadith.json for DailyHadithSeeder from candidates.json.
// Everything is copied from the dataset as it is: the only change is that
// the Arabic keeps the Prophet's words (from the first to the last quote
// mark), without the chain of narrators. Urdu and English stay whole.
const fs = require('fs');
const all = require('./candidates.json');

// Left out after review: too long for the daily card, a term the card
// cannot explain, or a scholar's note mixed into the text.
const SKIP = new Set(['bukhari:893', 'muslim:2162', 'bukhari:660', 'bukhari:6308', 'bukhari:1413', 'bukhari:6056', 'bukhari:6491']);

const names = {
  bukhari: ['صحیح بخاری', 'Sahih al-Bukhari'],
  muslim: ['صحیح مسلم', 'Sahih Muslim'],
};

function matn(ar) {
  const a = ar.indexOf('"');
  const b = ar.lastIndexOf('"');
  if (a === -1 || b <= a) return null;
  const quotes = (ar.match(/"/g) || []).length;
  // One saying: only the Prophet's words. A conversation: from the
  // Companion (the last "عَنْ" before the first quote mark) to the end, so
  // the question is not cut off.
  let start = a + 1;
  if (quotes > 2) {
    const c = ar.lastIndexOf('عَنْ ', a);
    if (c !== -1) start = c;
  }
  return ar.slice(start, b).replace(/[‏‎]/g, '').replace(/\s+/g, ' ').trim();
}

const byTopic = {};
for (const r of all) {
  if (SKIP.has(r.ref) || !r.eng || !r.urd || !r.ara) continue;
  (byTopic[r.topic] ??= []).push(r);
}

// Round-robin over topics, so days next to each other differ.
const out = [];
const topics = Object.keys(byTopic);
for (let i = 0; out.length < Object.values(byTopic).flat().length; i++) {
  for (const t of topics) {
    const r = byTopic[t][i];
    if (!r) continue;
    const [col, num] = r.ref.split(':');
    const m = matn(r.ara);
    out.push({
      ref: r.ref,
      topic: t,
      arabic: m,
      urdu: r.urd,
      english: r.eng,
      reference_ur: `${names[col][0]}، حدیث ${num}`,
      reference_en: `${names[col][1]} ${num}`,
      source: r.sunnah_url,
    });
  }
}
fs.writeFileSync(__dirname + '/../hadith.json', JSON.stringify(out, null, 1));
console.log('hadith:', out.length, '| without arabic matn:', out.filter((x) => !x.arabic).map((x) => x.ref).join(', ') || 'none');
for (const x of out.slice(0, 3)) console.log(x.ref, '|', x.arabic);
