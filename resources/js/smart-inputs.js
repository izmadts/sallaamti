// Smart form inputs for every website form (owner, 24 Dec 2026: "website forms
// bhi isi tarah bana do"). Same behaviour as the member and NC apps: people
// type the way they like, the field shapes the value as they go, a short
// Urdu/English hint shows the expected shape, and a message appears under the
// field the moment something cannot be right. The server (NormalizeFormInput)
// stores the final shape, so nothing here is the only safety net.
//
// It works by field name, so existing Blade forms need no change:
//   phone fields  → numeric keyboard, Urdu digits converted, only digits / one +
//   cnic_number   → numeric keyboard, dashes added (12345-1234567-1)
//   name fields   → no digits or symbols, double spaces removed
//   date_of_birth → three dropdowns (day / month / year), age shown beside it
// A field can opt out with data-smart="off".

const PHONE = ['phone', 'mobile', 'mobile_number', 'whatsapp', 'whatsapp_number', 'guardian_contact', 'guardian_phone', 'contact_number', 'father_phone', 'mother_phone'];
const NAMES = ['name', 'full_name', 'guardian_name', 'student_name', 'father_name', 'mother_name'];

const STAFF_AREA = /^\/(admin|teacher|counselor|matchmaker|blog-manage)\b/;

const isUrdu = () => (document.documentElement.lang || '').startsWith('ur');
const t = (en, ur) => (isUrdu() ? ur : en);

function asciiDigits(s) {
    return s.replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d));
}

export function normalizePhone(raw) {
    let s = asciiDigits((raw || '').trim());
    const plus = s.startsWith('+');
    s = s.replace(/\D/g, '');
    if (!s) return null;
    if (!plus && s.startsWith('00')) s = s.slice(2);
    else if (!plus) {
        if (s.length === 11 && s.startsWith('03')) s = '92' + s.slice(1);
        if (s.length === 10 && s.startsWith('3')) s = '92' + s;
        // Owner, 2 Jan 2027: without + or 00 only a Pakistani mobile is taken;
        // "716210680" (03 left out) was saved as the foreign +716210680.
        if (!s.startsWith('92')) return null;
    }
    if (s.startsWith('92')) return /^923\d{9}$/.test(s) ? '0' + s.slice(2) : null;
    // Abroad: a country code (never 0) and 10 to 15 digits in all.
    return s.length >= 10 && s.length <= 15 && !s.startsWith('0') ? '+' + s : null;
}

function hint(input, text) {
    if (input.dataset.smartHint) return;
    const p = document.createElement('p');
    p.className = 'mt-1 text-xs text-gray-500';
    p.textContent = text;
    input.dataset.smartHint = '1';
    input.insertAdjacentElement('afterend', p);
}

function message(input, text) {
    let el = input.parentElement.querySelector(':scope > [data-smart-error]');
    if (!text) {
        el?.remove();
        input.classList.remove('border-red-500');
        input.setCustomValidity('');
        return;
    }
    if (!el) {
        el = document.createElement('p');
        el.dataset.smartError = '1';
        el.className = 'mt-1 text-xs font-medium text-red-600';
        input.insertAdjacentElement('afterend', el);
    }
    el.textContent = text;
    input.classList.add('border-red-500');
    input.setCustomValidity(text);
}

function enhancePhone(input) {
    input.type = 'tel';
    input.inputMode = 'tel';
    input.autocomplete ||= 'tel';
    if (!input.placeholder) input.placeholder = '0300 1234567';
    hint(input, t('e.g. 0300 1234567, or abroad +44 7700 900123', 'مثلاً 0300 1234567، بیرون ملک +44 7700 900123'));
    input.addEventListener('input', () => {
        const v = asciiDigits(input.value);
        const plus = v.trimStart().startsWith('+');
        const clean = (plus ? '+' : '') + v.replace(/\D/g, '').slice(0, 15);
        if (clean !== input.value) input.value = clean;
        if (input.dataset.smartTouched) check();
    });
    const check = () => {
        const v = input.value.trim();
        message(input, v && !normalizePhone(v) ? t('Please enter a correct mobile number (Pakistan: 03XX XXXXXXX; abroad with the country code, e.g. +44)', 'درست موبائل نمبر لکھیں (پاکستان: 03XX XXXXXXX، بیرون ملک ملک کے کوڈ کے ساتھ، جیسے +44)') : '');
    };
    input.addEventListener('blur', () => {
        input.dataset.smartTouched = '1';
        const n = normalizePhone(input.value);
        if (n) input.value = n;
        check();
    });
}

function enhanceCnic(input) {
    input.inputMode = 'numeric';
    input.maxLength = 15;
    if (!input.placeholder) input.placeholder = '12345-1234567-1';
    hint(input, t('13 digits, the dashes are added for you', '13 ہندسے، ڈیش خود لگ جائیں گے'));
    const shape = () => {
        const d = asciiDigits(input.value).replace(/\D/g, '').slice(0, 13);
        let out = '';
        for (let i = 0; i < d.length; i++) out += (i === 5 || i === 12 ? '-' : '') + d[i];
        if (out !== input.value) input.value = out;
        return d.length;
    };
    shape();
    input.addEventListener('input', shape);
    input.addEventListener('blur', () => {
        const n = shape();
        message(input, n && n !== 13 ? t('CNIC must have 13 digits', 'شناختی کارڈ نمبر 13 ہندسوں کا ہونا چاہیے') : '');
    });
}

function enhanceName(input) {
    input.autocapitalize = 'words';
    input.addEventListener('input', () => {
        const v = asciiDigits(input.value).replace(/[0-9@#$%^&*_=+<>{}[\]|\\/~`"!?;:]/g, '').replace(/\s{2,}/g, ' ');
        if (v !== input.value) input.value = v;
    });
    input.addEventListener('blur', () => {
        input.value = input.value.trim();
    });
}

// <input type="date" name="date_of_birth"> → day / month / year dropdowns that
// keep the original input (now hidden) filled as YYYY-MM-DD for the server.
function enhanceDob(input) {
    const now = new Date();
    const minAge = parseInt(input.dataset.minAge || '18', 10);
    const maxAge = parseInt(input.dataset.maxAge || '100', 10);
    const months = isUrdu()
        ? ['جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر']
        : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const [y0, m0, d0] = (input.value || '').split('-').map((x) => parseInt(x, 10));
    const wrap = document.createElement('div');
    wrap.className = 'mt-1 flex gap-2 items-center flex-wrap';
    const mk = (label, opts, val) => {
        const s = document.createElement('select');
        s.className = (input.className || '').replace(/\bw-full\b/, '') + ' rounded-md border-gray-300';
        s.setAttribute('aria-label', label);
        s.innerHTML = `<option value="">${label}</option>` + opts.map(([v, txt]) => `<option value="${v}"${v === val ? ' selected' : ''}>${txt}</option>`).join('');
        wrap.appendChild(s);
        return s;
    };
    const day = mk(t('Day', 'دن'), Array.from({ length: 31 }, (_, i) => [i + 1, i + 1]), d0);
    const month = mk(t('Month', 'مہینہ'), months.map((m, i) => [i + 1, m]), m0);
    const years = [];
    for (let y = now.getFullYear() - minAge; y >= now.getFullYear() - maxAge; y--) years.push([y, y]);
    const year = mk(t('Year', 'سال'), years, y0);
    const age = document.createElement('span');
    age.className = 'text-sm font-medium text-emerald-700';
    wrap.appendChild(age);
    const sync = () => {
        const y = parseInt(year.value, 10), m = parseInt(month.value, 10);
        let d = parseInt(day.value, 10);
        if (y && m && d) {
            const last = new Date(y, m, 0).getDate();
            if (d > last) { d = last; day.value = String(last); }
            input.value = `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
            let a = now.getFullYear() - y;
            if (now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d)) a--;
            age.textContent = t(`${a} years`, `${a} سال`);
        } else {
            input.value = '';
            age.textContent = '';
        }
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    [day, month, year].forEach((s) => s.addEventListener('change', sync));
    input.type = 'hidden';
    input.insertAdjacentElement('afterend', wrap);
    if (y0 && m0 && d0) sync();
}

// City: live suggestions from the same city list the apps use
// (/api/v1/meta/cities). Pakistan first (or the country picked in the same
// form), the whole world if nothing matches. On leaving the field, a typed
// name that matches a city (any case) takes the list's spelling, so
// "lahore", "LAHORE " and "Lahore" are stored the same way.
function enhanceCity(input) {
    const listId = 'smart-city-' + Math.random().toString(36).slice(2);
    const list = document.createElement('datalist');
    list.id = listId;
    input.setAttribute('list', listId);
    input.autocomplete = 'off';
    input.insertAdjacentElement('afterend', list);
    if (!input.placeholder) input.placeholder = t('Start typing, e.g. Lah…', 'لکھنا شروع کریں، مثلاً Lah…');
    let last = [];
    let timer;
    const country = () => input.form?.querySelector('[name="country"]')?.value || 'Pakistan';
    const fetchCities = async (q, c) => {
        const url = '/api/v1/meta/cities?search=' + encodeURIComponent(q) + (c ? '&country=' + encodeURIComponent(c) : '');
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' } });
            return r.ok ? (await r.json()).cities || [] : [];
        } catch (e) {
            return [];
        }
    };
    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (q.length < 2) return;
        timer = setTimeout(async () => {
            let cities = await fetchCities(q, country());
            if (cities.length === 0) cities = await fetchCities(q, null);
            last = cities;
            list.innerHTML = cities.map((c) => `<option value="${c.replace(/"/g, '&quot;')}"></option>`).join('');
        }, 250);
    });
    input.addEventListener('blur', () => {
        const v = input.value.trim().replace(/\s+/g, ' ');
        // Exact match, or the one suggestion the list found for a short form /
        // misspelling ("lhr", "Faislabad"); the server makes the same choice on save.
        const hit = last.find((c) => c.toLowerCase() === v.toLowerCase()) || (v.length >= 3 && last.length === 1 ? last[0] : null);
        input.value = hit || v.replace(/\b([a-z])/g, (m) => m.toUpperCase());
    });
}

// Age typed as a number (e.g. "Become a Nikah Counselor", Quran admission):
// day / month / year dropdowns underneath fill the age in, so nobody has to
// work it out; typing the number still works.
function enhanceAge(input) {
    const now = new Date();
    const minAge = parseInt(input.min || '3', 10);
    const maxAge = parseInt(input.max || '100', 10);
    input.inputMode = 'numeric';
    const months = isUrdu()
        ? ['جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر']
        : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const box = document.createElement('div');
    box.className = 'mt-2';
    const label = document.createElement('p');
    label.className = 'text-xs text-gray-500 mb-1';
    label.textContent = t('Or choose the date of birth and the age is filled in:', 'یا تاریخ پیدائش چنیں، عمر خود لکھی جائے گی:');
    const row = document.createElement('div');
    row.className = 'flex gap-2 flex-wrap';
    box.append(label, row);
    const mk = (lab, opts) => {
        const sel = document.createElement('select');
        sel.className = 'rounded-md border-gray-300 text-sm';
        sel.setAttribute('aria-label', lab);
        sel.innerHTML = `<option value="">${lab}</option>` + opts.map(([v, x]) => `<option value="${v}">${x}</option>`).join('');
        row.appendChild(sel);
        return sel;
    };
    const day = mk(t('Day', 'دن'), Array.from({ length: 31 }, (_, i) => [i + 1, i + 1]));
    const month = mk(t('Month', 'مہینہ'), months.map((m, i) => [i + 1, m]));
    const years = [];
    for (let y = now.getFullYear() - minAge; y >= now.getFullYear() - maxAge; y--) years.push([y, y]);
    const year = mk(t('Year', 'سال'), years);
    const sync = () => {
        const y = parseInt(year.value, 10), m = parseInt(month.value, 10), d = parseInt(day.value, 10);
        if (!(y && m && d)) return;
        let a = now.getFullYear() - y;
        if (now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d)) a--;
        input.value = String(a);
        input.dispatchEvent(new Event('input', { bubbles: true }));
    };
    [day, month, year].forEach((x) => x.addEventListener('change', sync));
    (input.closest('.auth-input-wrap') || input).insertAdjacentElement('afterend', box);
}

export function enhanceSmartInputs(root = document) {
    root.querySelectorAll('input:not([data-smart-done]):not([data-smart="off"])').forEach((input) => {
        const name = (input.name || '').replace(/\[\]$/, '');
        if (input.type === 'hidden' || input.readOnly) return;
        // Search / filter boxes (GET forms): only the city suggestions, nothing else (a part of a number is fine there).
        if ((input.form?.getAttribute('method') || 'get').toLowerCase() === 'get') {
            if (name === 'city' && (input.type === 'text' || !input.type) && !input.getAttribute('list')) enhanceCity(input);
            return;
        }
        input.dataset.smartDone = '1';
        if (PHONE.includes(name)) enhancePhone(input);
        else if (name === 'cnic_number') enhanceCnic(input);
        // Person names only on member-facing pages: in staff areas "name" can be a fund, course or post name.
        else if (NAMES.includes(name) && (input.type === 'text' || !input.type) && !STAFF_AREA.test(location.pathname)) enhanceName(input);
        else if (name === 'date_of_birth' && input.type === 'date') enhanceDob(input);
        else if ((name === 'age' || name === 'student_age') && input.type === 'number') enhanceAge(input);
        else if ((name === 'city' || name === 'city_state') && (input.type === 'text' || !input.type) && !input.getAttribute('list')) enhanceCity(input);
    });
}

document.addEventListener('DOMContentLoaded', () => enhanceSmartInputs());
// Forms that appear later (modals, Livewire, Alpine x-if) get the same help.
new MutationObserver(() => enhanceSmartInputs()).observe(document.documentElement, { childList: true, subtree: true });
