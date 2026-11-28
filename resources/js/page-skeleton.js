/*
 * ⭐ স্কেলেটন লোডিং (মালিক, ২৮ নভেম্বর ২০২৬: নমুনা E:\NEXUS ERP\Alamin_Owner_File\skeleton-sample.html-এ "okay"; "এক্ষুনি করে ডেমোতে")।
 *
 * পাতা বদলের সময় ফাঁকা পর্দা বা পুরনো পাতা আটকে থাকা নয়: কাজের জায়গায় (<main>) সাথে সাথে পাতার আকারের ধূসর কাঠামো —
 * শিরোনামের দাগ, রঙিন KPI টাইল (নিজের রঙে, কেবল সংখ্যার জায়গায় ঝিলিক), টেবিলের সারি। ঝিলিক ১.৪ সেকেন্ডে একবার বাঁ থেকে ডানে;
 * নতুন পাতা এলে নরমভাবে ফুটে ওঠে (CSS-এ #main-এর fade)। prefers-reduced-motion হলে ঝিলিক বন্ধ, কাঠামো স্থির।
 *
 * ⓘ একটাই ভাগ করা টুকরো, পাতায় পাতায় কপি নয়। কেবল ABOS-এর তিন রূপে (নকল রূপ নিজের আসল আচরণে — মালিক, ২৮ নভেম্বর)।
 * ⓘ ১২০ms দেরিতে দেখায়: দ্রুত খোলা পাতায় কাঠামো ঝলকে উঠবে না। নতুন ট্যাব, ডাউনলোড, # লিঙ্ক, অন্য সাইট, Ctrl/⌘-ক্লিক — কিছুতেই নয়।
 */
const ABOS_LOOKS = ['rose', 'navy', 'blue']
const DELAY = 120

const tiles = ['#2563eb', '#059669', '#d97706', '#dc2626']

function frame (doc) {
    const sk = doc.createElement('div')
    sk.className = 'abos-sk'
    // ⓘ স্ক্রিন রিডারে "লোড হচ্ছে…" শোনা যায় (web-design-guidelines: loading state); দাগগুলোর নিজের কোনো লেখা নেই
    sk.setAttribute('role', 'status')
    sk.setAttribute('aria-label', (doc.documentElement.lang || '').startsWith('bn') ? 'লোড হচ্ছে…' : 'Loading…')
    const kpis = tiles.map((c) => `<div class="abos-sk-kpi" style="background:${c}"><span class="abos-sk-bar" style="width:50%"></span><span class="abos-sk-bar abos-sk-big" style="width:70%"></span></div>`).join('')
    const widths = [[70, 90, 60, 50, 40], [60, 80, 50, 60, 45], [75, 65, 55, 45, 50], [65, 85, 60, 55, 40], [70, 75, 50, 60, 45], [60, 90, 55, 50, 40], [72, 70, 58, 52, 48], [66, 82, 54, 58, 42]]
    const rows = widths.map((r) => `<div class="abos-sk-row">${r.map((w) => `<span class="abos-sk-bar" style="width:${w}%"></span>`).join('')}</div>`).join('')
    sk.innerHTML = `<div class="abos-sk-head"><span class="abos-sk-bar abos-sk-title"></span><span class="abos-sk-bar abos-sk-btn"></span><span class="abos-sk-bar abos-sk-btn"></span></div>`
        + `<div class="abos-sk-kpis">${kpis}</div>`
        + `<div class="abos-sk-table"><div class="abos-sk-row abos-sk-th">${'<span class="abos-sk-bar"></span>'.repeat(5)}</div>${rows}</div>`

    return sk
}

/** যে লিঙ্কে এই পাতাতেই অন্য পাতা খুলবে — কেবল তখনই কাঠামো */
export function opensHere (event, a, win = window) {
    if (! a || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false
    if (a.target && a.target !== '_self') return false
    if (a.hasAttribute('download') || a.closest('[data-no-skeleton]')) return false
    const href = a.getAttribute('href') || ''
    if (href === '' || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) return false
    let url
    try { url = new URL(href, win.location.href) } catch (e) { return false }
    if (url.origin !== win.location.origin) return false
    if (url.pathname === win.location.pathname && url.search === win.location.search && url.hash !== '') return false

    return true
}

export function pageSkeleton (doc = document, win = window) {
    const root = doc.documentElement
    if (! ABOS_LOOKS.includes(root.getAttribute('data-ui'))) return

    const main = doc.getElementById('main')
    if (! main) return

    let timer = null
    let safety = null
    const show = () => {
        if (main.classList.contains('is-sk')) return
        main.prepend(frame(doc))
        main.classList.add('is-sk')
        main.setAttribute('aria-busy', 'true')
        // ⓘ ১৫ সেকেন্ডেও পাতা না বদলালে (ফাইল নামানো, বাতিল) কাঠামো নিজেই সরে — কাজের পাতা আটকে থাকে না
        safety = win.setTimeout(clear, 15000)
    }
    const later = () => { clearTimeout(timer); timer = win.setTimeout(show, DELAY) }
    const clear = () => {
        clearTimeout(timer)
        clearTimeout(safety)
        main.classList.remove('is-sk')
        main.removeAttribute('aria-busy')
        main.querySelectorAll(':scope > .abos-sk').forEach((el) => el.remove())
    }

    doc.addEventListener('click', (event) => {
        const a = event.target instanceof Element ? event.target.closest('a[href]') : null
        // ⓘ অন্য কেউ (Alpine, পপআপ) ক্লিকটা থামালে পরের টিকে দেখা হয় — defaultPrevented তখনই জানা যায়
        if (a) win.setTimeout(() => { if (opensHere(event, a, win)) later() }, 0)
    })
    doc.addEventListener('submit', (event) => {
        const form = event.target
        // ⓘ জমা দেওয়া ফর্মেও (আগের লোগোর পর্দার জায়গায়); `data-no-loading` — যে ফর্ম ফাইল নামায় বা পাতা বদলায় না, তার পুরনো চিহ্ন
        if (! (form instanceof win.HTMLFormElement) || (form.target && form.target !== '_self') || form.closest('[data-no-skeleton]') || form.hasAttribute('data-no-loading')) return
        win.setTimeout(() => { if (! event.defaultPrevented) later() }, 0)
    })
    // পেছনে ফিরলে (bfcache) কাঠামো যেন থেকে না যায়
    win.addEventListener('pageshow', clear)
}
