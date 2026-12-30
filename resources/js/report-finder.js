/*
 * ⭐ রিপোর্ট খোঁজা — মালিক, ২৪ ডিসেম্বর ২০২৬: "সব মডিউলের রিপোর্ট একসাথে দেখাইলে খুঁজতে পাওয়াটাই অসুবিধা … এই রিপোর্টগুলো
 * থেকে সার্চ করে বাছা যায়"। রিপোর্টের পাতায় ([[ReportCenterController]]) লেখা মাত্র তালিকা ছোট হয়।
 *
 * ⓘ মিল: নামের ভিতরে লেখাটা থাকলে, নয়তো বানান একটু ভুলেও কাছাকাছি হলে ([[fuzzy.js]], কাউন্টারের একই নিয়ম)। ভাগের নাম মিললে
 *   (যেমন "গ্রাহক") গোটা ভাগটাই দেখায়।
 * ⓘ Enter — প্রথম যে রিপোর্টটা দেখা যাচ্ছে সেটা খোলে। Ctrl+Delete — খোঁজা মুছে সব আবার দেখায়। ⛔ Esc কেবল বন্ধ করে
 *   (মালিক, ২২ ডিসেম্বর ২০২৬) — এখানে মুছে দেয় না।
 */
import { closeness } from './fuzzy.js'

/** লেখাটা কি এই নামের সাথে মেলে */
export function matches (term, text) {
    const t = String(term || '').trim().toLowerCase()
    if (t === '') return true
    const hay = String(text || '').toLowerCase()
    if (hay.includes(t)) return true

    return t.length >= 3 && closeness(t, hay) >= 0.75
}

/** একবার ছাঁকা — কতগুলো রিপোর্ট দেখা যাচ্ছে */
export function filterReports (scope, term) {
    let shown = 0
    scope.querySelectorAll('[data-map-section]').forEach((section) => {
        const head = section.querySelector('h2')
        const whole = term.trim() !== '' && head !== null && matches(term, head.textContent)
        let inSection = 0
        section.querySelectorAll('[data-map-item]').forEach((item) => {
            const ok = whole || matches(term, item.textContent)
            item.hidden = !ok
            if (ok) inSection++
        })
        // ⓘ খোঁজার সময় ভিতরের ছোট ভাগের নাম নয় — নিচে একটাও না মিললে নামটা একা ঝুলত
        section.querySelectorAll('[data-map-group]').forEach((g) => { g.hidden = term.trim() !== '' && !whole })
        section.hidden = inSection === 0
        shown += inSection
    })
    const none = scope.querySelector('[data-report-none]')
    if (none) none.hidden = shown > 0

    return shown
}

export function reportFinder (root = document) {
    const inputs = root.querySelectorAll('[data-report-finder]')
    inputs.forEach((input) => {
        if (input.dataset.finderWired === '1') return
        input.dataset.finderWired = '1'
        const run = () => filterReports(root, input.value)
        input.addEventListener('input', run)
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                const first = root.querySelector('[data-map-section]:not([hidden]) [data-map-item]:not([hidden]) a[href]')
                if (first) {
                    e.preventDefault()
                    first.click()
                }
            } else if (e.key === 'Delete' && e.ctrlKey) {
                e.preventDefault()
                input.value = ''
                run()
            }
        })
        if (input.value !== '') run()
    })

    return inputs.length > 0
}

/** মেনুর "রিপোর্ট" সারি — `/reports?module=…` (একই সাইট) */
export function isModuleReportsLink (a, origin = window.location.origin) {
    if (!a || !a.getAttribute('href')) return false
    const url = new URL(a.getAttribute('href'), origin)

    return url.origin === origin && /\/reports\/?$/.test(url.pathname)
        && url.searchParams.has('module') && !url.searchParams.has('panel')
}

/*
 * ⭐ পথ ক (মালিক, ২৪ ডিসেম্বর ২০২৬) — মেনুর "রিপোর্ট" চাপলে পাতা বদলায় না: বাঁ দিক থেকে প্যানেল ([[reports.panel]]), খোঁজার ঘরে
 *   ফোকাস। ⓘ Ctrl/⌘/মাঝের বোতামে নতুন ট্যাব — ব্রাউজারের নিজের মতো। ⓘ আনতে না পারলে (নেট নেই, লগইন ফুরিয়েছে) সাধারণ পাতাটাই খোলে।
 */
export function reportPanel (root = document) {
    root.addEventListener('click', async (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
        const a = event.target.closest?.('a[href]')
        if (!isModuleReportsLink(a)) return
        // ⓘ পাতার ভিতরের মডিউল-চিপ আর প্যানেলের "পুরো পাতায়" — পাতাই খোলে
        // ⓘ আর মেনুর ভাঁজের "সব রিপোর্ট এক পাতায়" (তালিকাটা ভাঁজেই খোলা, তাই পুরো পাতাই চাওয়া)
        if (a.closest('[data-report-modules], [data-report-panel], [data-report-fold]')) return
        event.preventDefault()

        const href = a.getAttribute('href')
        const url = new URL(href, window.location.origin)
        url.searchParams.set('panel', '1')
        let html = ''
        try {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' })
            html = response.ok ? await response.text() : ''
        } catch {
            html = ''
        }

        const holder = document.createElement('div')
        holder.innerHTML = html
        const dialog = holder.querySelector('dialog[data-report-panel]')
        if (!dialog || typeof dialog.showModal !== 'function') {
            window.location.assign(href)

            return
        }

        document.querySelectorAll('dialog[data-report-panel]').forEach((old) => old.remove())
        document.body.appendChild(dialog)
        dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close() })
        dialog.addEventListener('close', () => dialog.remove())
        reportFinder(dialog)
        dialog.showModal()
        dialog.querySelector('[data-report-finder]')?.focus()
    })
}
