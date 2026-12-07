/**
 * ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — পাতার দিক (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৬)।
 *
 * ⓘ সিদ্ধান্ত সার্ভারের ([[IdleClock]], [[LogsOutWhenIdle]]) — এখানে কেবল দুটো কাজ:
 *   ১. পাতার ভিতরে লেখা/ক্লিক/স্ক্রল হলে সার্ভারকে "আছি" জানানো, মিনিটে বড়জোর একবার (`meta[name="abos-idle"]`-এর ঠিকানা)।
 *      ⛔ রিয়েল-টাইমের পেছনের জিজ্ঞাসা সার্ভার কাজ ধরে না, তাই এই ডাক না থাকলে একটা লম্বা ফর্ম লিখতে লিখতেই বেরিয়ে যেতেন।
 *   ২. নীতির মিনিট পেরোলে পাতাটা আবার খোলা — সার্ভার তখন লগইনের কার্ডে পাঠায় ("নিরাপত্তার জন্য বেরিয়ে গেছেন"), আর আবার
 *      ঢুকলে এই পাতাতেই ফেরে। ⓘ খোলা পাতায় বসে থাকা গোপন সংখ্যা স্ক্রিনে থেকে যায় না।
 *
 * ⓘ কয়েকটা ট্যাব খোলা থাকলে শেষ কাজ সব ট্যাবের মিলিয়ে (localStorage) — একটায় কাজ চললে অন্যটা ফিরে খোলে না; আর ফিরে
 *   খোলা নিজে "কাজ" নয়, কারণ সময়টা সার্ভারের শেষ "আছি"-র পরেই, তাই সার্ভার তখন আগেই মেয়াদ পার করেছে।
 */

export const ALIVE_MS = 60_000
export const CHECK_MS = 15_000
/** সার্ভারের পরে — ঘড়ির সামান্য তফাতে পাতা যেন জেগে থাকা সেশনে ফিরে না খোলে */
export const MARGIN_MS = 5_000
export const SHARED_KEY = 'abos.idle.last'

const EVENTS = ['keydown', 'pointerdown', 'wheel', 'touchstart', 'scroll', 'input']

function readShared (storage) {
    try {
        return Number(storage?.getItem(SHARED_KEY)) || 0
    } catch {
        return 0
    }
}

function writeShared (storage, at) {
    try {
        storage?.setItem(SHARED_KEY, String(at))
    } catch {
        // ⓘ ব্যক্তিগত জানালায় জমা বন্ধ থাকতে পারে — তখন কেবল এই ট্যাবের হিসাব
    }
}

export function watchIdle (doc = document, win = window, fetcher = win.fetch?.bind(win), now = () => Date.now()) {
    const meta = doc.querySelector('meta[name="abos-idle"]')
    const minutes = Number(meta?.dataset.minutes)
    if (!meta || !meta.content || !(minutes > 0)) return null

    const limit = minutes * 60_000 + MARGIN_MS
    const storage = win.localStorage
    let last = now()
    let pinged = last
    let pending = null
    let gone = false

    writeShared(storage, last)

    const leave = () => {
        if (gone) return
        gone = true
        win.location.reload()
    }

    const ping = async () => {
        pending = null
        pinged = now()
        try {
            const response = await fetcher(meta.content, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-CSRF-TOKEN': meta.dataset.token || '', Accept: 'application/json' },
            })
            // ⓘ সার্ভার আগেই বের করে দিয়েছে (অন্য ট্যাবে, বা কম্পিউটার ঘুমিয়ে ছিল) — পাতা খুললেই লগইনের কার্ড
            if (response.status === 401 || response.status === 419) leave()
        } catch {
            // ⓘ নেট নেই — পরের কাজে আবার
        }
    }

    const activity = () => {
        if (gone) return
        last = now()
        writeShared(storage, last)
        if (pending) return
        const wait = pinged + ALIVE_MS - last
        if (wait <= 0) {
            ping()
        } else {
            pending = win.setTimeout(ping, wait)
        }
    }

    const check = () => {
        const latest = Math.max(last, readShared(storage))
        if (now() - latest >= limit) leave()
    }

    const options = { capture: true, passive: true }
    EVENTS.forEach((name) => doc.addEventListener(name, activity, options))
    const timer = win.setInterval(check, CHECK_MS)
    // ⓘ ঘুম থেকে ফেরা ট্যাব — টাইমার থেমে ছিল, তাই চোখে পড়ামাত্র মাপা
    const onVisible = () => {
        if (doc.visibilityState === 'visible') check()
    }
    doc.addEventListener('visibilitychange', onVisible)

    return {
        activity,
        check,
        stop () {
            EVENTS.forEach((name) => doc.removeEventListener(name, activity, options))
            doc.removeEventListener('visibilitychange', onVisible)
            win.clearInterval(timer)
            if (pending) win.clearTimeout(pending)
        },
    }
}
