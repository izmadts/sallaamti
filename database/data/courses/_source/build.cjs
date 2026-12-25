// Builds the three Quran courses: lesson HTML (website + app), one PDF source
// per lesson, and the seeder data. Verse and hadith text is never typed here:
// it comes from ayat.json (api.quran.com) and hadith.json (hadith-api,
// sunnah.com numbering).
const fs = require('fs');
const path = require('path');
const D = __dirname;
const ayat = require('./ayat.json');
const hadith = require('./hadith.json');
const words = require('./words.json');
const audio = fs.existsSync(path.join(__dirname, 'audio.json')) ? require('./audio.json') : {};
const tafsir = fs.existsSync(path.join(__dirname, 'tafsir.json')) ? require('./tafsir.json') : {};
const chUr = Object.fromEntries(require('./chapters_ur.json').chapters.map((c) => [c.id, c]));
const chEn = Object.fromEntries(require('./chapters_en.json').chapters.map((c) => [c.id, c]));

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const COLL = {
  bukhari: ['صحیح بخاری', 'Sahih al-Bukhari'],
  muslim: ['صحیح مسلم', 'Sahih Muslim'],
  tirmidhi: ['جامع ترمذی', "Jami' at-Tirmidhi"],
  abudawud: ['سنن ابی داؤد', 'Sunan Abi Dawud'],
};
const LABEL = { do: ['کریں', 'Do'], dont: ['نہ کریں', "Don't"] };

function surahRef(key) {
  const [s, v] = key.split(':').map(Number);
  return { ur: `سورۃ ${chUr[s].name_arabic} (${s}:${v})`, en: `Surah ${chEn[s].name_simple} (${s}:${v})`, url: `https://quran.com/${s}/${v}` };
}

function gradeText(h) {
  const col = h.key.split(':')[0];
  if (col === 'bukhari' || col === 'muslim') return { ur: 'صحیح', en: 'Sahih' };
  const g = (h.grades || []).map((x) => `${x.name}: ${x.grade}`).join('; ');
  return { ur: g || 'درجہ: Sunnah.com پر دیکھیں', en: g || 'Grade: see Sunnah.com' };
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

function hadithBlock(key) {
  const h = hadith[key];
  if (!h || !h.eng || !h.urd || !h.ara) throw new Error('missing hadith ' + key);
  const [col, num] = key.split(':');
  const g = gradeText(h);
  return `<blockquote class="hadith">
<p class="ar-h" dir="rtl" lang="ar">${esc(h.ara)}</p>
<p class="ur" dir="rtl" lang="ur">${esc(h.urd)}</p>
<p class="en" dir="ltr" lang="en">${esc(h.eng)}</p>
<p class="ref"><a href="${h.sunnah_url}">${esc(COLL[col][0])} ${num} · ${esc(COLL[col][1])} ${num}</a> · ${esc(g.en)}</p>
</blockquote>`;
}

// Word-by-word table (Words of the Quran course): Arabic word and its Urdu and
// English meaning, all from api.quran.com (words.json via fetch_words.cjs).
function wordsBlock(keys) {
  const rows = keys.map((k) => {
    const w = words[k];
    if (!w) throw new Error('missing word ' + k);
    const [s, v] = k.split(':').map(Number);
    const r = surahRef(`${s}:${v}`);
    return `<tr><td class="ar-w" dir="rtl" lang="ar">${esc(w.ar)}</td><td class="ur" dir="rtl" lang="ur">${esc(w.ur)}</td><td class="en" dir="ltr" lang="en">${esc(w.en)}</td><td class="ref"><a href="${r.url}">${s}:${v}</a></td></tr>`;
  }).join('\n');
  return `<table class="words"><tr><th>عربی · Arabic</th><th>اردو</th><th>English</th><th>آیت · Verse</th></tr>\n${rows}\n</table>`;
}

// {w:1:2:1} in course text becomes that Arabic word from words.json, so no
// Arabic is ever typed by hand.
const fillWords = (t) => String(t).replace(/\{w:(\d+:\d+:\d+)\}/g, (_, k) => { if (!words[k]) throw new Error('missing word ' + k); return words[k].ar; });

// Tafsir Bayan ul Quran (Dr. Israr Ahmad) excerpt for one verse, exactly as
// quran.com serves it: only the paragraphs that start at this verse's own
// "آیت N" marker (quran.com groups verses, sometimes with the previous surah's
// last verse, so anything else is left out rather than shown under the wrong verse).
function tafsirBlock(key) {
  const t = tafsir[key];
  if (!t) throw new Error('missing tafsir ' + key);
  const v = key.split(':')[1];
  const start = t.paragraphs.findIndex((x) => x.startsWith(`آیت ${v}{`) || x.startsWith(`آیت ${v} {`));
  if (start < 0) throw new Error('tafsir for ' + key + ' does not start at its own verse');
  const paras = [];
  for (let i = start; i < t.paragraphs.length; i++) {
    if (i > start && /^آیت \d+/.test(t.paragraphs[i])) break;
    paras.push(t.paragraphs[i]);
  }
  const r = surahRef(key);
  return `<blockquote class="tafsir">
${paras.map((x) => `<p class="ur" dir="rtl" lang="ur">${esc(x)}</p>`).join('\n')}
<p class="ref"><a href="${t.source}">تفسیر بیان القرآن، ڈاکٹر اسرار احمد · Tafsir Bayan ul Quran (Dr. Israr Ahmad), ${esc(r.en)}</a></p>
</blockquote>`;
}

// Listen buttons for a whole surah (kids' hifz course): recitation links from
// api.quran.com (audio.json via fetch_audio.cjs).
function audioBlock(surah) {
  const list = audio[surah];
  if (!list || !list.length) throw new Error('missing audio ' + surah);
  return `<div class="audio">${list.map((a) => `<p class="ur" dir="rtl" lang="ur">🎧 <a href="${a.url}">سنیں · Listen: ${esc(a.reciter)}</a></p>
<audio controls preload="none" src="${a.url}"></audio>`).join('\n')}</div>`;
}

function lessonBody(lesson) {
  let html = `<p class="ur" dir="rtl" lang="ur"><strong>${esc(lesson.intro_ur)}</strong></p>
<p class="en" dir="ltr" lang="en"><strong>${esc(lesson.intro_en)}</strong></p>\n`;
  lesson.points.forEach((p, i) => {
    const lab = p.type ? LABEL[p.type] : null;
    html += `<h3 dir="rtl">${i + 1}. ${lab ? `<span class="tag ${p.type}">${lab[0]} · ${lab[1]}</span> ` : ''}${esc(fillWords(p.ur))}</h3>
<p class="en" dir="ltr" lang="en">${i + 1}. ${lab ? `<strong>${lab[1]}:</strong> ` : ''}${esc(fillWords(p.en))}</p>\n`;
    if (p.audio) html += audioBlock(p.audio) + '\n';
    if (p.words) html += wordsBlock(p.words) + '\n';
    for (const k of p.ayat || []) html += ayahBlock(k) + '\n';
    for (const k of p.hadith || []) html += hadithBlock(k) + '\n';
    for (const k of p.tafsir || []) html += tafsirBlock(k) + '\n';
  });
  if (lesson.points.some((p) => p.tafsir)) {
    html += `<p class="src" dir="rtl" lang="ur">تفسیر: «بیان القرآن» از ڈاکٹر اسرار احمد، Quran.com سے بغیر کسی تبدیلی کے (ہر اقتباس کے ساتھ لنک)۔</p>
<p class="src" dir="ltr" lang="en">Tafsir: Bayan ul Quran by Dr. Israr Ahmad, from Quran.com, unchanged (link beside each excerpt).</p>\n`;
  }
  if (lesson.points.some((p) => p.words)) {
    html += `<p class="src" dir="rtl" lang="ur">الفاظ کے معانی: Quran.com کا لفظ بہ لفظ ترجمہ (اردو اور انگریزی)۔</p>
<p class="src" dir="ltr" lang="en">Word meanings: Quran.com word-by-word translation (Urdu and English).</p>\n`;
  }
  html += `<p class="src" dir="rtl" lang="ur">ماخذ: آیات کا متن اور ترجمہ Quran.com سے (اردو: مولانا فتح محمد جالندھری، انگریزی: Saheeh International)۔ احادیث کا حوالہ Sunnah.com کی نمبرنگ کے مطابق، ہر حدیث کے ساتھ لنک موجود ہے۔</p>
<p class="src" dir="ltr" lang="en">Sources: verse text and translations from Quran.com (Urdu: Maulana Fateh Muhammad Jalandhari; English: Saheeh International). Hadith references follow Sunnah.com numbering, with a link beside each hadith.</p>`;
  return html;
}

const CSS = `
@page { size: A4; margin: 16mm 14mm 18mm; }
body { font-family: 'Noto Sans', Arial, sans-serif; color: #1f2937; font-size: 12.5px; line-height: 1.6; }
.ur, h1.ur, h2, h3 { font-family: 'Noto Nastaliq Urdu', serif; }
.ur { font-size: 15px; line-height: 2.3; text-align: right; }
.ar { font-family: 'Amiri Quran', 'Amiri', serif; font-size: 24px; line-height: 2.1; text-align: right; color: #064e3b; }
.ar-h { font-family: 'Amiri', serif; font-size: 17px; line-height: 2; text-align: right; color: #374151; }
.en { text-align: left; }
h1 { color: #065f46; margin: 0; }
h1.ur { font-size: 24px; line-height: 2.2; text-align: right; }
h1.en { font-size: 18px; text-align: left; margin-bottom: 10px; }
h3 { font-size: 16px; line-height: 2.2; text-align: right; color: #065f46; margin: 18px 0 2px; }
blockquote { margin: 8px 0 12px; padding: 8px 12px; border-radius: 8px; page-break-inside: avoid; }
blockquote.ayah { background: #f0fdf4; border-right: 4px solid #059669; }
.audio { background: #fff7ed; border-radius: 8px; padding: 6px 12px; margin: 6px 0 12px; }
.audio audio { width: 100%; }
blockquote.tafsir { background: #f5f3ff; border-right: 4px solid #7c3aed; }
blockquote.hadith { background: #fffbeb; border-right: 4px solid #d4a017; }
.ref { font-size: 11px; color: #6b7280; text-align: left; }
.ref a { color: #065f46; text-decoration: none; }
.tag { font-family: 'Noto Sans', Arial, sans-serif; font-size: 11px; padding: 1px 8px; border-radius: 10px; }
.tag.do { background: #d1fae5; color: #065f46; }
.tag.dont { background: #fee2e2; color: #991b1b; }
table.words { width: 100%; border-collapse: collapse; margin: 8px 0 12px; page-break-inside: avoid; }
table.words th { background: #065f46; color: #fff; font-size: 11px; padding: 4px 6px; }
table.words td { border-bottom: 1px solid #d1fae5; padding: 4px 6px; vertical-align: middle; }
.ar-w { font-family: 'Amiri Quran', 'Amiri', serif; font-size: 22px; color: #064e3b; text-align: right; }
.src { font-size: 10.5px; color: #6b7280; margin-top: 14px; }
.head { border-bottom: 2px solid #065f46; padding-bottom: 6px; margin-bottom: 12px; display: flex; justify-content: space-between; font-size: 11px; color: #6b7280; }
.quiz { margin-top: 18px; border-top: 1px dashed #9ca3af; padding-top: 8px; }
.quiz li { margin-bottom: 6px; }
`;

function pdfHtml(course, lesson, n, quiz) {
  const q = quiz.questions.map((x) => `<li><div class="ur" dir="rtl">${esc(x.q_ur)}</div><div class="en">${esc(x.q_en)}</div></li>`).join('');
  return `<!DOCTYPE html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Amiri+Quran&family=Amiri&family=Noto+Nastaliq+Urdu:wght@400;700&family=Noto+Sans:wght@400;700&display=block" rel="stylesheet">
<style>${CSS}</style></head><body>
<div class="head"><span>Sallaamti · www.sallaamti.com</span><span>${esc(course.title_en)} · Lesson ${n}</span></div>
<h1 class="ur" dir="rtl">سبق ${n}: ${esc(lesson.title_ur)}</h1>
<h1 class="en">Lesson ${n}: ${esc(lesson.title_en)}</h1>
${lessonBody(lesson)}
<div class="quiz"><h3 dir="rtl">اپنا جائزہ لیں · Check yourself</h3><ol>${q}</ol>
<p class="src" dir="rtl">کوئز ایپ یا ویب سائٹ پر حل کریں۔ · Take the quiz in the app or on the website.</p></div>
</body></html>`;
}

// Deterministic shuffle so the right answer is not always the first option.
function seeded(str) { let h = 2166136261; for (const c of str) { h ^= c.charCodeAt(0); h = Math.imul(h, 16777619); } return () => ((h = Math.imul(h ^ (h >>> 15), 2246822507) ^ Math.imul(h ^ (h >>> 13), 3266489909)) >>> 0) / 4294967296; }
function shuffleQuestion(q) {
  q = { ...q, q_ur: fillWords(q.q_ur), q_en: fillWords(q.q_en) };
  const rnd = seeded(q.q_en);
  const idx = q.options.map((_, i) => i);
  for (let i = idx.length - 1; i > 0; i--) { const j = Math.floor(rnd() * (i + 1)); [idx[i], idx[j]] = [idx[j], idx[i]]; }
  return {
    q_ur: q.q_ur, q_en: q.q_en,
    question: `${q.q_ur} · ${q.q_en}`,
    options: idx.map((i) => `${q.options[i][0]} · ${q.options[i][1]}`),
    correct: idx.indexOf(q.correct),
  };
}

const outDir = path.join(D, 'out');
fs.mkdirSync(outDir, { recursive: true });
const counts = [];
for (const file of (process.argv[2] ? process.argv.slice(2) : ['course_tawheed.json', 'course_amr.json', 'course_adab.json'])) {
  const c = require(path.join(D, file));
  const cdir = path.join(outDir, c.slug);
  fs.mkdirSync(cdir, { recursive: true });
  const seed = {
    slug: c.slug,
    title: `${c.title_ur} · ${c.title_en}`,
    description: `${c.description_ur}\n\n${c.description_en}`,
    lessons: [],
  };
  const all = [];
  c.lessons.forEach((l, i) => {
    const n = i + 1;
    const questions = l.quiz.map(shuffleQuestion);
    all.push(...questions);
    const quiz = { title: `سبق ${n} کا کوئز · Lesson ${n} Quiz`, questions };
    fs.writeFileSync(path.join(cdir, `lesson-${n}.html`), pdfHtml(c, l, n, quiz));
    seed.lessons.push({
      order: n,
      title: `${l.title_ur} · ${l.title_en}`,
      content: lessonBody(l),
      pdf: `lesson-${n}.pdf`,
      pdf_name: `${c.slug}-lesson-${n}.pdf`,
      quiz: { title: quiz.title, passing_percentage: 70, questions: questions.map(({ question, options, correct }) => ({ question, options, correct })) },
    });
  });
  seed.final_quiz = { title: `${c.final_quiz_title_ur} · ${c.final_quiz_title_en}`, passing_percentage: 70, questions: all.map(({ question, options, correct }) => ({ question, options, correct })) };
  fs.writeFileSync(path.join(cdir, 'course.json'), JSON.stringify(seed, null, 1));
  const dist = [0, 0, 0, 0]; all.forEach((q) => dist[q.correct]++);
  counts.push(`${c.slug}: ${seed.lessons.length} lessons, ${all.length} questions, right answer spread A-D ${dist.join('/')}`);
}
console.log(counts.join('\n'));
