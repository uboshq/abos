/*
 * ⭐ ক্রেতার দিকের ডিসপ্লে — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা "ক্রেতার-ডিসপ্লে-নমুনা.html", "ওকে")।
 *
 * দুই দিক:
 *   • `customerDisplay` — ডিসপ্লের পাতা (x-data)। একই ব্রাউজারের কাউন্টার BroadcastChannel-এ পাঠালে সাথে সাথে আঁকে;
 *     অন্য যন্ত্রে (ট্যাব/টিভি) সার্ভারের রিলে থেকে প্রতি দেড় সেকেন্ডে পড়ে। "পরিশোধ শেষ" কিছুক্ষণ পর নিজে "কেউ নেই"-তে ফেরে।
 *   • `wireCustomerDisplayPush` — কাউন্টার যে পাতায় `<meta name="pos-display-push">` আছে, সেখানে `abos:cart` ঘটনা
 *     ধরে ডিসপ্লেতে পাঠায়। ⓘ কাউন্টার শুধু `window.dispatchEvent(new CustomEvent('abos:cart', { detail: state }))` করে।
 *
 * ⛔ সার্ভার কেবল সাদা তালিকার ঘর রাখে ([[CustomerDisplayState]]); এখানে BroadcastChannel-এর পথেও একই ছাঁকনি —
 *   কাউন্টার ভুল করে কেনা দাম পাঠালেও পাশের পর্দায় ওঠে না।
 */

export const CHANNEL = 'abos-customer-display'

const LINE_KEYS = ['name', 'detail', 'colour', 'qty', 'unit_price', 'discount', 'amount', 'fresh']
const TOP_KEYS = ['phase', 'bill_no', 'customer', 'lines', 'totals', 'points', 'qr', 'qr_src', 'paid']
const TOTAL_KEYS = ['pieces', 'items', 'gross', 'discount', 'points', 'payable']

/** ⭐ সাদা তালিকা — জানা ঘর ছাড়া সব বাদ (সার্ভারের [[CustomerDisplayState]]-এর একই ঘর) */
export function onlyShown (raw) {
    const state = {}
    if (!raw || typeof raw !== 'object') return { phase: 'idle' }
    for (const key of TOP_KEYS) if (key in raw) state[key] = raw[key]
    if (!['sale', 'paid', 'idle'].includes(state.phase)) state.phase = 'idle'
    state.lines = Array.isArray(raw.lines)
        ? raw.lines.slice(0, 80).map((line) => {
            const out = {}
            for (const key of LINE_KEYS) if (line && key in line) out[key] = line[key]
            return out
        })
        : []
    const totals = raw.totals && typeof raw.totals === 'object' ? raw.totals : {}
    state.totals = {}
    for (const key of TOTAL_KEYS) state.totals[key] = totals[key] ?? '0'
    return state
}

/** টাকার লেখা — হাজারের কমা, দুই ঘর দশমিক কেবল ভগ্নাংশ থাকলে ("27,500", "1,250.50") */
export function money (value) {
    const n = Number(String(value ?? '0').replace(/,/g, ''))
    if (!Number.isFinite(n)) return '0'
    const whole = Math.abs(n) % 1 === 0
    return n.toLocaleString('en-US', { minimumFractionDigits: whole ? 0 : 2, maximumFractionDigits: 2 })
}

export function customerDisplay (config = {}) {
    return {
        s: { phase: 'idle', lines: [], totals: {} },
        stateUrl: config.stateUrl || '',
        paidSeconds: Number(config.paidSeconds || 15),
        heardAt: 0,
        paidTimer: null,
        pollTimer: null,
        channel: null,
        slide: 0,
        slides: Number(config.slides || 0),

        init () {
            if (typeof BroadcastChannel === 'function') {
                this.channel = new BroadcastChannel(CHANNEL)
                this.channel.onmessage = (event) => {
                    // ⛔ QR-এর ছবি কেবল সার্ভার থেকে — চ্যানেলের পথে আসা ছবি নেওয়া হয় না
                    const data = Object.assign({}, event.data || {})
                    delete data.qr_src
                    // ⓘ QR থাকলে ছবিটা আনতে রিলে এখনই পড়া হোক
                    this.heardAt = data.qr ? 0 : Date.now()
                    this.show(data)
                    if (data.qr) this.poll()
                }
            }
            this.poll()
            this.pollTimer = setInterval(() => this.poll(), 1500)
            if (this.slides > 1) setInterval(() => { this.slide = (this.slide + 1) % this.slides }, 8000)
        },

        destroy () {
            clearInterval(this.pollTimer)
            clearTimeout(this.paidTimer)
            if (this.channel) this.channel.close()
        },

        async poll () {
            // ⓘ একই ব্রাউজারের কাউন্টার গত ৩ সেকেন্ডে পাঠিয়েছে — রিলে পড়ার দরকার নেই
            if (!this.stateUrl || Date.now() - this.heardAt < 3000) return
            try {
                const response = await fetch(this.stateUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                if (response.ok) this.show(await response.json())
            } catch (e) {
                // ⓘ নেট গেলে শেষ অবস্থাই থাকে — পরের বার আবার চেষ্টা
            }
        },

        show (raw) {
            const next = onlyShown(raw)
            // ⓘ একই বিল "পরিশোধ শেষ" — সময়টা আবার গোনা শুরু হয় না, নইলে প্রতি পড়ায় পর্দা আটকে থাকত
            const samePaid = next.phase === 'paid' && this.s.phase === 'paid' && next.bill_no === this.s.bill_no
            if (next.phase === 'paid' && this.paidDone === next.bill_no) return
            this.s = next
            if (next.phase === 'paid' && !samePaid) {
                clearTimeout(this.paidTimer)
                this.paidTimer = setTimeout(() => { this.paidDone = next.bill_no; this.s = { phase: 'idle', lines: [], totals: {} } }, this.paidSeconds * 1000)
            }
            if (next.phase !== 'paid') this.paidDone = null
        },

        paidDone: null,

        isSale () { return this.s.phase === 'sale' },
        isPaid () { return this.s.phase === 'paid' },
        isIdle () { return this.s.phase !== 'sale' && this.s.phase !== 'paid' },
        hasCustomer () { return !!(this.s.customer && this.s.customer.name) },
        customerName () { return this.hasCustomer() ? this.s.customer.name : '' },
        customerTier () { return this.hasCustomer() && this.s.customer.tier ? this.s.customer.tier : '' },
        hasQr () { return typeof this.s.qr_src === 'string' && this.s.qr_src.startsWith('data:image/svg+xml;base64,') },
        qrSrc () { return this.hasQr() ? this.s.qr_src : '' },
        hasPoints () { return !!(this.s.points && Number(this.s.points.earn) > 0) },
        pointsEarn () { return this.hasPoints() ? this.s.points.earn : '0' },
        pointsBalance () { return this.s.points ? this.s.points.balance : '0' },
        hasDiscount () { return Number(this.s.totals.discount || 0) > 0 },
        hasPointsSpent () { return Number(this.s.totals.points || 0) > 0 },
        lineCount () { return this.s.lines.length },
        pieces () { return this.s.totals.pieces || '0' },
        parts () { return this.s.paid && Array.isArray(this.s.paid.parts) ? this.s.paid.parts : [] },
        change () { return this.s.paid ? this.s.paid.change : '0' },
        hasChange () { return Number(this.change()) > 0 },
        taka (value) { return '৳ ' + money(value) },
        minus (value) { return '− ৳ ' + money(value) },
        hasColour (line) { return !!(line.colour && line.colour.name) },
        colourName (line) { return this.hasColour(line) ? line.colour.name : '' },
        swatchStyle (line) { return { background: this.hasColour(line) && line.colour.swatch ? line.colour.swatch : '#94a3b8' } },
        hasLineDiscount (line) { return Number(line.discount || 0) > 0 },
        lineSub (line) { return line.qty + ' × ' + money(line.unit_price) },
        /** নমুনা s14 — ছাড়ের আগের দাম, কেটে দেখানো */
        lineWas (line) { return Number(line.amount || 0) + Number(line.discount || 0) },
        isSlide (index) { return this.slide === index },
    }
}

/*
 * ⭐ কাউন্টারের দিক — `<meta name="pos-display-push" content="…">` থাকলে `abos:cart` ধরে পাঠায়।
 * ⓘ একই ব্রাউজারে সাথে সাথে (BroadcastChannel), আর সার্ভারে প্রতি ৪০০ms-এ সর্বোচ্চ একবার (শেষ অবস্থাটা যায়)।
 */
export function wireCustomerDisplayPush (win = window, doc = document) {
    const meta = doc.querySelector('meta[name="pos-display-push"]')
    if (!meta) return null
    const url = meta.getAttribute('content')
    const csrf = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    const channel = typeof win.BroadcastChannel === 'function' ? new win.BroadcastChannel(CHANNEL) : null
    let pending = null
    let timer = null

    const send = () => {
        timer = null
        const body = JSON.stringify(pending)
        pending = null
        win.fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
            body,
        }).catch(() => {})
    }

    const push = (event) => {
        const state = onlyShown(event.detail)
        if (channel) channel.postMessage(state)
        pending = state
        if (!timer) timer = win.setTimeout(send, 400)
    }

    win.addEventListener('abos:cart', push)

    return { push: (state) => push({ detail: state }) }
}
