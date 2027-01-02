/*
 * ⭐ রিয়েল-টাইম সিঙ্ক, ওয়েবের দিক — মালিক, ১০ অক্টোবর ২০২৬: "Real Time sync app r web dutotei koro", পথ (ক)।
 *
 * ⭐ ১১ অক্টোবর ২০২৬, মালিক: *"refresh korbe keno ze infota update hoyeche seta sei jaygay auto bosbe keu ter pabena"* আর
 * *"10 second e koro"* — "হালনাগাদ করুন" ফিতা উঠে গেল। প্রতি দশ সেকেন্ডে সার্ভারকে জিজ্ঞেস করা হয় পাতার মুহূর্তের পরে
 * কোম্পানিতে কিছু লেখা হয়েছে কি না ([[LiveStamp]]); হলে একই ঠিকানার নতুন পাতা পেছনে আনা হয়, আর কেবল যা বদলেছে সেটুকু
 * জায়গায় বসে (Alpine Morph) — স্ক্রল, খোলা পপআপ, ছাঁকনি, ট্যাব যেমন ছিল তেমন।
 *
 * ⛔ যে ঘরে মানুষ লিখছেন (ফোকাসে আছে, বা পাতা খোলার পর হাতে বদলেছেন) সেটা কখনো বদলায় না — লেখা হারায় না।
 * ⓘ লুকানো ট্যাব জিজ্ঞেস করে না; ফিরে এলেই একবার জিজ্ঞেস করে। ⛔ চিহ্নের জিজ্ঞাসায় কুকি যায় না — সেশন জাগে না;
 * কেবল নতুন পাতা আনার সময় যায় (পাতাটা তো এই মানুষেরই)।
 */

export const EVERY_MS = 10000

/** কোন অংশগুলো জায়গায় বসে — পাতার মূল অংশ, নিচের বার, আর টপবারের সংখ্যাগুলো ([data-live]) */
export const REGIONS = ['main#main', 'footer[data-footer]', '[data-live]']

/** নতুন তথ্য এসেছে কি — সার্ভারের চিহ্ন পাতার চিহ্নের পরে হলে। */
export function isFresh (pageStamp, serverStamp) {
    const page = Number(pageStamp) || 0
    const server = Number(serverStamp) || 0
    return server > page
}

/** মানুষ এই ঘরে হাত দিয়েছেন কি — ফোকাসে আছে, বা পাতা খোলার পর বদলেছেন */
export function isTouched (el, doc = document) {
    if (!el || el.nodeType !== 1) return false
    if (!['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) && !el.isContentEditable) return false
    return el === doc.activeElement || el.dataset?.liveTouched === '1'
}

/**
 * খোলা পপ-আপ কি — নিশ্চিতের সারাংশ ([[confirm-overview.js]]) বা অন্য যেকোনো খোলা `<dialog>`।
 * ⛔ নতুন পাতায় পপ-আপটা বন্ধ আর খালি; বসালে মানুষের চোখের সামনে বন্ধ হত, "নিশ্চিত"-এর আগেই (a6, ২৩ অক্টোবর ২০২৬:
 * আদায়ের "সইয়ে পাঠান"-এর পপ-আপ দেড় সেকেন্ডে উধাও — কোম্পানিতে কেউ কিছু লিখলেই)।
 */
export function isOpenDialog (el) {
    return !!el && el.nodeType === 1 && el.tagName === 'DIALOG' && el.open === true
}

/**
 * হাতে খোলা বা বন্ধ করা ভাঁজ (`<details>`) যেমন আছে তেমন — নতুন পাতার `open` এখনকারটা দিয়ে বদলে নেওয়া, তাই ভিতরের লেখা
 * হালনাগাদ হয়, ভাঁজ নয়। ⛔ নইলে খোলা ভাঁজ দশ সেকেন্ডে বন্ধ হত (a6, ২৪ অক্টোবর ২০২৬, আসল ব্রাউজারে মাপা — খরচের ভাউচার)।
 */
export function keepFoldAsIs (from, to) {
    if (!from || from.nodeType !== 1 || from.tagName !== 'DETAILS' || !to || to.tagName !== 'DETAILS') return
    if (from.open) to.setAttribute('open', '')
    else to.removeAttribute('open')
}

/**
 * ⭐ কাজ চলা জমার ফর্ম (POST) পুরোটা যেমন আছে তেমন — মালিক, ৮ নভেম্বর ২০২৬: আদায়ে "গ্রাহক সিলেক্ট করার পরে … হুট করে আবার
 * ডিসিলেক্ট হয়ে যাচ্ছে … টাকাগুলা জমাই নেওয়া যাচ্ছে না" (আদি, ট্রেড ডিপো, রায়ান এন্টারপ্রাইজ)।
 *
 * ⚠️ কেবল হাতে লেখা ঘরটা বাঁচত। কিন্তু ফর্মের অনেক কিছু মানুষ লেখেন না, Alpine বসায়: বাছা গ্রাহকের নাম ([[party-search.js]]),
 * খোলা বিলের সারি, টাকার লুকানো কাঁচা অঙ্ক। কোম্পানিতে কেউ কিছু লিখলেই দশ সেকেন্ডে নতুন পাতা এসে ওগুলো সার্ভারের খালি
 * অবস্থায় ফেরাত — নাম "—", বিলের সারি উধাও, জমা দিলে অঙ্ক বা গ্রাহক নেই।
 * ⓘ তাই যে জমার ফর্মে মানুষ হাত দিয়েছেন (লিখেছেন বা বেছেছেন), সেটা আর বসানো হয় না; পাতার বাকিটা আগের মতো নতুন হয়।
 * খোঁজার (GET) ফর্ম আগের মতোই ঘর ধরে — সেখানে পাশের সংখ্যাগুলো নতুন হওয়াটাই কাজের।
 */
export function isWorkingForm (el) {
    return !!el && el.nodeType === 1 && el.tagName === 'FORM'
        && String(el.getAttribute('method') || 'get').toLowerCase() === 'post'
        && el.dataset?.liveTouched === '1'
}

/**
 * ⭐ এই পাতায় কাজ চলছে — তাহলে পাতার মূল অংশে কিছুই বসে না, কেবল নিচের বার আর টপবারের সংখ্যা নতুন হয় (মালিক, ২ জানুয়ারি ২০২৭:
 * "রিফ্রেশ হইলে যে জায়গাটাতে রিফ্রেশ হওয়ার দরকার ওইটা হবে, বাকি পুরা পেজ রিফ্রেশ হওয়ার তো কোনো মানে হয় না")।
 *
 * ⛔ আগে কেবল হাত দেওয়া জমার ফর্মটা বাঁচত, তার চারপাশ বসত। কাউন্টারের কার্ট, পরিশোধ আর বাছা গ্রাহক থাকে ফর্মের বাইরের মোড়কে
 *   (`x-data="pos(পণ্য, মজুদ, …)"`); মজুদ বা চাবি বদলালে মোড়কের লেখা বদলায়, আর morph সেটা বসালে Alpine মোড়কটা নতুন করে
 *   খোলে — কার্ট আর লেখা টাকা শেষ।
 * ⓘ কাউন্টার ([data-live-still], [data-counter-wrap]) শুরু থেকেই; বাকি পাতা হাত দেওয়া মাত্র, পাতা ছাড়া পর্যন্ত।
 */
export function isBeingWorkedOn (region, doc = document) {
    if (!region || region.id !== 'main') return false
    if (region.closest('[data-counter-wrap]') || region.querySelector('[data-live-still], [data-no-draft]')) return true
    if (region.dataset.liveWorking === '1') return true
    const at = doc.activeElement
    if (at && at !== region && region.contains(at) && /^(INPUT|TEXTAREA|SELECT)$/.test(at.tagName) && isPost(at.closest('form'))) return true
    return Array.from(region.querySelectorAll('form')).some(isWorkingForm)
}

function isPost (form) {
    return !!form && String(form.getAttribute('method') || 'get').toLowerCase() === 'post'
}

/** হাতে লেখা ঘর চিহ্নিত — একবার লিখলেই, যতক্ষণ পাতা খোলা; সাথে তার ফর্মটাও ([[isWorkingForm]]) */
export function rememberTyping (doc = document) {
    const mark = (event) => {
        if (event.target && event.target.dataset) event.target.dataset.liveTouched = '1'
        const form = event.target && typeof event.target.closest === 'function' ? event.target.closest('form') : null
        if (form && form.dataset) form.dataset.liveTouched = '1'
        // ⓘ ফর্মের বাইরের ঘরও (কার্টের পরিমাণ, টিক দেওয়া সারি) কাজ; কেবল খোঁজার (GET) ফর্ম নয়
        if (!form || isPost(form)) markWorking(event.target)
    }
    const markWorking = (el) => {
        const main = el && typeof el.closest === 'function' ? el.closest('main#main') : null
        if (main) main.dataset.liveWorking = '1'
    }
    doc.addEventListener('input', mark, true)
    doc.addEventListener('change', mark, true)
    // ⓘ লেখা ছাড়াও কাজ হয় — "খসড়া ফেরত আনুন", পণ্যের বোতাম: জমার ফর্মে চাপ মানেই কাজ চলছে (৩০ ডিসেম্বর ২০২৬)
    doc.addEventListener('click', (event) => {
        const form = event.target && typeof event.target.closest === 'function' ? event.target.closest('form') : null
        if (form && form.dataset && String(form.getAttribute('method') || 'get').toLowerCase() === 'post') form.dataset.liveTouched = '1'
    }, true)
}

/**
 * নতুন পাতায় এই উপাদানের ঠিক জোড়াটা — বসানোর সময় morph যেভাবে মেলাবে, সেভাবেই (ভাইদের ক্রম ধরে)।
 *
 * ⛔ morph ক্রম ধরে মেলায়। ব্রাউজারে কিছু বসে থাকলে (খসড়ার ফিতা, ভুলের বার্তা) পরের সবাই এক ঘর সরে যায়, আর ফর্মটা
 * "অন্য জিনিস" ধরে **পুরো বদলে** যায় — তখন `updating`-এর পাহারা ডাকাই হয় না। ৩০ ডিসেম্বর ২০২৬, আসল ব্রাউজারে মাপা:
 * কাউন্টারের কার্ট আর গ্রাহক দশ সেকেন্ডে মুছে যেত।
 *
 * @returns {Element|null|undefined} জোড়া; মিল না থাকলে null; Alpine-এর বসানো অংশ (x-if/x-for) হলে undefined — morph ওতে হাত দেয় না
 */
export function twinOf (el, region, to) {
    if (el === region) return to
    const parent = el.parentNode
    if (!parent) return null
    const twin = twinOf(parent, region, to)
    if (!twin) return twin

    let other = twin.firstChild
    for (let node = parent.firstChild; node; node = node.nextSibling) {
        if (!other || other.nodeName !== node.nodeName) return null
        if (node === el) return other
        const last = node._x_lastRenderedEl
        if (last && last !== node) {
            for (let made = node.nextSibling; made; made = made.nextSibling) {
                if (made === el) return undefined
                if (made === last) break
            }
            node = last
        }
        other = other.nextSibling
    }
    return null
}

/** কাজ চলা ফর্ম, খোলা পপ-আপ আর হাতে লেখা ঘর — সবার জোড়া ঠিক আছে তো? একটাও না মিললে অংশটা এবার বসানো নয় */
export function isSafeToPlace (region, to) {
    return Array.from(region.querySelectorAll('form, dialog, [data-live-touched]'))
        .filter((el) => isWorkingForm(el) || isOpenDialog(el) || el.matches('input[data-live-touched], select[data-live-touched], textarea[data-live-touched]'))
        // ⓘ কাজ চলা ফর্মের ভিতরে কেউ হাত দেয় না — ফর্মটা মিললেই যথেষ্ট
        .filter((el) => !isWorkingForm(el.parentElement?.closest('form')))
        .every((el) => twinOf(el, region, to) !== null)
}

/** খসড়ার ফিতা ([[form-draft.js]]) কেবল ব্রাউজারের — বসানোর সময়টুকু সরিয়ে রাখা, তারপর নিজের ফর্মের আগে ফেরত */
function liftDraftBars (region) {
    const bars = Array.from(region.querySelectorAll('[data-draft-bar]')).map((bar) => [bar, bar.nextElementSibling])
    bars.forEach(([bar]) => bar.remove())
    return () => bars.forEach(([bar, form]) => { if (form?.isConnected) form.before(bar) })
}

/**
 * নতুন পাতার অংশগুলো এখনকার পাতায় বসানো।
 *
 * @param {Document} doc  এখনকার পাতা
 * @param {Document} fresh  পেছনে আনা নতুন পাতা
 * @param {(from: Element, to: Element, options: object) => void} morph  Alpine.morph
 * @returns {number} কয়টা অংশ বসল
 */
export function placeFresh (doc, fresh, morph) {
    let placed = 0

    for (const selector of REGIONS) {
        const now = Array.from(doc.querySelectorAll(selector))
        const next = Array.from(fresh.querySelectorAll(selector))

        now.forEach((el, i) => {
            // ⓘ [data-live] ধরে মেলানো হয় নাম দিয়ে, ক্রম দিয়ে নয় — একটা আইকন না থাকলে বাকিগুলো গুলিয়ে যেত না
            const to = selector === '[data-live]'
                ? next.find((n) => n.getAttribute('data-live') === el.getAttribute('data-live'))
                : next[i]

            if (!to) return

            // ⛔ নিজের তথ্য নিজে আনে এমন পাতা (বার্তা) — সার্ভারের খালি খোলস বসালে খোলা কথোপকথন মুছে যেত, পর্দা "নাই হয়ে
            // যায়" (মালিক, ২৩ নভেম্বর ২০২৬)। এমন অংশ `data-live-off` বলে, তাই হাত দেওয়া হয় না।
            if (el.matches('[data-live-off]') || el.querySelector('[data-live-off]')) return

            // ⛔ মানুষ এই পাতায় কাজ করছেন — তাঁর পাতা তাঁর, সার্ভারের নয়
            if (isBeingWorkedOn(el, doc)) return

            const putBarsBack = liftDraftBars(el)
            try {
                // ⛔ লেখা হারানোর চেয়ে পুরনো সংখ্যা ভালো — মিল না থাকলে এই অংশ পরের বারের জন্য থাকে
                if (!isSafeToPlace(el, to)) return

                morph(el, to, {
                    updating (from, toEl, childrenOnly, skip) {
                        if (isTouched(from, doc) || isOpenDialog(from) || isWorkingForm(from)) skip()
                        keepFoldAsIs(from, toEl)
                    },
                })
                placed++
            } finally {
                putBarsBack()
            }
        })
    }

    return placed
}

export function listenForFreshData (doc = document, fetcher = window.fetch.bind(window), morph = window.Alpine?.morph) {
    const meta = doc.querySelector('meta[name="abos-live"]')
    if (!meta || !meta.content) return null

    rememberTyping(doc)
    let busy = false

    const refresh = async (stamp) => {
        const response = await fetcher(window.location.href, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'X-ABOS-Live': '1' },
        })

        // ⓘ লগইনের পাতায় ফিরল, বা ঠিকানা বদলাল — কিছুই বসে না, পরের বার আবার
        if (!response.ok || response.redirected) return

        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html')
        if (!fresh.querySelector('main#main')) return

        if (typeof morph === 'function') placeFresh(doc, fresh, morph)

        meta.dataset.stamp = fresh.querySelector('meta[name="abos-live"]')?.dataset.stamp || String(stamp)
    }

    const ask = async () => {
        if (busy || doc.visibilityState === 'hidden') return
        busy = true
        try {
            const response = await fetcher(meta.content, { credentials: 'omit', cache: 'no-store' })
            if (!response.ok) return
            const body = await response.json()
            if (isFresh(meta.dataset.stamp, body.s)) await refresh(body.s)
        } catch {
            // ⓘ সংযোগ নেই — পরের বার
        } finally {
            busy = false
        }
    }

    doc.addEventListener('visibilitychange', () => {
        if (doc.visibilityState === 'visible') ask()
    })

    return window.setInterval(ask, EVERY_MS)
}
