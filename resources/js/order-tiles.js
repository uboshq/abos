/*
 * ⭐ রেস্তোরাঁর অর্ডারে পদ যোগ — পাতা পুরো নতুন করে আসে না (গভীর অডিট, ২১ ডিসেম্বর ২০২৬: প্রতিটা পদে পুরো পাতা ফিরত,
 *   ওয়েটার প্রতি চাপে এক সেকেন্ড দাঁড়িয়ে থাকতেন)।
 *
 * ⓘ `[data-order-tiles]`-এর ভিতরের ফর্ম জমা পেছনে যায় (fetch), সার্ভার আগের মতোই অর্ডারের পাতায় ফেরায়; সেই পাতার `main#main`
 *   এখানে বসে, স্ক্রল যেখানে ছিল সেখানেই। ⛔ উত্তর ঠিক না হলে (লগইন ফুরানো, অন্য ঠিকানা, নেট নেই) — আগের মতো সাধারণ জমা।
 */

const TILES = '[data-order-tiles]'

// ⓘ এক পাতায় শ্রোতা একবারই — বারবার ডাকলে (পাতার বদল, পরীক্ষা) কেবল জানালাটা নতুন হয়
const wired = new WeakSet()
let current = null

/** উত্তরের পাতা থেকে main — না পেলে null */
export function mainOf (html, doc = document) {
    const parsed = new doc.defaultView.DOMParser().parseFromString(html, 'text/html')

    return parsed.querySelector('main#main')
}

/** এই ফর্ম কি পেছনে জমা হবে */
export function takesTile (form) {
    return !!form && form.tagName === 'FORM' && (form.getAttribute('method') || '').toLowerCase() === 'post' && !!form.closest(TILES)
}

export function wireOrderTiles (doc = document, win = window) {
    if (!doc.querySelector(TILES)) {
        return false
    }

    current = win
    if (wired.has(doc)) {
        return true
    }
    wired.add(doc)
    let busy = false

    doc.addEventListener('submit', async (event) => {
        const win = current
        const form = event.target
        if (!takesTile(form) || event.defaultPrevented) {
            return
        }
        event.preventDefault()
        if (busy) {
            return
        }
        busy = true
        const button = form.querySelector('button[type="submit"]')
        button?.setAttribute('aria-busy', 'true')
        const y = win.scrollY

        try {
            const res = await win.fetch(form.action, {
                method: 'POST',
                body: new win.FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'text/html' },
            })
            const here = new win.URL(win.location.href)
            const there = new win.URL(res.url, here)
            const fresh = res.ok && there.pathname === here.pathname ? mainOf(await res.text(), doc) : null
            const main = doc.querySelector('main#main')

            if (!fresh || !main) {
                busy = false
                form.submit()

                return
            }

            main.replaceChildren(...[...fresh.childNodes].map((n) => doc.importNode(n, true)))
            win.scrollTo(0, y)
        } catch (e) {
            busy = false
            form.submit()

            return
        }

        busy = false
    })

    return true
}
