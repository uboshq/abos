/**
 * ⭐ ফোনে QR দিয়ে কম্পিউটারে ঢোকা — কম্পিউটারের পপআপ (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২; [[QrSignIn]])।
 *
 * ⓘ ঠিকানাগুলো ব্লেডে (`data-start`, `data-status`, `data-finish`, `data-cancel`)। অবস্থা:
 *   loading → waiting (QR, ৬০ সেকেন্ডের গণনা; শেষে নতুন QR) → scanned (বড় সংখ্যা, "ফোনের অপেক্ষায়…")
 *   → approved (ঢোকা, পর্দা ১৯-এর "স্বাগতম") | denied | failed | tired (অনেকক্ষণ খোলা — থেমে থাকে, "নতুন কোড দেখান")।
 * ⛔ Alpine CSP — প্রতিটা হ্যান্ডলারে একটাই ডাক; লেখা সবসময় textContent, কেবল সার্ভারের বানানো SVG innerHTML-এ।
 */
import { showSignedIn, SIGNED_IN_MS } from './signin-passkey.js'

/** কতবার নিজে নিজে নতুন QR — তারপর থামে (খোলা ট্যাবে সারাদিন চাবি বানানো নয়) */
export const MAX_ROUNDS = 5

/** "কী হলো?" কত পরপর */
export const POLL_MS = 2000

/** গণনার পরের ধাপ — নতুন QR, না থামা */
export function nextAfterTimeout (rounds) {
    return rounds >= MAX_ROUNDS ? 'tired' : 'fresh'
}

/** সার্ভারের উত্তর → পপআপের অবস্থা */
export function phaseFor (state, current) {
    switch (state) {
        case 'scanned': return 'scanned'
        case 'approved': return 'approved'
        case 'denied': return 'denied'
        // ⓘ স্ক্যানের পরে মেয়াদ পেরোলে ব্যর্থ; অপেক্ষার মধ্যে পেরোলে গণনাই নতুন QR আনবে
        case 'expired': return current === 'scanned' ? 'failed' : current
        default: return current
    }
}

function token () {
    return document.querySelector('meta[name="csrf-token"]')?.content ??
        document.querySelector('input[name="_token"]')?.value ?? ''
}

async function call (url, method) {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token() },
        body: method === 'POST' ? '{}' : undefined,
    })

    if (! res.ok) throw new Error('http ' + res.status)

    return res.json()
}

export function signinQr () {
    return {
        phase: 'closed',
        left: 0,
        number: '',
        rounds: 0,
        tickTimer: null,
        pollTimer: null,

        get loading () { return this.phase === 'loading' },
        get waiting () { return this.phase === 'waiting' },
        get scanned () { return this.phase === 'scanned' },
        get denied () { return this.phase === 'denied' },
        get failed () { return this.phase === 'failed' },
        get tired () { return this.phase === 'tired' },
        get stopped () { return this.phase === 'denied' || this.phase === 'failed' || this.phase === 'tired' },
        get showQr () { return this.phase === 'waiting' || this.phase === 'loading' },
        get newIn () {
            return String(this.$el.dataset.template ?? '').replace(':seconds', String(this.left))
        },

        destroy () {
            this.stop()
        },

        /** আইকন সারির "ফোনে QR" — পপআপ খোলে আর প্রথম QR আনে */
        open () {
            this.$refs.dialog.showModal()
            this.rounds = 0
            this.fresh()
        },

        async fresh () {
            this.stop()
            this.phase = 'loading'
            this.number = ''

            try {
                const got = await call(this.$root.dataset.start, 'POST')
                this.$refs.qr.innerHTML = got.svg
                this.left = Number(got.seconds) || 60
                this.rounds += 1
                this.phase = 'waiting'
                this.tickTimer = window.setInterval(() => this.tick(), 1000)
                this.pollTimer = window.setInterval(() => this.poll(), POLL_MS)
            } catch (e) {
                this.phase = 'failed'
            }
        },

        /** "নতুন কোড দেখান" — গোনা আবার শূন্য থেকে */
        again () {
            this.rounds = 0
            this.fresh()
        },

        tick () {
            if (this.phase !== 'waiting') return

            this.left = Math.max(0, this.left - 1)
            if (this.left > 0) return

            if (nextAfterTimeout(this.rounds) === 'fresh') {
                this.fresh()
            } else {
                this.stop()
                this.phase = 'tired'
            }
        },

        async poll () {
            if (this.phase !== 'waiting' && this.phase !== 'scanned') return

            let got
            try {
                got = await call(this.$root.dataset.status, 'GET')
            } catch (e) {
                return
            }

            if (got.state === 'scanned') this.number = String(got.number ?? '')

            const next = phaseFor(got.state, this.phase)
            if (next === this.phase) return

            this.phase = next
            if (next === 'approved') {
                this.finish()
            } else if (next !== 'scanned') {
                this.stop()
            }
        },

        async finish () {
            this.stop()

            try {
                const done = await call(this.$root.dataset.finish, 'POST')
                this.$refs.dialog.close()
                if (showSignedIn(document, done)) {
                    window.setTimeout(() => window.location.assign(done.redirect), SIGNED_IN_MS)
                } else {
                    window.location.assign(done.redirect)
                }
            } catch (e) {
                this.phase = 'failed'
            }
        },

        /** ✕ বা Esc — অপেক্ষা থামে, সার্ভারেও মোছে (ঢোকা হয়ে গেলে নয়) */
        close () {
            this.$refs.dialog.close()
        },

        closed () {
            const was = this.phase
            this.stop()
            this.phase = 'closed'
            if (was !== 'approved') call(this.$root.dataset.cancel, 'POST').catch(() => {})
        },

        stop () {
            window.clearInterval(this.tickTimer)
            window.clearInterval(this.pollTimer)
            this.tickTimer = null
            this.pollTimer = null
        },
    }
}
