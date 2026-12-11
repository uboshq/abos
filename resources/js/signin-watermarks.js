/**
 * ⭐ লগইনের জলছাপ লোগো — মাপা ঘরে, দুই পাশে আয়নার মতো (মালিক, ২ ডিসেম্বর ২০২৬; NEXUS-এর চূড়ান্ত নমুনার `gridPlace()` হুবহু,
 *   কেবল ABOS-এর জমিনের নাম: বৃত্ত `[data-sig-circle]`, "A" জলছাপ `[data-sig-big]`, কার্ড `[data-sig-card]`, কোণের বোতাম `[data-sig-corner]`)।
 *
 * পর্দা ১২ কলাম × ১১ সারিতে কাটা; বৃত্ত, কার্ড, "A" বা কোণের বোতাম ছোঁয়া ঘর খালি থাকে। একটা ঘর কেবল তখনই নেওয়া হয় যখন কার্ডের
 * ওপারে তার আয়নার ঘরও খালি — দুই পাশ এক আকার। আগে ব্র্যান্ড, তারপর বাছাই, উপরের, বাকি পণ্য, শেষে কিনারার; জায়গা না থাকলে লুকায়।
 * একই পর্দা সবসময় একই ছবি দেয়; মাপ বদলালে আবার গোনা।
 */
export function placeWatermarks(ground) {
    const marks = [...ground.querySelectorAll('[data-wm]')];
    if (!marks.length) return;

    const W = innerWidth;
    const H = innerHeight;
    const X0 = W * 0.045;
    const Y0 = H * 0.02;
    // ⭐ ছোট পর্দায় (১৬০০-এর নিচে) ঘর ছোট — বৃত্তের ফাঁকেও লোগো ধরে (মালিক, ২ ডিসেম্বর ২০২৬: ১৩৬৬-এ মাত্র ২টা দেখাত → "হ্যা", বেশি চাই)
    const small = W < 1600;
    const COLS = small ? 16 : 12;
    const ROWS = small ? 14 : 11;
    const cw = (W - 2 * X0) / COLS;
    const ch = (H - 2 * Y0) / ROWS;
    const box = (el, p) => {
        const r = el.getBoundingClientRect();

        return { x: r.left - p, y: r.top - p, w: r.width + 2 * p, h: r.height + 2 * p };
    };
    const circles = [...document.querySelectorAll('[data-sig-circle]')].map((e) => {
        const r = e.getBoundingClientRect();

        return { cx: r.left + r.width / 2, cy: r.top + r.height / 2, r: r.width / 2 };
    });
    const blocks = [
        ...[...document.querySelectorAll('[data-sig-card]')].map((e) => box(e, 10)),
        ...[...document.querySelectorAll('[data-sig-corner]')].map((e) => box(e, 6)),
        ...[...document.querySelectorAll('[data-sig-big]')].map((e) => box(e, 0)),
    ];
    const hit = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
    const inC = (a, c) => {
        const nx = Math.max(a.x, Math.min(c.cx, a.x + a.w));
        const ny = Math.max(a.y, Math.min(c.cy, a.y + a.h));

        return (nx - c.cx) ** 2 + (ny - c.cy) ** 2 < c.r ** 2;
    };

    const PAD = 0.12;
    const free = new Map();
    for (let r = 0; r < ROWS; r++) {
        for (let c = 0; c < COLS; c++) {
            const a = { x: X0 + c * cw + cw * PAD, y: Y0 + r * ch + ch * PAD, w: cw * (1 - 2 * PAD), h: ch * (1 - 2 * PAD) };
            if (blocks.some((b) => hit(a, b)) || circles.some((k) => inC(a, k))) continue;
            free.set(`${r},${c}`, { ...a, r, c });
        }
    }

    const pairs = [];
    for (let r = 0; r < ROWS; r++) {
        for (let c = COLS / 2 - 1; c >= 0; c--) {
            const L = free.get(`${r},${c}`);
            const R = free.get(`${r},${COLS - 1 - c}`);
            if (L && R) pairs.push([L, R]);
        }
    }
    pairs.sort((p, q) => p[0].r - q[0].r || q[0].c - p[0].c);
    const slots = [];
    pairs.forEach(([L, R]) => slots.push(L, R));
    // ⓘ আয়নার জোড়া শেষ হলে একা খালি ঘরও — উপর থেকে নিচে, কার্ডের কাছ থেকে বাইরে (কারো উপরে কখনো নয়)
    const used = new Set(slots);
    [...free.values()].filter((x) => !used.has(x))
        .sort((p, q) => p.r - q.r || Math.abs(p.c - (COLS - 1) / 2) - Math.abs(q.c - (COLS - 1) / 2))
        .forEach((x) => slots.push(x));

    const kind = (m) => m.dataset.wm.split(' ');
    const has = (m, k) => kind(m).includes(k);
    const rank = (m) => (has(m, 'br') ? 0 : has(m, 'pr') ? 2 : /lockup|ubd/.test(m.getAttribute('src')) ? 1 : 3);
    const hls = marks.filter((m) => has(m, 'hl'));
    const top = marks.filter((m) => has(m, 'top'));
    const edges = marks.filter((m) => has(m, 'edge'));
    const middle = marks.filter((m) => !has(m, 'hl') && !has(m, 'top') && !has(m, 'edge'))
        .map((m, i) => [m, i]).sort((a, b) => rank(a[0]) - rank(b[0]) || a[1] - b[1]).map((x) => x[0]);
    const queue = [...middle.filter((m) => has(m, 'br')), ...top, ...hls, ...middle.filter((m) => !has(m, 'br')), ...edges];

    queue.forEach((m, i) => {
        const cell = slots[i];
        if (!cell) {
            m.style.display = 'none';

            return;
        }
        const ar = m.naturalHeight && m.naturalWidth ? m.naturalHeight / m.naturalWidth : 0.35;
        const k = has(m, 'big') ? 1.22 : 1;
        let w = cell.w * k;
        let h = w * ar;
        if (h > cell.h * k) {
            h = cell.h * k;
            w = h / ar;
        }
        m.style.display = '';
        m.style.width = `${w}px`;
        m.style.left = `${cell.x + (cell.w - w) / 2}px`;
        m.style.top = `${cell.y + (cell.h - h) / 2}px`;
    });
}

export function bootWatermarks() {
    const ground = document.querySelector('[data-sig-ground]');
    if (!ground) return;
    const marks = [...ground.querySelectorAll('[data-wm]')];
    const go = () => requestAnimationFrame(() => placeWatermarks(ground));
    // ⓘ ছবি নামে পাতা পুরো খোলার পরে (`data-src`) — প্রথম পর্দা (কার্ড, লোগো) আগে; জায়গা বসে সব ছবি এলে, আগের মতোই একবারে
    const fetchAll = () => Promise.all(marks.map((m) => new Promise((r) => {
        m.onload = r;
        m.onerror = r;
        if (m.dataset.src && !m.getAttribute('src')) m.src = m.dataset.src;
        if (m.complete && m.getAttribute('src')) r();
    }))).then(go);
    const later = () => ('requestIdleCallback' in window ? requestIdleCallback(fetchAll, { timeout: 1500 }) : setTimeout(fetchAll, 200));
    if (document.readyState === 'complete') later();
    else addEventListener('load', later, { once: true });
    let t;
    addEventListener('resize', () => {
        clearTimeout(t);
        t = setTimeout(go, 120);
    });
}

/*
 * ⭐ লগইনের ⋮ নিয়ন্ত্রণ — পটভূমি (ABOS-এর নিজেরটা প্রথমে, তারপর ১৯টা ছবি), কাচের চার মাপ আর তিন ধাঁচ (নমুনার হুবহু মান)।
 * ⓘ ঢোকার আগের পাতা — মানুষ জানা নেই, তাই বাছাই এই ব্রাউজারে (localStorage); বাইরে চাপ দিলে বা Esc-এ বন্ধ।
 */
const PRESETS = { max: { t: 100, b: 0, s: 100, r: 60 }, site: { t: 0, b: 26, s: 100, r: 0 }, frost: { t: 20, b: 30, s: 60, r: 0 } };

export function bootSigninGlass() {
    const sheet = document.querySelector('[data-sig-sheet]');
    const more = document.querySelector('[data-sig-more]');
    if (!sheet || !more) return;
    const root = document.documentElement;
    const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k) || 'null') ?? d; } catch { return d; } };
    const write = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* ⓘ ব্যক্তিগত মোডে চুপ */ } };

    let glass = read('abos.loginGlass', { ...PRESETS.max });
    const apply = () => {
        root.style.setProperty('--gf', (1 - glass.t / 100).toFixed(2));
        root.style.setProperty('--gb', `${glass.b}px`);
        root.style.setProperty('--gs', (glass.s / 100).toFixed(2));
        document.getElementById('sig-lens-map')?.setAttribute('scale', String(glass.r));
        sheet.querySelectorAll('input[type=range]').forEach((i) => { i.value = glass[i.name]; });
        sheet.querySelectorAll('[data-preset]').forEach((b) => {
            const p = PRESETS[b.dataset.preset];
            b.setAttribute('aria-pressed', String(p.t === glass.t && p.b === glass.b && p.s === glass.s && p.r === glass.r));
        });
        write('abos.loginGlass', glass);
    };
    sheet.querySelectorAll('input[type=range]').forEach((i) => i.addEventListener('input', () => { glass = { ...glass, [i.name]: +i.value }; apply(); }));
    sheet.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => { glass = { ...PRESETS[b.dataset.preset] }; apply(); }));
    apply();

    const pic = document.querySelector('[data-sig-pic]');
    const pickGround = (button, save) => {
        const src = button.dataset.src || '';
        root.classList.toggle('sig-picture', src !== '');
        root.classList.toggle('sig-dark', button.dataset.dark === '1');
        if (src && pic) pic.style.backgroundImage = `url('${src}')`;
        sheet.querySelectorAll('[data-ground]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        if (save) write('abos.loginGround', button.dataset.ground);
        requestAnimationFrame(fitSignature);
    };
    const grounds = [...sheet.querySelectorAll('[data-ground]')];
    grounds.forEach((b) => b.addEventListener('click', () => pickGround(b, true)));
    const saved = grounds.find((b) => b.dataset.ground === read('abos.loginGround', 'abos')) || grounds[0];
    if (saved) pickGround(saved, false);

    const close = () => { sheet.hidden = true; more.setAttribute('aria-expanded', 'false'); };
    more.addEventListener('click', (e) => { e.stopPropagation(); sheet.hidden = !sheet.hidden; more.setAttribute('aria-expanded', String(!sheet.hidden)); });
    document.addEventListener('click', (e) => { if (!sheet.hidden && !e.target.closest('[data-sig-sheet]')) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !sheet.hidden) { close(); more.focus(); } });
}

/* ⭐ স্লোগান নামের সমান চওড়া — ফাঁক অক্ষরের মাঝে; লোগো + "Version" তারিখের লাইনের সমান — লোগো বাড়ে। মাপা হয় Range দিয়ে, ঘর দিয়ে নয় */
export function fitSignature() {
    const width = (el) => { const r = document.createRange(); r.selectNodeContents(el); return r.getBoundingClientRect().width; };
    // ⓘ আদির লাইভে একই স্বাক্ষর দুই জায়গায় (কার্ড + চওড়া পর্দার কোণ) — প্রত্যেকটা আলাদা মাপা; লুকানোটা (display:none, ঘর নেই) বাদ
    //    (মালিক, ১১ ডিসেম্বর ২০২৬); ABOS-এ একটাই, হিসাব হুবহু আগের মতো
    document.querySelectorAll('[data-sig-name]').forEach((box) => {
        const name = box.querySelector('b');
        const slogan = box.querySelector('em');
        if (!name || !slogan || box.getClientRects().length === 0) return;
        slogan.style.letterSpacing = '0px';
        const n = Math.max(1, slogan.textContent.trim().length - 1);
        const ls = (width(name) - width(slogan)) / n;
        slogan.style.letterSpacing = `${ls}px`;
        slogan.style.marginInlineEnd = `${-ls}px`;
    });
    document.querySelectorAll('[data-sig-ver]').forEach((ver) => {
        const dates = ver.closest('[data-release-line]')?.parentElement?.querySelector('[data-release-dates]');
        if (!dates || ver.getClientRects().length === 0) return;
        const img = ver.querySelector('img');
        const txt = ver.querySelector('span');
        const gap = parseFloat(getComputedStyle(ver).columnGap) || 8;
        if (img && txt) img.style.width = `${Math.max(60, width(dates) - width(txt) - gap)}px`;
    });
}
