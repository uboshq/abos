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

    const fresh = () => (cryptoImpl?.randomUUID ? cryptoImpl.randomUUID() : 'k' + Date.now() + Math.random().toString(16).slice(2))
    input.value = fresh()

    /*
     * ⛔ এককালীন চিহ্নও নতুন (`_once`, [[OneSubmitPerForm]]) — রাখা বিল নিজের `_once` নিয়েই সারিতে থাকে; পাতা আবার আঁকা হয় না,
     *   তাই আগে পরের বিলও একই `_once` পেত। নেট ফিরলে যেটা আগে পৌঁছাত সেটাই জমা হত, পরেরটা "আগেই জমা হয়েছে" বলে
     *   কাউন্টারে ফিরত — সারি তাকে "পাঠানো" লিখত, অথচ বিলটা কোথাও নেই (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)। সার্ভার চিহ্নটা
     *   কেবল একবার নেয়, কে বানাল দেখে না; দ্রুত পথে পরে সার্ভারের দেওয়া চিহ্ন এর উপরে বসে ([[afterFastSale()]])।
     */
    const once = form.querySelector('[name=_once]')
    if (once) {
        once.value = fresh()
    }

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

const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

/**
 * ⭐ নেট ছাড়া রাখা বিলের অস্থায়ী রসিদ — ক্রেতা খালি হাতে যান না (অফলাইন বাধ্যতামূলক, ২১ ডিসেম্বর ২০২৬)।
 * ⛔ বিল নম্বর নয় — নেট ফিরলে বিল জমা হয়ে আসল নম্বর পায়; এখানে কেবল চাবির শেষ ৮ অক্ষর (একই বিল খোঁজার জন্য) আর "অস্থায়ী"।
 * ⓘ সব লেখা escape করা; পাতার CSP-র nonce নিয়ে ছোট একটা style — ৮০ মিমি কাগজে।
 *
 * @param {{company?: string, lines: Array<{name: string, qty: number|string, total: number}>, total: number, key: string, at: Date, t: Record<string, string>, nonce?: string}} bill
 */
export function offlineSlipHtml (bill) {
    const money = (n) => (Math.round((Number(n) || 0) * 100) / 100).toFixed(2)
    const rows = (bill.lines || []).map((l) => `<tr><td>${esc(l.name)}</td><td class="n">${esc(l.qty)}</td><td class="n">${money(l.total)}</td></tr>`).join('')
    const t = bill.t || {}
    const stamp = bill.at instanceof Date ? bill.at.toLocaleString() : ''
    const nonce = bill.nonce ? ` nonce="${esc(bill.nonce)}"` : ''

    return '<!doctype html><html><head><meta charset="utf-8"><style' + nonce + '>'
        + '@page{size:80mm auto;margin:3mm}body{font:12px sans-serif;width:74mm}h1{font-size:14px;text-align:center;margin:0}'
        + 'p{margin:2px 0;text-align:center}table{width:100%;border-collapse:collapse}td{padding:1px 0;vertical-align:top}.n{text-align:right;white-space:nowrap}'
        + '.sum td{border-top:1px solid #000;font-weight:bold}.mark{border:1px solid #000;padding:2px;font-weight:bold}</style></head><body>'
        + `<h1>${esc(bill.company)}</h1><p class="mark">${esc(t.provisional)}</p><p>${esc(stamp)} · ${esc(t.ref)} ${esc(String(bill.key || '').slice(-8))}</p>`
        + `<table>${rows}<tr class="sum"><td colspan="2">${esc(t.total)}</td><td class="n">${money(bill.total)}</td></tr></table>`
        + `<p>${esc(t.note)}</p></body></html>`
}

/** অস্থায়ী রসিদ ছাপা — আড়ালের ফ্রেমে, পাতা ছাড়া ([[print-frame.js]]-এর একই ধারা); ভুল হলে চুপ */
export function printSlip (html, doc = globalThis.document) {
    try {
        const frame = doc.createElement('iframe')
        frame.setAttribute('aria-hidden', 'true')
        frame.className = 'sr-only'
        frame.srcdoc = html
        frame.addEventListener('load', () => {
            try {
                frame.contentWindow.focus()
                frame.contentWindow.print()
            } finally {
                setTimeout(() => frame.remove(), 60000)
            }
        })
        doc.body.appendChild(frame)

        return true
    } catch (e) {
        return false
    }
}
