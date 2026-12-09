/**
 * ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — পাতার দিক (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৬)।
 *
 * ⓘ সিদ্ধান্ত সার্ভারের ([[IdleClock]], [[LogsOutWhenIdle]]) — এখানে কেবল দুটো কাজ:
 *   ১. পাতার ভিতরে লেখা/ক্লিক/স্ক্রল হলে সার্ভারকে "আছি" জানানো, মিনিটে বড়জোর একবার (`meta[name="abos-idle"]`-এর ঠিকানা)।
 *      ⛔ রিয়েল-টাইমের পেছনের জিজ্ঞাসা সার্ভার কাজ ধরে না, তাই এই ডাক না থাকলে একটা লম্বা ফর্ম লিখতে লিখতেই বেরিয়ে যেতেন।
 *   ২. নীতির মিনিট পেরোলে পাতাটা আবার খোলা — সার্ভার তখন লগইনের কার্ডে পাঠায় ("নিরাপত্তার জন্য বেরিয়ে গেছেন"), আর আবার
 *      ঢুকলে এই পাতাতেই ফেরে। ⓘ খোলা পাতায় বসে থাকা গোপন সংখ্যা স্ক্রিনে থেকে যায় না।
 *
 *   ৩. বের হওয়ার ৬০ সেকেন্ড আগে সতর্কতা (মালিক, ৮ ডিসেম্বর ২০২৬; NIST SP 800-63B §7.2 আর OWASP ASVS V3-এর "আগে জানাও") —
 *      `dialog#abos-idle-warn` (role="alertdialog"), সেকেন্ড গোনা চোখে প্রতি সেকেন্ডে, আর পর্দা-পাঠকে কেবল কয়েকটা ধাপে
 *      (৬০/৩০/১৫/১০/৫ — প্রতি সেকেন্ডে বললে কিছুই শোনা যায় না)। "থাকছি" = সঙ্গে সঙ্গে "আছি"; "এখনই বেরোই" = বের হওয়ার ফর্ম।
 *      ⓘ ডায়ালগের ভিতরের চাপ "কাজ" নয় — নইলে "এখনই বেরোই" চাপার আগেই ডায়ালগ বন্ধ হয়ে যেত।
 *
 * ⓘ কয়েকটা ট্যাব খোলা থাকলে শেষ কাজ সব ট্যাবের মিলিয়ে (localStorage) — একটায় কাজ চললে অন্যটা ফিরে খোলে না; আর ফিরে
 *   খোলা নিজে "কাজ" নয়, কারণ সময়টা সার্ভারের শেষ "আছি"-র পরেই, তাই সার্ভার তখন আগেই মেয়াদ পার করেছে।
 */

export const ALIVE_MS = 60_000
export const CHECK_MS = 15_000
/** সার্ভারের পরে — ঘড়ির সামান্য তফাতে পাতা যেন জেগে থাকা সেশনে ফিরে না খোলে */
export const MARGIN_MS = 5_000
export const SHARED_KEY = 'abos.idle.last'
/** বের হওয়ার কত আগে সতর্কতা */
export const WARN_MS = 60_000
export const TICK_MS = 1_000
/** পর্দা-পাঠককে এই সেকেন্ডগুলোতেই বলা */
export const SPOKEN = [60, 30, 15, 10, 5]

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

    const policy = minutes * 60_000
    const limit = policy + MARGIN_MS
    const storage = win.localStorage
    const warn = doc.getElementById('abos-idle-warn')
    const lead = warn?.querySelector('[data-idle-lead]')
    const spoken = warn?.querySelector('[data-idle-spoken]')
    let last = now()
    let pinged = last
    let pending = null
    let gone = false
    let ticker = null
    let said = null

    writeShared(storage, last)

    const leave = () => {
        if (gone) return
        gone = true
        win.location.reload()
    }

    const ping = async () => {
        if (pending) win.clearTimeout(pending)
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

    const isOpen = () => Boolean(warn?.open)

    const hide = () => {
        if (ticker) win.clearInterval(ticker)
        ticker = null
        said = null
        if (isOpen()) warn.close()
    }

    const show = (seconds) => {
        if (!warn) return
        if (lead) lead.textContent = (lead.dataset.template || '').replace(':seconds', String(seconds))
        // ⓘ পর্দা-পাঠকে কেবল ধাপে ধাপে — প্রথমবার আর ৩০/১৫/১০/৫-এ
        const due = said === null || SPOKEN.some((n) => n < said && seconds <= n)
        if (spoken && due) {
            said = seconds
            spoken.textContent = lead ? lead.textContent : ''
        }
        if (!isOpen()) {
            if (typeof warn.showModal === 'function') warn.showModal()
            else warn.setAttribute('open', '')
            ticker = win.setInterval(check, TICK_MS)
        }
    }

    function check () {
        const latest = Math.max(last, readShared(storage))
        const idle = now() - latest
        if (idle >= limit) {
            hide()
            leave()
            return
        }
        if (idle >= policy - WARN_MS) {
            show(Math.max(0, Math.ceil((policy - idle) / 1000)))
        } else if (isOpen()) {
            // ⓘ অন্য ট্যাবে কাজ হলো — এখানের সতর্কতাও সরে যায়
            hide()
        }
    }

    const activity = (event) => {
        if (gone) return
        // ⓘ সতর্কতার ভিতরের চাপ/বোতাম "কাজ" নয় — বোতামগুলো নিজেরাই বলে দেয় কী হবে
        if (isOpen() && event?.target && warn.contains(event.target)) return
        last = now()
        writeShared(storage, last)
        if (isOpen()) hide()
        if (pending) return
        const wait = pinged + ALIVE_MS - last
        if (wait <= 0) {
            ping()
        } else {
            pending = win.setTimeout(ping, wait)
        }
    }

    const stay = () => {
        if (gone) return
        last = now()
        writeShared(storage, last)
        hide()
        ping()
    }

    const leaveNow = () => {
        const form = warn?.querySelector('form[data-idle-leave]')
        hide()
        if (form) form.submit()
    }

    const stayButton = warn?.querySelector('[data-idle-stay]')
    const leaveButton = warn?.querySelector('[data-idle-leave-button]')
    stayButton?.addEventListener('click', stay)
    leaveButton?.addEventListener('click', leaveNow)
    // ⓘ Esc = "থাকছি" — জানালা বন্ধ করা মানে তিনি সামনে আছেন
    const onCancel = (event) => {
        event.preventDefault()
        stay()
    }
    warn?.addEventListener('cancel', onCancel)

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
        stay,
        leaveNow,
        stop () {
            EVENTS.forEach((name) => doc.removeEventListener(name, activity, options))
            doc.removeEventListener('visibilitychange', onVisible)
            stayButton?.removeEventListener('click', stay)
            leaveButton?.removeEventListener('click', leaveNow)
            warn?.removeEventListener('cancel', onCancel)
            win.clearInterval(timer)
            if (ticker) win.clearInterval(ticker)
            if (pending) win.clearTimeout(pending)
        },
    }
}
