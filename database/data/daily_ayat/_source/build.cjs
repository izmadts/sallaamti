// Builds ../ayat.json for DailyAyatSeeder from candidates.json: the same
// text, in an order that changes topic every day.
const fs = require('fs');
const all = require('./candidates.json');
const byTopic = {};
for (const r of all) (byTopic[r.topic] ??= []).push(r);
const topics = Object.keys(byTopic);
const out = [];
for (let i = 0; out.length < all.length; i++) {
  for (const t of topics) if (byTopic[t][i]) out.push(byTopic[t][i]);
}
fs.writeFileSync(__dirname + '/../ayat.json', JSON.stringify(out, null, 1));
console.log('ayat:', out.length);
