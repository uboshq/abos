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
const PRESETS = {
    max: { t: 100, b: 0, s: 100, r: 60 }, site: { t: 0, b: 26, s: 100, r: 0 }, frost: { t: 20, b: 30, s: 60, r: 0 },
    // ⭐ Managio-র চার ধাপ — সবচেয়ে স্বচ্ছ, স্বচ্ছ (শুরু), মাঝারি, ঘন (মালিক, ১৩ ডিসেম্বর ২০২৬, নমুনা ৫)
    mg1: { t: 85, b: 10, s: 100, r: 60 }, mg2: { t: 55, b: 24, s: 90, r: 30 }, mg3: { t: 30, b: 28, s: 70, r: 10 }, mg4: { t: 8, b: 30, s: 50, r: 0 },
};

export function bootSigninGlass() {
    const sheet = document.querySelector('[data-sig-sheet]');
    const more = document.querySelector('[data-sig-more]');
    if (!sheet || !more) return;
    const root = document.documentElement;
    const read = (k, d) => { try { return JSON.parse(localStorage.getItem(k) || 'null') ?? d; } catch { return d; } };
    const write = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* ⓘ ব্যক্তিগত মোডে চুপ */ } };

    // ⓘ Managio-র পাতা নিজের চাবিতে রাখে আর "স্বচ্ছ" থেকে শুরু — টিল জমিনে পুরো স্বচ্ছ কাচে লেখা পড়া যেত না
    const mg = root.classList.contains('mg');
    const KEY = mg ? 'managio.loginGlass' : 'abos.loginGlass';
    let glass = read(KEY, { ...(mg ? PRESETS.mg2 : PRESETS.max) });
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
        write(KEY, glass);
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

/**
 * ⭐ Managio-র ফেভিকন — চার বিন্দু কেবল কাজ চলার সময় নড়ে: পাতা আসার সময় (লোড শেষ হওয়া পর্যন্ত) আর "প্রবেশ করুন" চাপার পর
 * পরের পাতা আসা পর্যন্ত; চুপ থাকলে স্থির, পাতার লোগোও স্থির (মালিক, ১৩ ডিসেম্বর ২০২৬: "যখন সে কাজ করবে তখন এটা ঘুরবে")।
 * দশ রকম নড়াচড়া এলোমেলো, ~১২ ছবি/সেকেন্ড, ৬৪×৬৪ ক্যানভাসে। ⓘ Safari ফেভিকন নড়ায় না — সেখানে স্থিরই থাকে।
 */
export function bootManagioFavicon() {
    const link = document.querySelector('link[data-mg-favicon]');
    if (!link || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const still = link.href;
    const C = [[25.5, 25.5], [71.5, 25.5], [71.5, 71.5], [25.5, 71.5]];
    const COL = ['#E3000F', '#0072CE', '#FFF201', '#00A651'];
    const M = 49;
    const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2);
    const bump = (t, i, step, len) => { const a = (t - i * step) / len; return a <= 0 || a >= 1 ? 0 : Math.sin(Math.PI * a); };
    const lap = (p) => { p = ((p % 4) + 4) % 4; const k = Math.floor(p); const f = p - k; const a = C[k]; const b = C[(k + 1) % 4]; return [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f]; };
    const MOVES = {
        spin: (t) => ({ rot: 360 * ease(t) }),
        orbit: (t, i) => { const q = lap(i + 4 * ease(t)); return { x: q[0], y: q[1] }; },
        swap: (t, i) => { const o = C[(i + 2) % 4]; const k = Math.sin(Math.PI * t); return { x: C[i][0] + (o[0] - C[i][0]) * k, y: C[i][1] + (o[1] - C[i][1]) * k }; },
        gather: (t, i) => { const k = Math.sin(Math.PI * t) * 0.62; return { x: C[i][0] + (M - C[i][0]) * k, y: C[i][1] + (M - C[i][1]) * k, s: 1 - 0.35 * Math.sin(Math.PI * t) }; },
        breathe: (t, i) => { const k = Math.sin(Math.PI * t) * 0.3; return { x: C[i][0] + (C[i][0] - M) * k, y: C[i][1] + (C[i][1] - M) * k }; },
        wave: (t, i) => ({ dy: -16 * bump(t, i, 0.15, 0.45) }),
        beat: (t, i) => ({ s: 1 + 0.32 * bump(t, i, 0.15, 0.4) }),
        blink: (t, i) => ({ o: 1 - 0.85 * bump(t, i, 0.15, 0.4) }),
        flip: (t) => ({ sx: Math.cos(2 * Math.PI * ease(t)) }),
        think: (t, i) => { const k = Math.sin(Math.PI * t); return { rot: 720 * ease(t), x: C[i][0] + (M - C[i][0]) * k * 0.4, y: C[i][1] + (M - C[i][1]) * k * 0.4, s: 1 - 0.3 * k }; },
    };
    const names = Object.keys(MOVES);
    const cv = document.createElement('canvas');
    cv.width = cv.height = 64;
    const cx = cv.getContext('2d');
    if (!cx) return;
    let cur = null; let t0 = 0; let last = 0; let busy = 0; let run = false;
    const pick = () => { const c = names.filter((n) => n !== cur); cur = c[Math.floor(Math.random() * c.length)]; };
    const draw = (t) => {
        const k = 64 / 98;
        const f = [0, 1, 2, 3].map((i) => ({ x: C[i][0], y: C[i][1], s: 1, o: 1, rot: 0, sx: 1, ...MOVES[cur](t, i) }));
        cx.clearRect(0, 0, 64, 64);
        cx.save();
        cx.translate(32, 32); cx.rotate((f[0].rot * Math.PI) / 180); cx.scale(f[0].sx, 1); cx.translate(-32, -32);
        f.forEach((d, i) => { cx.globalAlpha = d.o; cx.fillStyle = COL[i]; cx.beginPath(); cx.arc(d.x * k, (d.y + (d.dy || 0)) * k, 19 * k * d.s, 0, Math.PI * 2); cx.fill(); });
        cx.restore();
        link.href = cv.toDataURL('image/png');
    };
    const tick = (now) => {
        if (busy <= 0) { run = false; t0 = 0; link.href = still; return; }
        if (!t0) t0 = now;
        let e = now - t0;
        if (e >= 1100) { t0 = now; pick(); e = 0; }
        if (now - last >= 80) { last = now; draw(e / 1100); }
        requestAnimationFrame(tick);
    };
    const start = () => { busy++; if (!run) { run = true; pick(); requestAnimationFrame(tick); } };
    const stop = () => { busy = Math.max(0, busy - 1); };
    start();
    if (document.readyState === 'complete') setTimeout(stop, 600);
    else addEventListener('load', () => setTimeout(stop, 600), { once: true });
    // ⓘ যেকোনো ফর্ম জমা (লগইন, কোড, পাসওয়ার্ড বদল) আর পাতা ছাড়া — পরের পাতা না আসা পর্যন্ত নড়ে
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented) start(); });
    addEventListener('beforeunload', start);
    addEventListener('pageshow', (e) => { if (e.persisted) { busy = 0; } });
}
