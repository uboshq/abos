/*
 * ⭐ কাউন্টারের পর্দা-লক — Ctrl+L (মালিক, ৩১ ডিসেম্বর ২০২৬); নিয়ম সার্ভারে ([[CounterLockController]], [[ScreenLock]])।
 *
 * ⓘ পাতা বদলায় না, তাই কার্ট যেমন ছিল তেমনই; ঢাকনার নিচের পর্দা `inert` — Tab, পাঠক বা চাবি কিছুই সেখানে পৌঁছায় না।
 * ⛔ সার্ভার তালা দিলে তবেই ঢাকনা — নেট না থাকলে মিথ্যা তালা নয়, কারণটা লেখা হয়।
 */
export default function counterLock({ locked = false, lockUrl = '', unlockUrl = '', texts = {} } = {}) {
    return {
        locked,
        pin: '',
        msg: '',
        note: '',
        busy: false,

        init() {
            this.onKey = (e) => this.key(e)
            window.addEventListener('keydown', this.onKey, true)
            if (this.locked) this.cover(true)
        },

        destroy() {
            window.removeEventListener('keydown', this.onKey, true)
        },

        /** ⓘ সবার আগে (capture) — লক থাকলে কাউন্টারের কোনো চাবি নিচের পর্দায় যায় না */
        key(e) {
            const k = String(e.key || '').toLowerCase()
            if (!this.locked) {
                if (k === 'l' && (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey) {
                    e.preventDefault()
                    e.stopImmediatePropagation()
                    this.lock()
                }
                return
            }
            const inside = this.$root.contains(e.target)
            const command = e.ctrlKey || e.metaKey || e.altKey || k === 'escape' || /^f\d{1,2}$/.test(k)
            if (inside && !command) {
                // ⓘ নিজের ঘরের লেখা চলে, কিন্তু কাউন্টারের শোনার কোড পর্যন্ত যায় না; Enter নিজেই খোলে
                e.stopImmediatePropagation()
                if (k === 'enter' && e.target?.tagName === 'INPUT') {
                    e.preventDefault()
                    this.unlock()
                }
                return
            }
            e.preventDefault()
            e.stopImmediatePropagation()
            this.focusPin()
        },

        cover(on) {
            document.querySelectorAll('[data-pos-sale]').forEach((x) => {
                x.inert = on
            })
            if (on) this.focusPin()
        },

        focusPin() {
            this.$nextTick(() => this.$refs.pin?.focus())
        },

        /** ⓘ চাবিটা পাতার `_token` ঘর থেকে — "আছি" (pos.js stayAlive) সেটা নতুন রাখে */
        async ask(method, url, body) {
            const token = document.querySelector('input[name=_token]')?.value || ''
            const r = await fetch(url, {
                method,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            })
            const j = await r.json().catch(() => ({}))
            const wrong = j.errors ? Object.values(j.errors).flat()[0] : j.message
            return { ok: r.ok && j.ok === true, message: r.ok ? '' : wrong || texts.failed || '' }
        },

        async lock() {
            if (this.locked || this.busy) return
            this.busy = true
            this.note = ''
            try {
                const a = await this.ask('PUT', lockUrl, {})
                if (a.ok) {
                    this.locked = true
                    this.pin = ''
                    this.msg = ''
                    this.cover(true)
                } else {
                    this.note = a.message
                }
            } catch {
                this.note = texts.failed || ''
            }
            this.busy = false
        },

        async unlock() {
            if (!this.locked || this.busy) return
            this.busy = true
            this.msg = ''
            try {
                const a = await this.ask('DELETE', unlockUrl, { pin: String(this.pin || '') })
                if (a.ok) {
                    this.locked = false
                    this.cover(false)
                } else {
                    this.msg = a.message
                    this.focusPin()
                }
            } catch {
                this.msg = texts.failed || ''
            }
            this.pin = ''
            this.busy = false
        },
    }
}
