// Course cover images (1200x675). Safe area, measured on the live site
// (6 Dec 2026): the website card shows about 1.5:1 (about 95px cut from each
// side) with the category badge over the top-left corner (to about y=140),
// and the app shows about 2.1:1 (about 55px cut from top and bottom). All
// text, the icon and the logo stay inside x 130..1070, y 150..615.
const fs = require('fs');
const path = require('path');
const out = path.join(__dirname, 'covers');
fs.mkdirSync(out, { recursive: true });
const logo = process.env.SALLAAMTI_LOGO || 'file:///C:/xampp/htdocs/sallaamti/public/images/sallaamti-logo.png';

const covers = [
  { slug: 'tawheed-quran-ki-roshni-mein', bg1: '#022c22', bg2: '#065f46', accent: '#e9c46a',
    en: 'TAWHEED', enSub: 'The Oneness of Allah in the Light of the Quran',
    ur: 'توحید', urSub: 'قرآن کی روشنی میں', lessons: 6, icon: 'star' },
  { slug: 'quran-ke-ahkam-kya-karein-kya-na-karein', bg1: '#0b1f3a', bg2: '#134e6f', accent: '#f4c95d',
    en: "THE QURAN'S\nDO'S & DON'TS", enSub: 'Enjoining Good, Forbidding Evil',
    ur: 'قرآن کے احکام', urSub: 'کیا کریں، کیا نہ کریں', lessons: 6, icon: 'check' },
  { slug: 'adab-e-quran', bg1: '#3b0d1a', bg2: '#7a1f35', accent: '#f1c27d',
    en: 'ETIQUETTE OF\nTHE QURAN', enSub: 'Touching, keeping, reciting, listening',
    ur: 'آدابِ قرآن', urSub: 'چھونے، پڑھنے اور سننے کے آداب', lessons: 8, icon: 'book' },
  { slug: 'quran-ke-ahkam-kya-karein-para-ba-para', bg1: '#032b1f', bg2: '#0f766e', accent: '#86efac',
    en: "THE QURAN'S\nDO'S", enSub: 'Every command, para by para: 451 verses',
    ur: 'کیا کریں', urSub: 'قرآن کے احکام، پارہ بہ پارہ', lessons: 29, icon: 'tick' },
  { slug: 'quran-ki-mamnuat-kya-na-karein-para-ba-para', bg1: '#3a0a0a', bg2: '#9f1239', accent: '#fca5a5',
    en: "THE QURAN'S\nDON'TS", enSub: 'Every prohibition, para by para: 229 verses',
    ur: 'کیا نہ کریں', urSub: 'قرآن کی ممانعتیں، پارہ بہ پارہ', lessons: 10, icon: 'cross' },
  { slug: 'namaz-ki-suraton-ka-tarjuma', bg1: '#0b1630', bg2: '#1d4e89', accent: '#fbbf24',
    en: 'SURAHS OF\nSALAH', enSub: 'Al-Fatihah and the last ten surahs, understood',
    ur: 'نماز کی سورتیں', urSub: 'ترجمہ اور آسان وضاحت', lessons: 6, icon: 'mihrab' },
  { slug: 'ramazan-aur-roza-quran-ki-roshni-mein', bg1: '#1a0b2e', bg2: '#4c1d95', accent: '#fcd34d',
    en: 'RAMADAN &\nFASTING', enSub: 'In the light of the Quran and Sahih al-Bukhari',
    ur: 'رمضان اور روزہ', urSub: 'قرآن کی روشنی میں', lessons: 6, icon: 'crescent' },
  { slug: 'quran-mein-nikah-aur-khandan', bg1: '#3b0a1e', bg2: '#9d174d', accent: '#fde68a',
    en: 'NIKAH &\nFAMILY', enSub: 'Marriage, parents and children in the Quran',
    ur: 'نکاح اور خاندان', urSub: 'قرآن کی روشنی میں', lessons: 6, icon: 'home' },
  { slug: 'quran-ki-duain', bg1: '#052e2b', bg2: '#0e7490', accent: '#fde047',
    en: 'DUAS FROM\nTHE QURAN', enSub: 'Prayers of the prophets and the righteous',
    ur: 'قرآن کی دعائیں', urSub: 'عربی، ترجمہ اور حوالہ', lessons: 6, icon: 'hands' },
  { slug: 'quran-ke-alfaz-samjhein', bg1: '#1c1917', bg2: '#92400e', accent: '#fcd34d',
    en: 'WORDS OF\nTHE QURAN', enSub: 'Word by word, from the surahs we recite',
    ur: 'قرآن کے الفاظ', urSub: 'لفظی ترجمہ اور معانی', lessons: 6, icon: 'book' },
  { slug: 'luqman-ki-naseehatein', bg1: '#14261a', bg2: '#3f6212', accent: '#fef08a',
    en: 'THE ADVICE\nOF LUQMAN', enSub: 'Raising children with the Quran (31:12-19)',
    ur: 'نصیحتِ لقمان', urSub: 'بچوں کی تربیت قرآن سے', lessons: 6, icon: 'tree', urTop: 18 },
  { slug: 'surah-hujurat-akhlaq-aur-muashra', bg1: '#0c1a2e', bg2: '#0f766e', accent: '#a7f3d0',
    en: 'SURAH\nAL-HUJURAT', enSub: 'Character and society for the social media age',
    ur: 'اخلاق اور معاشرہ', urSub: 'سورۃ الحجرات کی روشنی میں', lessons: 6, icon: 'people' },
  { slug: 'qasas-ul-quran-pichli-qaumon-ke-waqiat', bg1: '#2a1608', bg2: '#9a3412', accent: '#fdba74',
    en: 'STORIES OF\nTHE QURAN', enSub: "'Ad, Thamud, the Cave, Qarun, the Ditch",
    ur: 'قصص القرآن', urSub: 'پچھلی قوموں کے واقعات', lessons: 6, icon: 'scroll' },
  { slug: 'juz-amma-mukhtasar-tafseer', bg1: '#0b1a33', bg2: '#3730a3', accent: '#c7d2fe',
    en: "JUZ 'AMMA", enSub: 'A short tafsir with Bayan ul Quran (Dr. Israr Ahmad)',
    ur: 'پارہ عم کی تفسیر', urSub: 'بیان القرآن کے ساتھ', lessons: 6, icon: 'book', urTop: 34, urSize: 52 },
  { slug: 'bachon-ke-liye-chhoti-suratein-hifz', bg1: '#0e3a5c', bg2: '#0891b2', accent: '#fde047',
    en: 'SHORT SURAHS\nFOR KIDS', enSub: 'Listen, understand, memorise',
    ur: 'بچوں کی سورتیں', urSub: 'سنیں، سمجھیں، یاد کریں', lessons: 6, icon: 'star' },
];

const pattern = (c) => `<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="675" style="position:absolute;inset:0;opacity:.10">
<defs><pattern id="p" width="90" height="90" patternUnits="userSpaceOnUse"><g fill="none" stroke="${c}" stroke-width="2">
<rect x="22.5" y="22.5" width="45" height="45"/><rect x="22.5" y="22.5" width="45" height="45" transform="rotate(45 45 45)"/>
<circle cx="45" cy="45" r="9"/><path d="M0 0 L22.5 22.5 M90 0 L67.5 22.5 M0 90 L22.5 67.5 M90 90 L67.5 67.5"/></g></pattern></defs>
<rect width="1200" height="675" fill="url(#p)"/></svg>`;

const icons = {
  scroll: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><path d="M26 18 H72 C78 18 80 22 80 26 V78"/><path d="M26 18 C20 18 18 22 18 26 C18 30 20 32 26 32 H30 V82 C30 86 32 88 36 88 H82 C86 88 88 86 88 82 C88 78 86 76 82 76 H40"/><path d="M40 40 H68 M40 50 H68 M40 60 H60"/></g></svg>`,
  people: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><circle cx="30" cy="34" r="9"/><circle cx="70" cy="34" r="9"/><circle cx="50" cy="26" r="10"/><path d="M14 74 C14 58 22 50 30 50 C34 50 37 51 40 53"/><path d="M86 74 C86 58 78 50 70 50 C66 50 63 51 60 53"/><path d="M30 82 C30 62 39 44 50 44 C61 44 70 62 70 82 Z"/></g></svg>`,
  tree: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><path d="M50 90 V48"/><path d="M50 62 L38 52 M50 56 L62 46"/><circle cx="50" cy="34" r="20"/><circle cx="32" cy="42" r="11"/><circle cx="68" cy="42" r="11"/><path d="M36 90 H64"/></g></svg>`,
  hands: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><path d="M47 84 C36 84 26 74 24 60 L20 36 C19 31 25 29 27 34 L31 48 L30 24 C30 19 36 19 36 24 L37 44 L38 20 C38 15 44 15 44 20 L44 46 C44 40 50 40 50 46 L50 70 C50 78 49 84 47 84 Z" transform="translate(-2 0)"/><path d="M53 84 C64 84 74 74 76 60 L80 36 C81 31 75 29 73 34 L69 48 L70 24 C70 19 64 19 64 24 L63 44 L62 20 C62 15 56 15 56 20 L56 46 C56 40 50 40 50 46 L50 70 C50 78 51 84 53 84 Z" transform="translate(2 0)"/><circle cx="50" cy="8" r="2.6" fill="${c}"/></g></svg>`,
  home: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"><path d="M14 48 L50 18 L86 48"/><path d="M24 42 V84 H76 V42"/><path d="M50 74 C40 66 36 61 36 55 C36 50 40 47 44 47 C47 47 49 49 50 51 C51 49 53 47 56 47 C60 47 64 50 64 55 C64 61 60 66 50 74 Z" fill="${c}"/></g></svg>`,
  crescent: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round"><path d="M62 14 A36 36 0 1 0 86 66 A28 28 0 1 1 62 14 Z"/><path d="M74 30 l2.5 6 6 .5 -4.6 4 1.5 6 -5.4 -3.2 -5.4 3.2 1.5 -6 -4.6 -4 6 -.5 Z" fill="${c}"/></g></svg>`,
  mihrab: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round"><path d="M22 88 V44 C22 26 36 14 50 8 C64 14 78 26 78 44 V88 Z"/><path d="M34 88 V50 C34 40 42 32 50 28 C58 32 66 40 66 50 V88"/><path d="M14 88 H86"/><circle cx="50" cy="18" r="2.4" fill="${c}"/><path d="M40 70 h20 M40 78 h20" stroke-width="1.6" opacity=".7"/></g></svg>`,
  star: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.4"><rect x="20" y="20" width="60" height="60"/><rect x="20" y="20" width="60" height="60" transform="rotate(45 50 50)"/><circle cx="50" cy="50" r="16"/><circle cx="50" cy="50" r="4" fill="${c}"/></g></svg>`,
  check: () => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="32" cy="50" r="21" stroke="#4ade80"/><path d="M21 50 l8 8 l14 -16" stroke="#4ade80"/><circle cx="70" cy="50" r="21" stroke="#f87171"/><path d="M62 42 l16 16 M78 42 l-16 16" stroke="#f87171"/></g></svg>`,
  tick: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="50" cy="50" r="38"/><path d="M31 51 l13 13 l25 -28"/></g></svg>`,
  cross: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="5" stroke-linecap="round"><circle cx="50" cy="50" r="38"/><path d="M35 35 l30 30 M65 35 l-30 30"/></g></svg>`,
  book: (c) => `<svg width="230" height="230" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.6" stroke-linejoin="round"><path d="M50 30 C40 24 26 24 16 28 V74 C26 70 40 70 50 76 C60 70 74 70 84 74 V28 C74 24 60 24 50 30 Z"/><path d="M50 30 V76"/><path d="M28 80 L50 88 L72 80"/><path d="M24 40 h16 M24 48 h16 M24 56 h16 M60 40 h16 M60 48 h16 M60 56 h16" stroke-width="1.6" opacity=".7"/></g></svg>`,
};

for (const c of covers) {
  const two = c.en.includes('\n');
  const html = `<!DOCTYPE html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@700&family=Poppins:wght@600;800&display=block" rel="stylesheet">
<style>
html,body{margin:0;width:1200px;height:675px;overflow:hidden}
.c{position:relative;width:1200px;height:675px;background:radial-gradient(circle at 75% 50%, ${c.bg2} 0%, ${c.bg1} 72%);font-family:Poppins,Arial,sans-serif;color:#fff}
.frame{position:absolute;left:112px;right:112px;top:132px;bottom:44px;border:2px solid ${c.accent};border-radius:20px;opacity:.55}
.text{position:absolute;left:150px;top:160px;width:640px}
.en{font-size:${two ? 54 : 84}px;font-weight:800;line-height:1.02;white-space:pre-line;text-shadow:0 4px 18px rgba(0,0,0,.35)}
.ensub{font-size:22px;font-weight:600;opacity:.92;margin-top:8px}
.ur{font-family:'Noto Nastaliq Urdu',serif;font-weight:700;direction:rtl;text-align:left;font-size:${c.urSize || (two ? 58 : 66)}px;line-height:1.5;color:${c.accent};margin-top:${c.urTop || 4}px}
.ursub{font-family:'Noto Nastaliq Urdu',serif;font-weight:700;direction:rtl;text-align:left;font-size:26px;line-height:1.8;opacity:.95;margin-top:${c.urTop ? 30 : 22}px}
.icon{position:absolute;right:150px;top:${two ? 205 : 190}px;filter:drop-shadow(0 0 26px ${c.accent}55)}
.badges{position:absolute;left:150px;bottom:72px;display:flex;gap:10px}
.b{font-size:18px;font-weight:600;padding:7px 15px;border-radius:30px;background:rgba(255,255,255,.12);border:1.5px solid rgba(255,255,255,.35)}
.b.free{background:${c.accent};color:#1f2a1f;border-color:${c.accent}}
.logo{position:absolute;right:150px;bottom:66px;height:52px;padding:6px 12px;background:#fff;border-radius:12px;box-shadow:0 4px 14px rgba(0,0,0,.35)}
</style></head><body><div class="c">
${pattern(c.accent)}<div class="frame"></div>
<div class="icon">${icons[c.icon](c.accent)}</div>
<div class="text"><div class="en">${c.en}</div><div class="ensub">${c.enSub}</div>
<div class="ur">${c.ur}</div><div class="ursub">${c.urSub}</div></div>
<div class="badges"><span class="b free">FREE</span><span class="b">${c.lessons} Lessons</span><span class="b">PDF + Quiz</span><span class="b">Certificate</span></div>
<img class="logo" src="${logo}">
</div></body></html>`;
  fs.writeFileSync(path.join(out, c.slug + '.html'), html);
}

// Preview: each cover as the website card (about 1.5:1, badge on top-left)
// and as the app header (about 2.1:1), to check nothing is cut.
const prev = covers.map((c) => `<div style="display:flex;gap:24px;margin-bottom:24px;align-items:flex-start">
<div style="position:relative;width:427px;height:284px;border-radius:16px;overflow:hidden"><img src="${c.slug}.png" style="width:100%;height:100%;object-fit:cover">
<span style="position:absolute;left:20px;top:22px;background:#0d6b6b;color:#fff;font:600 16px Arial;padding:6px 16px;border-radius:20px">Category Name</span></div>
<div style="width:360px;height:170px;overflow:hidden;border-radius:8px"><img src="${c.slug}.png" style="width:100%;height:100%;object-fit:cover"></div></div>`).join('');
fs.writeFileSync(path.join(out, 'preview.html'), `<!DOCTYPE html><html><body style="margin:20px;background:#f5f1e8">${prev}</body></html>`);
console.log('written', covers.length);
