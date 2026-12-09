// Renders out/<slug>/lesson-N.html to PDF with headless Chrome and copies the
// PDFs and course.json into database/data/courses/<slug>/.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const out = path.join(__dirname, 'out');
const dest = path.join(__dirname, '..');
for (const slug of ['quran-ke-ahkam-kya-karein-para-ba-para', 'quran-ki-mamnuat-kya-na-karein-para-ba-para']) {
  const src = path.join(out, slug);
  const dst = path.join(dest, slug);
  fs.mkdirSync(dst, { recursive: true });
  const lessons = fs.readdirSync(src).filter((f) => /^lesson-\d+\.html$/.test(f));
  for (const f of lessons) {
    const pdf = path.join(dst, f.replace('.html', '.pdf'));
    execFileSync(chrome, ['--headless=new', '--disable-gpu', '--no-pdf-header-footer', '--virtual-time-budget=20000', `--print-to-pdf=${pdf}`, 'file:///' + path.join(src, f).replace(/\\/g, '/')], { stdio: 'ignore' });
    if (!fs.existsSync(pdf) || fs.statSync(pdf).size < 10000) throw new Error('PDF failed: ' + pdf);
  }
  fs.copyFileSync(path.join(src, 'course.json'), path.join(dst, 'course.json'));
  console.log(slug, lessons.length, 'PDFs');
}
