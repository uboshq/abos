/*
 * ⭐ নেট না থাকলেও কাউন্টার চলে — বিল এই কম্পিউটারে থাকে, নেট ফিরলে নিজে যায় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ মালিক: "100% অফলাইন সিঙ্কের ব্যবস্থা করতে হবে … ইন্টারনেট আসতেই পাতাটা রিফ্রেশ মেরে হারায়া যাচ্ছে"। আগে নেট গেলে উপরে
 *   লাল "অফলাইন" দেখাত, কিন্তু "পরিশোধ" চাপলে ব্রাউজারের ভুলের পাতা — বিল নেই, কার্টও নেই।
 *
 * ⭐ যা করে:
 *   · "পরিশোধ" চাপার মুহূর্তে নেট আছে কিনা দেখে (৩ সেকেন্ডের ছোট প্রশ্ন) — না থাকলে বিলের ফর্মের সব ঘর এই কম্পিউটারে
 *     (localStorage) রাখে, বিলের নিজের চাবিসহ (`idempotency_key`), আর কাউন্টার পরের ক্রেতার জন্য খালি হয়।
 *   · নেট ফিরলে (আর প্রতি ৩০ সেকেন্ডে) অপেক্ষার বিলগুলো একটা একটা করে পাঠায়। ⛔ একই বিল দুবার হয় না — সার্ভার একই চাবির
 *     বিল আগেরটাই ফেরত দেয় ([[PosService::checkout()]])।
 *   · সার্ভার ফেরালে (যেমন IMEI ইতিমধ্যে বিক্রি) — "পাঠানো যায়নি" আর কারণ; হাতে দেখে মুছতে হয়, চুপচাপ হারায় না।
 *   · ছবি (বদল/প্রেসক্রিপশন) থাকা বিল রাখা যায় না — তখন স্পষ্ট বলে।
 * ⓘ সেশন ফুরোলে (৪১৯/৪০১) পাঠানো থামে, বিল থেকে যায় — আবার ঢুকলে যায়।
 */

export const QUEUE = 'abos:pos-queue'

export function readQueue (store) {
    try {
        const list = JSON.parse(store.getItem(QUEUE) || '[]')

        return Array.isArray(list) ? list : []
    } catch {
        return []
    }
}

export function writeQueue (store, list) {
    try {
        store.setItem(QUEUE, JSON.stringify(list))

        return true
    } catch {
        return false
    }
}

/** ফর্মের ঘরগুলো — নাম/মান জোড়া; ফাইল থাকলে জানায় (রাখা যায় না) */
export function formEntries (form, FormDataImpl = globalThis.FormData) {
    const entries = []
    let hasFiles = false

    for (const [name, value] of new FormDataImpl(form).entries()) {
        if (typeof value === 'string') {
            entries.push([name, value])
        } else if (value && value.size > 0) {
            hasFiles = true
        }
    }

    return { entries, hasFiles }
}

/** নেট সত্যিই আছে কিনা — ব্রাউজারের কথা আর একটা ছোট প্রশ্ন (৩ সেকেন্ড) */
export async function reachable (url, { fetcher = globalThis.fetch?.bind(globalThis), nav = globalThis.navigator, ms = 3000 } = {}) {
    if (nav && nav.onLine === false) {
        return false
    }

    if (!url || !fetcher) {
        return true
    }

    const ctl = typeof AbortController !== 'undefined' ? new AbortController() : null
    const timer = setTimeout(() => ctl?.abort(), ms)

    try {
        const r = await fetcher(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: ctl?.signal })

        return !!r && r.status > 0 && r.status < 500
    } catch {
        return false
    } finally {
        clearTimeout(timer)
    }
}

/** বিলটা রেখে দেওয়া — রাখা গেলে নতুন সারি, না গেলে null */
export function queueBill (store, form, meta = {}, now = Date.now(), FormDataImpl = globalThis.FormData) {
    const { entries, hasFiles } = formEntries(form, FormDataImpl)

    if (hasFiles) {
        return { saved: null, hasFiles: true }
    }

    const key = (entries.find(([n]) => n === 'idempotency_key') || [])[1] || String(now)
    const list = readQueue(store)

    if (list.some((b) => b.key === key)) {
        return { saved: list.find((b) => b.key === key), hasFiles: false }
    }

    const saved = { key, at: now, action: form.getAttribute('action') || '', entries, total: meta.total ?? null, lines: meta.lines ?? null, state: 'waiting', error: null }
    list.push(saved)

    return writeQueue(store, list) ? { saved, hasFiles: false } : { saved: null, hasFiles: false }
}

/** নতুন বিলের নতুন চাবি — রাখা বিলের চাবি পরের বিলে গেলে সার্ভার সেটাকে একই বিল ভাবত */
export function freshKey (form, cryptoImpl = globalThis.crypto) {
    const input = form.querySelector('[name=idempotency_key]')
    if (!input) {
        return ''
    }

    input.value = cryptoImpl?.randomUUID ? cryptoImpl.randomUUID() : 'k' + Date.now() + Math.random().toString(16).slice(2)

    return input.value
}

/**
 * অপেক্ষার বিল পাঠানো — একটা একটা করে, পুরনোটা আগে।
 *
 * @returns {Promise<{sent: number, failed: number, stopped: string|null}>}
 */
export async function sendQueue (store, { fetcher = globalThis.fetch?.bind(globalThis), csrf = '' } = {}) {
    const list = readQueue(store)
    let sent = 0
    let failed = 0
    let stopped = null

    for (const bill of list) {
        if (bill.state !== 'waiting') {
            continue
        }

        const body = new URLSearchParams()
        for (const [n, v] of bill.entries) {
            body.append(n, n === '_token' && csrf ? csrf : v)
        }

        let r
        try {
            r = await fetcher(bill.action, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-ABOS-Offline-Bill': '1' },
            })
        } catch {
            stopped = 'offline'
            break
        }

        if (r.status === 419 || r.status === 401) {
            stopped = 'session'
            break
        }

        if (r.status === 422) {
            let msg = ''
            try {
                const j = await r.json()
                const first = j && j.errors ? Object.values(j.errors)[0] : null
                msg = String((Array.isArray(first) ? first[0] : first) || j.message || '')
            } catch {
                msg = ''
            }
            bill.state = 'failed'
            bill.error = msg
            failed++
            continue
        }

        if (r.ok) {
            bill.state = 'sent'
            bill.sentAt = Date.now()
            sent++
            continue
        }

        // ⓘ সার্ভারের ভুল (৫০০/ডিপ্লয়) — বিল থাকে, পরে আবার
        stopped = 'server'
        break
    }

    // ⓘ পাঠানো বিল এক দিন দেখায়, তারপর মোছে; ফেরানো বিল থাকে যতক্ষণ না হাতে মোছা হয়
    const day = 24 * 3600 * 1000
    writeQueue(store, list.filter((b) => !(b.state === 'sent' && Date.now() - (b.sentAt || 0) > day)))

    return { sent, failed, stopped }
}

/** গোনা — অপেক্ষায়, ফেরানো, পাঠানো */
export function counts (store) {
    const list = readQueue(store)

    return {
        waiting: list.filter((b) => b.state === 'waiting').length,
        failed: list.filter((b) => b.state === 'failed').length,
        sent: list.filter((b) => b.state === 'sent').length,
    }
}

/** ফেরানো একটা বিল হাতে দেখে মোছা */
export function dropBill (store, key) {
    writeQueue(store, readQueue(store).filter((b) => b.key !== key))
}

/**
 * ⭐ কাউন্টারের পাতা নেট ছাড়াও খোলার জন্য রাখা — পটভূমির কর্মীকে (service worker) বলা "এই ঠিকানা রাখো", সাথে পাতা এখন যে
 *   `/build/` ফাইলগুলো পরে (পুরনোগুলো সে মোছে) — [[notification-sw.js]]। ⓘ ব্রাউজারে না থাকলে চুপ; কোনো ভুল কাউন্টার থামায় না।
 *
 * @return {Promise<boolean>} বলা গেল কি না
 */
export async function keepPageOffline (win = globalThis.window, doc = globalThis.document) {
    const sw = win && win.navigator && win.navigator.serviceWorker
    if (!sw || typeof sw.register !== 'function') return false
    try {
        await sw.register('/notification-sw.js')
        const reg = await sw.ready
        const assets = [...doc.querySelectorAll('link[href*="/build/"], script[src*="/build/"]')]
            .map((el) => el.getAttribute('href') || el.getAttribute('src'))
            .filter(Boolean)
        if (!reg || !reg.active) return false
        reg.active.postMessage({ type: 'abos-keep-page', url: win.location.href, assets })

        return true
    } catch (e) {
        return false
    }
}
