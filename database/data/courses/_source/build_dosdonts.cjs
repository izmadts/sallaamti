// Builds the two para-by-para courses "Quran's Do's" and "Quran's Don'ts"
// (owner, 9 Dec 2026). Verse lists: dosdonts_list.json (reviewed verse by
// verse). Verse text and translations: ayat_dosdonts.json, fetched from
// api.quran.com by fetch_dosdonts.cjs; nothing is typed here. Headings are our
// own short summaries (headings_do.txt / headings_dont.txt).
//
// Output: out/<slug>/course.json + lesson-N.html (PDF source). Render the
// PDFs with render_dosdonts.cjs, then copy into database/data/courses/<slug>/.
const fs = require('fs');
const path = require('path');
const D = __dirname;
const list = require('./dosdonts_list.json');
const ayat = require('./ayat_dosdonts.json');
const chUr = Object.fromEntries(require('./chapters_ur.json').chapters.map((c) => [c.id, c]));
const chEn = Object.fromEntries(require('./chapters_en.json').chapters.map((c) => [c.id, c]));

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const readHeadings = (f) => Object.fromEntries(fs.readFileSync(path.join(D, f), 'utf8').split(/\r?\n/)
  .filter((l) => l && !l.startsWith('#')).map((l) => { const [k, ur, en] = l.split('|'); return [k, { ur, en }]; }));

const COURSES = [
  {
    type: 'do', list: list.do, headings: readHeadings('headings_do.txt'),
    slug: 'quran-ke-ahkam-kya-karein-para-ba-para',
    title_ur: 'قرآن کے احکام: کیا کریں (پارہ بہ پارہ)',
    title_en: "The Quran's Do's: Every Command, Para by Para",
    description_ur: 'پورے قرآن (سورۃ الفاتحہ سے سورۃ المرسلات تک) کی وہ 451 آیات جن میں اللہ نے کوئی کام کرنے کا حکم دیا ہے، پارہ بہ پارہ۔ ہر آیت عربی متن، اردو ترجمہ (مولانا فتح محمد جالندھری) اور انگریزی ترجمہ (Saheeh International) کے ساتھ۔',
    description_en: 'All 451 verses of the Quran, from Al-Fatiha to Al-Mursalat, in which Allah commands something to be done, para by para. Each verse with the Arabic text, the Urdu translation (Maulana Fateh Muhammad Jalandhari) and the English translation (Saheeh International).',
    final_ur: 'قرآن کے احکام (کیا کریں): آخری امتحان', final_en: "The Quran's Do's: Final Test",
    groups: Array.from({ length: 29 }, (_, i) => [i + 1]),
    label: ['کریں', 'Do'],
    ask: ['میں کس بات کا حکم دیا گیا ہے؟', 'command?'],
  },
  {
    type: 'dont', list: list.dont, headings: readHeadings('headings_dont.txt'),
    slug: 'quran-ki-mamnuat-kya-na-karein-para-ba-para',
    title_ur: 'قرآن کی ممانعتیں: کیا نہ کریں (پارہ بہ پارہ)',
    title_en: "The Quran's Don'ts: Every Prohibition, Para by Para",
    description_ur: 'پورے قرآن (سورۃ الفاتحہ سے سورۃ الانسان تک) کی وہ 229 آیات جن میں اللہ نے کسی کام سے روکا ہے، پارہ بہ پارہ۔ ہر آیت عربی متن، اردو ترجمہ (مولانا فتح محمد جالندھری) اور انگریزی ترجمہ (Saheeh International) کے ساتھ۔',
    description_en: 'All 229 verses of the Quran, from Al-Fatiha to Al-Insan, in which Allah forbids something, para by para. Each verse with the Arabic text, the Urdu translation (Maulana Fateh Muhammad Jalandhari) and the English translation (Saheeh International).',
    final_ur: 'قرآن کی ممانعتیں (کیا نہ کریں): آخری امتحان', final_en: "The Quran's Don'ts: Final Test",
    groups: [[1, 2], [3, 4], [5, 6], [7, 8], [9, 10, 11, 12], [13, 14, 15], [16, 17, 18], [19, 20, 21], [22, 23, 24, 25], [26, 27, 28, 29]],
    label: ['نہ کریں', "Don't"],
    ask: ['میں کس بات سے روکا گیا ہے؟', 'forbid?'],
  },
];

function surahRef(key) {
  const [s, v] = key.split(':').map(Number);
  return { ur: `سورۃ ${chUr[s].name_arabic} (${s}:${v})`, en: `Surah ${chEn[s].name_simple} (${s}:${v})`, url: `https://quran.com/${s}/${v}` };
}

function ayahBlock(key) {
  const a = ayat[key];
  if (!a) throw new Error('missing ayah ' + key);
  const r = surahRef(key);
  return `<blockquote class="ayah">
<p class="ar" dir="rtl" lang="ar">${esc(a.arabic)}</p>
<p class="ur" dir="rtl" lang="ur">${esc(a.ur)}</p>
<p class="en" dir="ltr" lang="en">${esc(a.en)}</p>
<p class="ref"><a href="${r.url}">${esc(r.ur)} · ${esc(r.en)}</a></p>
</blockquote>`;
}

function lessonBody(c, lesson) {
  let html = `<p class="ur" dir="rtl" lang="ur"><strong>${esc(lesson.intro_ur)}</strong></p>
<p class="en" dir="ltr" lang="en"><strong>${esc(lesson.intro_en)}</strong></p>\n`;
  lesson.points.forEach((p, i) => {
    html += `<h3 dir="rtl">${i + 1}. <span class="tag ${c.type}">${c.label[0]} · ${c.label[1]}</span> ${esc(p.ur)}</h3>
<p class="en" dir="ltr" lang="en">${i + 1}. <strong>${c.label[1]}:</strong> ${esc(p.en)}</p>
${ayahBlock(p.key)}\n`;
  });
  html += `<p class="src" dir="rtl" lang="ur">ماخذ: آیات کا متن اور ترجمہ Quran.com سے (اردو: مولانا فتح محمد جالندھری، انگریزی: Saheeh International)۔ ہر نکتے کا عنوان مختصر خلاصہ ہے؛ اصل حکم آیت اور اس کے ترجمے میں ہے۔</p>
<p class="src" dir="ltr" lang="en">Sources: verse text and translations from Quran.com (Urdu: Maulana Fateh Muhammad Jalandhari; English: Saheeh International). Each heading is a short summary; the ruling itself is in the verse and its translation.</p>`;
  return html;
}

const CSS = `
@page { size: A4; margin: 16mm 14mm 18mm; }
body { font-family: 'Noto Sans', Arial, sans-serif; color: #1f2937; font-size: 12.5px; line-height: 1.6; }
.ur, h1.ur, h2, h3 { font-family: 'Noto Nastaliq Urdu', serif; }
.ur { font-size: 15px; line-height: 2.3; text-align: right; }
.ar { font-family: 'Amiri Quran', 'Amiri', serif; font-size: 24px; line-height: 2.1; text-align: right; color: #064e3b; }
.en { text-align: left; }
h1 { color: #065f46; margin: 0; }
h1.ur { font-size: 24px; line-height: 2.2; text-align: right; }
h1.en { font-size: 18px; text-align: left; margin-bottom: 10px; }
h3 { font-size: 16px; line-height: 2.2; text-align: right; color: #065f46; margin: 18px 0 2px; }
blockquote { margin: 8px 0 12px; padding: 8px 12px; border-radius: 8px; page-break-inside: avoid; }
blockquote.ayah { background: #f0fdf4; border-right: 4px solid #059669; }
.ref { font-size: 11px; color: #6b7280; text-align: left; }
.ref a { color: #065f46; text-decoration: none; }
.tag { font-family: 'Noto Sans', Arial, sans-serif; font-size: 11px; padding: 1px 8px; border-radius: 10px; }
.tag.do { background: #d1fae5; color: #065f46; }
.tag.dont { background: #fee2e2; color: #991b1b; }
.src { font-size: 10.5px; color: #6b7280; margin-top: 14px; }
.head { border-bottom: 2px solid #065f46; padding-bottom: 6px; margin-bottom: 12px; display: flex; justify-content: space-between; font-size: 11px; color: #6b7280; }
.quiz { margin-top: 18px; border-top: 1px dashed #9ca3af; padding-top: 8px; }
.quiz li { margin-bottom: 6px; }
`;

function pdfHtml(c, lesson, n, quiz) {
  const q = quiz.questions.map((x) => `<li><div class="ur" dir="rtl">${esc(x.q_ur)}</div><div class="en">${esc(x.q_en)}</div></li>`).join('');
  return `<!DOCTYPE html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Amiri+Quran&family=Amiri&family=Noto+Nastaliq+Urdu:wght@400;700&family=Noto+Sans:wght@400;700&display=block" rel="stylesheet">
<style>${CSS}</style></head><body>
<div class="head"><span>Sallaamti · www.sallaamti.com</span><span>${esc(c.title_en)} · Lesson ${n}</span></div>
<h1 class="ur" dir="rtl">سبق ${n}: ${esc(lesson.title_ur)}</h1>
<h1 class="en">Lesson ${n}: ${esc(lesson.title_en)}</h1>
${lessonBody(c, lesson)}
<div class="quiz"><h3 dir="rtl">اپنا جائزہ لیں · Check yourself</h3><ol>${q}</ol>
<p class="src" dir="rtl">کوئز ایپ یا ویب سائٹ پر حل کریں۔ · Take the quiz in the app or on the website.</p></div>
</body></html>`;
}

// Deterministic randomness, so a rebuild gives the same quiz.
function seeded(str) { let h = 2166136261; for (const ch of str) { h ^= ch.charCodeAt(0); h = Math.imul(h, 16777619); } return () => ((h = Math.imul(h ^ (h >>> 15), 2246822507) ^ Math.imul(h ^ (h >>> 13), 3266489909)) >>> 0) / 4294967296; }
const words = (s) => new Set(s.replace(/[،؛.,;:'()]/g, ' ').split(/\s+/).filter((w) => w.length > 2));
function similar(a, b) {
  if (a === b) return true;
  const A = words(a), B = words(b);
  let same = 0; for (const w of A) if (B.has(w)) same++;
  return same / Math.min(A.size, B.size) >= 0.5;
}

// Three questions per lesson: "What does Surah X (s:a) command / forbid?" The
// right answer is that verse's heading; the three others are headings of other
// verses in the same course, picked so that none says nearly the same thing.
function lessonQuiz(c, lesson, pool) {
  const rnd = seeded(c.slug + lesson.title_en);
  const unique = lesson.points.filter((p) => !lesson.points.some((o) => o !== p && similar(o.ur, p.ur)));
  const picks = [];
  const src = unique.length >= 3 ? unique : lesson.points;
  for (let i = 0; i < 3; i++) picks.push(src[Math.floor((i + 0.5) * src.length / 3)]);
  return picks.map((p) => {
    const others = pool.filter((o) => o.key !== p.key && !similar(o.ur, p.ur));
    const opts = [p];
    while (opts.length < 4) {
      const o = others[Math.floor(rnd() * others.length)];
      if (!opts.some((x) => x.key === o.key || similar(x.ur, o.ur))) opts.push(o);
    }
    for (let i = opts.length - 1; i > 0; i--) { const j = Math.floor(rnd() * (i + 1)); [opts[i], opts[j]] = [opts[j], opts[i]]; }
    const r = surahRef(p.key);
    const q_ur = `${r.ur} ${c.ask[0]}`;
    const q_en = `What does ${r.en} ${c.ask[1]}`;
    return {
      q_ur, q_en,
      question: `${q_ur} · ${q_en}`,
      options: opts.map((o) => `${o.ur} · ${o.en}`),
      correct: opts.indexOf(p),
    };
  });
}

function surahSpan(points) {
  const ids = [...new Set(points.map((p) => +p.key.split(':')[0]))];
  const ur = ids.map((s) => chUr[s].name_arabic), en = ids.map((s) => chEn[s].name_simple);
  const cut = (a, sep) => (a.length > 4 ? `${a[0]}${sep}${a[a.length - 1]}` : a.join(sep === ' تا ' ? '، ' : ', '));
  return { ur: cut(ur, ' تا '), en: cut(en, ' to '), count: ids.length };
}

const outDir = path.join(D, 'out');
for (const c of COURSES) {
  const cdir = path.join(outDir, c.slug);
  fs.mkdirSync(cdir, { recursive: true });
  for (const f of fs.readdirSync(cdir)) fs.unlinkSync(path.join(cdir, f));
  const pool = c.list.map(([key]) => ({ key, ...c.headings[key] }));
  const seed = { slug: c.slug, title: `${c.title_ur} · ${c.title_en}`, description: `${c.description_ur}\n\n${c.description_en}`, lessons: [] };
  const allQuestions = [];
  c.groups.forEach((paras, i) => {
    const n = i + 1;
    const points = c.list.filter(([, j]) => paras.includes(j)).map(([key]) => ({ key, ...c.headings[key] }));
    if (!points.length) throw new Error(`${c.slug}: no verses for para ${paras}`);
    const span = surahSpan(points);
    const paraUr = paras.length > 1 ? `پارہ ${paras[0]} تا ${paras[paras.length - 1]}` : `پارہ ${paras[0]}`;
    const paraEn = paras.length > 1 ? `Paras ${paras[0]}-${paras[paras.length - 1]}` : `Para ${paras[0]}`;
    const lesson = {
      title_ur: `${paraUr} (${span.ur})`,
      title_en: `${paraEn} (${span.en})`,
      intro_ur: c.type === 'do'
        ? `اس سبق میں ${paraUr} کی وہ ${points.length} آیات ہیں جن میں اللہ نے کوئی کام کرنے کا حکم دیا ہے۔ ہر حکم کو پڑھیں، سمجھیں اور اپنی زندگی میں اپنائیں۔`
        : `اس سبق میں ${paraUr} کی وہ ${points.length} آیات ہیں جن میں اللہ نے کسی کام سے روکا ہے۔ ہر ممانعت کو پڑھیں، سمجھیں اور اس سے بچیں۔`,
      intro_en: c.type === 'do'
        ? `This lesson has the ${points.length} verses of ${paraEn} in which Allah commands something to be done. Read each command, understand it and live by it.`
        : `This lesson has the ${points.length} verses of ${paraEn} in which Allah forbids something. Read each prohibition, understand it and keep away from it.`,
      points,
    };
    const questions = lessonQuiz(c, lesson, pool);
    allQuestions.push(questions);
    const quiz = { title: `سبق ${n} کا کوئز · Lesson ${n} Quiz`, questions };
    fs.writeFileSync(path.join(cdir, `lesson-${n}.html`), pdfHtml(c, lesson, n, quiz));
    seed.lessons.push({
      order: n,
      title: `${lesson.title_ur} · ${lesson.title_en}`,
      content: lessonBody(c, lesson),
      pdf: `lesson-${n}.pdf`,
      pdf_name: `${c.slug}-lesson-${n}.pdf`,
      quiz: { title: quiz.title, passing_percentage: 70, questions: questions.map(({ question, options, correct }) => ({ question, options, correct })) },
    });
  });
  // Final test: every lesson question while that stays at 30 or fewer;
  // otherwise one question from each lesson.
  const flat = allQuestions.flat();
  const finalQs = flat.length <= 30 ? flat : allQuestions.map((qs) => qs[0]);
  seed.final_quiz = { title: `${c.final_ur} · ${c.final_en}`, passing_percentage: 70, questions: finalQs.map(({ question, options, correct }) => ({ question, options, correct })) };
  fs.writeFileSync(path.join(cdir, 'course.json'), JSON.stringify(seed, null, 1));
  const dist = [0, 0, 0, 0]; flat.forEach((q) => dist[q.correct]++);
  console.log(`${c.slug}: ${seed.lessons.length} lessons, ${c.list.length} verses, ${flat.length} lesson questions, final ${finalQs.length}, answers A-D ${dist.join('/')}`);
}
