/*
 * ⭐ ড্যাশবোর্ডের বক্সের ক্রম — মালিক, ২০ নভেম্বর ২০২৬ (নমুনা 5gynumii "যা দিস ঠিক আছে … আগে যেগুলো ছিল এগুলার নিচে দিয়ে বসায় দেবো
 *   এইভাবে সুন্দর করে, কোনোটাই যাতে না হারায়")। খোলার প্রথম পর্দায় কেবল গ্রাফ, দুই সারিতে, এক মাপের বক্সে; স্ক্রল করলে বাকি সব,
 *   আর "সমস্যা কেন্দ্র" সবার নিচে।
 *
 * ⓘ বক্সগুলো পাতা আগের মতোই আঁকে (নিজের চিহ্নসহ: `data-fin-loans`, `data-inv-trend` …); এখানে কেবল জায়গা বদলায়, ভেতরে কিছু নয়।
 * ⛔ কোনো বক্স হারায় না: তালিকায় যার নাম নেই (পরে নতুন যোগ হলে), সে সবার শেষের আগে নিজের সারিতে বসে।
 * ⛔ কেবল ABOS-এর নিজের পাঁচ রূপে — নকল রূপে ড্যাশবোর্ড আগের মতো।
 *
 * ⭐ প্রথম পর্দায় বারোটা — চারটা করে তিন সারি (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে")। বক্সগুলো নিজের
 *   মাপে আঁকা (তিন কলাম, 418px), তাই চার কলামে সেগুলো নিজের মাপেই সাজে আর পুরোটা ছোট হয় (`--board-zoom`, [[viz-fit.js]]) — ভেতরে
 *   সরে না, কাটে না।
 */
export const OWN_LOOKS = ['rose', 'navy', 'blue', 'glass', 'material']

export const BOARD_ORDERS = {
    /*
     * ⛔ লাইভ 1.3.7-এ (২১ নভেম্বর ২০২৬) অর্থের প্রথম পর্দায় ওপরে চারটা, নিচে তিনটা, তিন রকম চওড়া — মালিকের নিয়ম "দুই সারি, এক মাপের
     *   কার্ড" ভাঙছিল। ⭐ এখন গ্রাফের বোর্ডের (viz-card) মাপে: সারিতে তিনটা সমান চওড়া, সমান উঁচু (`equal`); ঋণের বক্স তৃতীয় সারির মাথায়,
     *   মালিকানার বক্স পূর্বাভাসের পাশে — একটাও হারায়নি।
     */
    'data-fin-board-position': {
        first: 3,
        equal: true,
        /*
         * ⭐ মালিক, ৮ ডিসেম্বর ২০২৬ (coordinator মারফত, তাঁর নিজের কথা): প্রথম পর্দা কেবল চার্ট — লেখা, ক্যালেন্ডার, তালিকা আর খবর নিচে।
         *   তাই পরিশোধের ক্যালেন্ডার আর বাজেটের ফারাক (বাজেট না বসালে কেবল এক লাইন লেখা) প্রথম পর্দা থেকে নিচে; তাদের জায়গায় আর্থিক
         *   স্বাস্থ্যের রাডার (গোল) আর মূলধন-উত্তোলন-লাভ বণ্টনের স্তম্ভ। চেকের পাইপলাইন ঋণের পাশে; সবশেষে তহবিলের ঘর আর আজকের খবর।
         *   একটাও হারায়নি, কোনো অঙ্ক দুবার নয় — কেবল জায়গা বদল।
         */
        rows: [
            ['fin-receivable', 'fin-payable', 'fin-ratios', 'fin-cycle'],
            ['fin-fund-trend', 'fin-health', 'fin-margins', 'fin-banks'],
            ['fin-forecast', 'fin-cash-flow', 'fin-wc', 'fin-owners'],
            { cols: '1.35fr 1fr', keys: ['fin-loans', 'fin-cheques'] },
            ['fin-calendar', 'fin-budget', 'fin-fdr', 'fin-flows'],
            { cols: '3fr 1fr', keys: ['fund', 'fund-news'] },
        ],
    },
    // ⭐ মজুদ আর বিক্রয়ও এক মাপে (মালিক, ২১ নভেম্বর ২০২৬) — লাইভ/ডেমোতে প্রথম সারি অর্ধেক পর্দার বেশি উঁচু, দ্বিতীয় সারি কাটা পড়ত
    'data-inv-board-trend': {
        first: 3,
        equal: true,
        rows: [
            ['inv-trend', 'inv-wh', 'inv-cover', 'inv-roll'],
            // stock value by category took the brand treemap's slot (owner, 20 Dec 2026)
            ['inv-category', 'inv-ageing', 'inv-daily-flow', 'inv-health'],
            ['inv-abc', 'inv-grn', 'inv-count', 'inv-otif'],
            /*
             * ⭐ মালিক, ৮ ডিসেম্বর ২০২৬ (অর্থের মতো): চার্ট আগে, লেখা আর তালিকা পরে — মাল ঢোকার ধাপের ফানেল প্রথম পর্দায়
             *   (ফানেল/পিরামিড মালিকের নাম করা ধরন), গুদামের জায়গার দাগ তার জায়গায় নিচের চার্টের সারিতে; তারপর মূল্যের ঘর,
             *   তালিকাগুলো, সমস্যা কেন্দ্র সবশেষে। কেবল জায়গা বদল — একটাও হারায়নি, কোনো অঙ্ক দুবার নয়।
             */
            ['inv-space', 'inv-expiry', 'inv-damage'],
            ['inv-value-corner'],
            ['inv-reorder', 'inv-slow', 'inv-transit'],
            ['inv-problems'],
            // the brand book is the board's last section, full width, below the problem centre (owner, 20 Dec 2026)
            ['inv-brand-book'],
        ],
    },
    'data-sales-board-profit': {
        first: 3,
        equal: true,
        rows: [
            ['sales-ladder', 'sales-target', 'sales-path', 'sales-branches'],
            ['sales-brands', 'sales-pareto', 'sales-pvm', 'sales-o2c'],
            ['sales-channels', 'sales-retention', 'sales-cei', 'sales-returns'],
            ['sales-glance'],
            ['sales-sr-targets', 'sales-top-two', 'sales-dealers'],
            ['sales-heat', 'sales-areas'],
            ['sales-products', 'sales-sr-commission'],
            ['sales-problems'],
        ],
    },
}

export function arrangeBoards (root = document, orders = BOARD_ORDERS) {
    if (! OWN_LOOKS.includes(root.documentElement?.dataset.ui)) {
        return null
    }

    const main = root.querySelector('main')
    const found = main && Object.entries(orders).find(([mark]) => main.querySelector(`[${mark}]`))

    if (! found || main.hasAttribute('data-board-arranged')) {
        return null
    }

    const [, spec] = found
    const boxes = [...main.querySelectorAll('section')].filter(s => ! s.parentElement.closest('section'))
    // ⓘ বক্স চেনা যায় তালিকার নাম দিয়েই — `data-<নাম>` চিহ্নটা যার আছে (মডিউলের উপসর্গ ধরে নয়, তাই নতুন মডিউলেও খাটে)
    const named = new Set(spec.rows.flatMap(r => (Array.isArray(r) ? r : r.keys)))
    const keyOf = s => [...s.attributes].map(a => a.name.slice(5)).find(n => named.has(n))
    const byKey = new Map(boxes.map(s => [keyOf(s), s]).filter(([k]) => k))

    // ⓘ সব বক্সের সাধারণ ধারক — প্রথম আর শেষ বক্স দুইটাই যার ভিতরে
    let host = boxes[0]?.parentElement
    while (host && ! host.contains(boxes[boxes.length - 1])) host = host.parentElement
    if (! host) return null

    const mark = root.createElement('div')
    host.prepend(mark)
    const used = new Set()
    const makeRow = (keys, cols, i, first) => {
        const row = root.createElement('div')
        row.setAttribute('data-board-row', String(i))
        if (first) row.setAttribute('data-board-first', '')
        // ⓘ প্রথম পর্দার সারিতে সব কার্ড এক মাপে (viz-card-এর মতো) — কেবল যে বোর্ড চায় ([[abos-look.css]] `[data-board-equal]`)
        if (first && spec.equal) row.setAttribute('data-board-equal', '')
        row.style.gridTemplateColumns = cols || `repeat(${keys.length}, minmax(0, 1fr))`
        for (const k of keys) {
            const box = byKey.get(k)
            if (box && ! used.has(box)) {
                row.append(box)
                used.add(box)
            }
        }
        return row.children.length ? row : null
    }

    const rows = spec.rows.map((r, i) => {
        const keys = Array.isArray(r) ? r : r.keys
        return makeRow(keys, Array.isArray(r) ? null : r.cols, i + 1, i < spec.first)
    }).filter(Boolean)

    // ⛔ কেউ হারায় না — তালিকার বাইরের বক্স, শেষ সারির ("সমস্যা কেন্দ্র") ঠিক আগে
    const rest = boxes.filter(b => ! used.has(b))
    if (rest.length) {
        const extra = root.createElement('div')
        extra.setAttribute('data-board-row', 'rest')
        extra.style.gridTemplateColumns = `repeat(${Math.min(rest.length, 3)}, minmax(0, 1fr))`
        rest.forEach(b => extra.append(b))
        rows.splice(Math.max(rows.length - 1, 0), 0, extra)
    }

    rows.forEach(r => host.insertBefore(r, mark))
    mark.remove()

    // ⓘ খালি হয়ে যাওয়া পুরনো সারিগুলো জায়গা নেয় না
    for (const old of [...host.children]) {
        if (! old.hasAttribute('data-board-row') && ! old.querySelector('section') && ! (old.textContent || '').trim()) {
            old.hidden = true
        }
    }

    main.setAttribute('data-board-arranged', '')

    return { rows: rows.length, boxes: boxes.length, placed: used.size + rest.length }
}

/*
 * ⭐ এক মাপের সারিতে লম্বা বক্স ভেতরে সরে (418px, [[viz-board.css]]) — তাই কিবোর্ডেও সরানো যায়: যে বক্সের ভেতর উপচে পড়ে সে Tab-এ
 *   ধরা দেয় (`tabindex="0"`, চেনার জন্য `data-board-scroll`), উপচে না পড়লে আবার সরিয়ে নেওয়া হয় — বাড়তি Tab-থামা নয়
 *   (axe scrollable-region-focusable, WCAG 2.1.1; demo-তে ABOS Blue, ৮ ডিসেম্বর ২০২৬)। ⓘ নিজের tabindex থাকলে ছোঁয়া হয় না।
 */
// ⓘ `[data-board-scroll-x]` — ছোট পর্দায় পাশে সরা চওড়া তালিকা (মজুদের "আবার আনুন", ৩৭৫-এ ৫৮৭px; ৮ ডিসেম্বর ২০২৬)
// ⓘ তালিকার সারণিও ([[x-ui.table]]) — সরু পর্দায় পাশে সরে, তখন কিবোর্ডে ধরা দেয় (axe, demo ৮ ডিসেম্বর: backup 1440, notification 768)
const SCROLLERS = '[data-board-equal] > section, [data-board-scroll-x], [data-list-part="table"]'

export function focusScrollingBoxes (root = document) {
    for (const box of root.querySelectorAll(SCROLLERS)) {
        // ⓘ দুই দিকেই — `overflow-y: auto` দিলে ব্রাউজার `overflow-x`-কেও auto করে, তাই চওড়া ভেতরও পাশে সরে
        // ⓘ এক পিক্সেলও গোনা হয় — axe তাকেও স্ক্রলের ঘর ধরে (demo ৮ ডিসেম্বর, মজুদ 1024 blue/dark: data-inv-health sw 172 > cw 171)
        const spills = box.scrollHeight > box.clientHeight || box.scrollWidth > box.clientWidth
        if (spills && ! box.hasAttribute('tabindex')) {
            box.tabIndex = 0
            box.setAttribute('data-board-scroll', '')
        } else if (! spills && box.hasAttribute('data-board-scroll')) {
            box.removeAttribute('tabindex')
            box.removeAttribute('data-board-scroll')
        }
    }
}

export function watchScrollingBoxes (root = document, win = window) {
    if (! root.querySelector(SCROLLERS)) return
    const run = () => focusScrollingBoxes(root)
    win.requestAnimationFrame(run)
    win.addEventListener('load', run)
    let wait
    const later = () => { clearTimeout(wait); wait = setTimeout(run, 150) }
    win.addEventListener('resize', later)
    // ⓘ বক্সের মাপ পরে বদলায় ([[viz-fit.js]]-এর zoom, ছবি, ফন্ট) — তখনও আবার দেখা
    // ⓘ ফন্ট দেরিতে এলে লেখা চওড়া হয়, বক্সের মাপ একই থাকে, ভেতরটা উপচায় (axe, demo ৮ ডিসেম্বর, মজুদ 1024: data-inv-health) — তখনও আবার
    root.fonts?.ready?.then(run)
    if ('ResizeObserver' in win) {
        const seen = new win.ResizeObserver(later)
        // ⓘ বক্স আর তার ভেতরের সরাসরি ঘরগুলো — বক্স একই মাপে থাকলেও ভেতর বাড়লে খবর আসে
        root.querySelectorAll(SCROLLERS).forEach(box => { seen.observe(box); [...box.children].forEach(c => seen.observe(c)) })
    }
}
