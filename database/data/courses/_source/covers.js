// Course cover images (1200x675): bold English + Urdu titles, one colour per
// course, Islamic geometric pattern, gold accents. Rendered with Edge.
const fs = require('fs');
const path = require('path');
const out = path.join(__dirname, 'covers');
fs.mkdirSync(out, { recursive: true });
const logo = 'file:///C:/xampp/htdocs/sallaamti/public/images/sallaamti-logo.png';

const covers = [
  {
    slug: 'tawheed-quran-ki-roshni-mein',
    bg1: '#022c22', bg2: '#065f46', accent: '#e9c46a',
    kicker: 'AQEEDAH · LESSON 1 OF YOUR JOURNEY',
    en: 'TAWHEED', enSub: 'The Oneness of Allah in the Light of the Quran',
    ur: 'توحید', urSub: 'قرآن کی روشنی میں',
    lessons: 6, icon: 'star',
  },
  {
    slug: 'quran-ke-ahkam-kya-karein-kya-na-karein',
    bg1: '#0b1f3a', bg2: '#134e6f', accent: '#f4c95d',
    kicker: 'ONLY FROM THE QURAN',
    en: "THE QURAN'S\nDO'S & DON'TS", enSub: 'Enjoining Good, Forbidding Evil',
    ur: 'قرآن کے احکام', urSub: 'کیا کریں، کیا نہ کریں',
    lessons: 6, icon: 'check',
  },
  {
    slug: 'adab-e-quran',
    bg1: '#3b0d1a', bg2: '#7a1f35', accent: '#f1c27d',
    kicker: 'RESPECT · RECITE · REFLECT',
    en: 'ETIQUETTE OF\nTHE QURAN', enSub: 'Touching, keeping, reciting and listening',
    ur: 'آدابِ قرآن', urSub: 'چھونے، پڑھنے اور سننے کے آداب',
    lessons: 8, icon: 'book',
  },
];

// Eight-point star tile (khatam), drawn as an SVG pattern.
const pattern = (c) => `<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="675" style="position:absolute;inset:0;opacity:.10">
<defs><pattern id="p" width="90" height="90" patternUnits="userSpaceOnUse">
<g fill="none" stroke="${c}" stroke-width="2">
<rect x="22.5" y="22.5" width="45" height="45"/><rect x="22.5" y="22.5" width="45" height="45" transform="rotate(45 45 45)"/>
<circle cx="45" cy="45" r="9"/><path d="M0 0 L22.5 22.5 M90 0 L67.5 22.5 M0 90 L22.5 67.5 M90 90 L67.5 67.5"/>
</g></pattern></defs><rect width="1200" height="675" fill="url(#p)"/></svg>`;

const icons = {
  star: (c) => `<svg width="300" height="300" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.2"><rect x="20" y="20" width="60" height="60"/><rect x="20" y="20" width="60" height="60" transform="rotate(45 50 50)"/><circle cx="50" cy="50" r="16"/><circle cx="50" cy="50" r="4" fill="${c}"/></g></svg>`,
  check: (c) => `<svg width="300" height="300" viewBox="0 0 100 100"><g fill="none" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><circle cx="34" cy="50" r="22" stroke="#4ade80"/><path d="M23 50 l8 8 l14 -16" stroke="#4ade80"/><circle cx="72" cy="50" r="22" stroke="#f87171"/><path d="M64 42 l16 16 M80 42 l-16 16" stroke="#f87171"/></g></svg>`,
  book: (c) => `<svg width="300" height="300" viewBox="0 0 100 100"><g fill="none" stroke="${c}" stroke-width="2.4" stroke-linejoin="round"><path d="M50 30 C40 24 26 24 16 28 V74 C26 70 40 70 50 76 C60 70 74 70 84 74 V28 C74 24 60 24 50 30 Z"/><path d="M50 30 V76"/><path d="M28 80 L50 88 L72 80"/><path d="M24 40 h16 M24 48 h16 M24 56 h16 M60 40 h16 M60 48 h16 M60 56 h16" stroke-width="1.6" opacity=".7"/></g></svg>`,
};

for (const c of covers) {
  const html = `<!DOCTYPE html><html><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@700&family=Poppins:wght@600;800&display=block" rel="stylesheet">
<style>
html,body{margin:0;width:1200px;height:675px;overflow:hidden}
.c{position:relative;width:1200px;height:675px;background:radial-gradient(circle at 78% 45%, ${c.bg2} 0%, ${c.bg1} 70%);font-family:Poppins,Arial,sans-serif;color:#fff}
.frame{position:absolute;inset:18px;border:3px solid ${c.accent};border-radius:22px;opacity:.85}
.frame2{position:absolute;inset:28px;border:1px solid ${c.accent};border-radius:16px;opacity:.45}
.icon{position:absolute;right:70px;top:150px;opacity:.95;filter:drop-shadow(0 0 30px ${c.accent}55)}
.text{position:absolute;left:78px;top:80px;width:760px}
.kicker{font-size:21px;font-weight:600;letter-spacing:3px;color:${c.accent}}
.en{font-size:${c.en.includes('\n') ? 66 : 96}px;font-weight:800;line-height:1.02;margin-top:10px;white-space:pre-line;text-shadow:0 4px 18px rgba(0,0,0,.35)}
.ensub{font-size:25px;font-weight:600;opacity:.92;margin-top:10px}
.ur{font-family:'Noto Nastaliq Urdu',serif;font-weight:700;direction:rtl;text-align:left;font-size:72px;line-height:1.45;color:${c.accent};margin-top:6px}
.ursub{font-family:'Noto Nastaliq Urdu',serif;font-weight:700;direction:rtl;text-align:left;font-size:30px;line-height:1.8;color:#fff;opacity:.95;margin-top:30px}
.ur small{font-size:30px;color:#fff;opacity:.92}
.badges{position:absolute;left:78px;bottom:96px;display:flex;gap:12px}
.b{font-size:20px;font-weight:600;padding:9px 18px;border-radius:30px;background:rgba(255,255,255,.12);border:1.5px solid rgba(255,255,255,.35)}
.b.free{background:${c.accent};color:#1f2a1f;border-color:${c.accent}}
.logo{position:absolute;right:58px;bottom:66px;height:64px;padding:8px 16px;background:#fff;border-radius:16px;box-shadow:0 4px 14px rgba(0,0,0,.35)}
</style></head><body><div class="c">
${pattern(c.accent)}
<div class="frame"></div><div class="frame2"></div>
<div class="icon">${icons[c.icon](c.accent)}</div>
<div class="text">
<div class="kicker">${c.kicker}</div>
<div class="en">${c.en}</div>
<div class="ensub">${c.enSub}</div>
<div class="ur">${c.ur}</div>
<div class="ursub">${c.urSub}</div>
</div>
<div class="badges"><span class="b free">FREE</span><span class="b">${c.lessons} Lessons</span><span class="b">PDF + Quiz</span><span class="b">Certificate</span><span class="b">اردو · English</span></div>
<img class="logo" src="${logo}">
</div></body></html>`;
  fs.writeFileSync(path.join(out, c.slug + '.html'), html);
}
console.log('written', covers.length);
