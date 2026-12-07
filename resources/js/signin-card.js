/*
 * ⭐ লগইনের নতুন কার্ড — ছোট চারটা কম্পোনেন্ট (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, "সব পর্দা, ক্রমে")।
 *
 * ⛔ CSP-Alpine: ব্লেডের প্রতিটা হ্যান্ডলারে একটাই ডাক (`hold`, `release`, `toggle` …) — `a(); b = c` পুরো হ্যান্ডলারটাই
 *   মেরে দেয়। তাই সব যুক্তি এখানে, ব্লেড কেবল নাম ডাকে।
 *
 *   signinPassword   — 👁 চেপে ধরলে দেখা যায়, ছাড়লে লুকায়; 🔒 চাপলে খোলা থাকে, আবার চাপলে বন্ধ (পর্দা ১–২)
 *   signinDigits     — ছয়টা ঘর, আসলে একটা ঘর: পেস্ট, ফোনের "কোড বসাও", বাংলা অঙ্ক সব চলে (পর্দা ৭, ১১, ১২)
 *   signinCountdown  — তালার উল্টো-গণনা আর "আবার পাঠান (৫৫ সেকেন্ড)" (পর্দা ৫, ৭)
 *   signinNewPassword — নতুন পাসওয়ার্ডের শক্তি-মাপক আর "আবার লিখুন" মিলল কি না (পর্দা ৮)
 *   signinCodes      — আটটা ব্যাকআপ কোড: কপি, .txt নামানো, আর "রেখেছি" টিক না দিলে "শেষ" বন্ধ (পর্দা ১০)
 */

const BANGLA = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']

/** বাংলা অঙ্ক → ইংরেজি, আর অঙ্ক ছাড়া সব বাদ। */
export function onlyDigits (value) {
    return String(value ?? '')
        .replace(/[০-৯]/g, (d) => String(BANGLA.indexOf(d)))
        .replace(/\D/g, '')
}

/**
 * সেকেন্ড → "14:32"। ⓘ ABOS-এর নিয়মে সংখ্যা ইংরেজি অঙ্কে (ভাষার ফাইলের "30 সেকেন্ড"-এর মতো); `bangla` কেবল দরকার হলে।
 */
export function clock (seconds, bangla) {
    const s = Math.max(0, Math.floor(seconds))
    const text = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0')

    return bangla ? text.replace(/\d/g, (d) => BANGLA[Number(d)]) : text
}

/**
 * পাসওয়ার্ড কতটা শক্ত — ০ থেকে ৪, আর কোন কোন শর্ত মিলেছে।
 * ⓘ সার্ভারের নিয়ম (১২ অক্ষর, অক্ষর ও সংখ্যা, ফাঁসের তালিকা) এর উপরের; এটা কেবল দেখায়, আটকায় না।
 */
export function strength (password) {
    const p = String(password ?? '')
    const parts = {
        length: p.length >= 12,
        cases: /[a-z]/.test(p) && /[A-Z]/.test(p),
        digit: /\d/.test(p),
        symbol: /[^A-Za-z0-9]/.test(p),
    }
    const score = p === '' ? 0 : Object.values(parts).filter(Boolean).length

    return { score, parts, length: p.length }
}

export function signinPassword () {
    return {
        held: false,
        open: false,
        capsOn: false,

        get type () {
            return this.held || this.open ? 'text' : 'password'
        },
        get pressed () {
            return this.open ? 'true' : 'false'
        },
        hold () {
            this.held = true
        },
        release () {
            this.held = false
        },
        toggle () {
            this.open = ! this.open
        },
        caps (event) {
            this.capsOn = Boolean(event && event.getModifierState && event.getModifierState('CapsLock'))
        },
    }
}

export function signinDigits (size = 6) {
    return {
        value: '',
        focused: false,

        digit (i) {
            return this.value.charAt(i)
        },
        current (i) {
            return this.focused && (i === Math.min(this.value.length, size - 1))
        },
        type (event) {
            const clean = onlyDigits(event.target.value).slice(0, size)

            event.target.value = clean
            this.value = clean
        },
        focus () {
            this.focused = true
        },
        blur () {
            this.focused = false
        },
    }
}

export function signinCountdown (seconds = 0, done = 'reload') {
    return {
        left: Math.max(0, Number(seconds) || 0),
        timer: null,

        init () {
            this.timer = setInterval(() => this.tick(), 1000)
        },
        destroy () {
            clearInterval(this.timer)
        },
        tick () {
            this.left = Math.max(0, this.left - 1)

            if (this.left > 0) return

            clearInterval(this.timer)

            // ⓘ তালার গণনা শূন্যে — পাতা নতুন করে খোলে, সার্ভার আবার মাপে (ঘড়ির উপর ভরসা নয়)
            if (done === 'reload') window.location.reload()
        },
        get text () {
            return clock(this.left, false)
        },
        get running () {
            return this.left > 0
        },
        get waiting () {
            return this.left > 0 ? 'true' : 'false'
        },
        /**
         * "আবার পাঠান (:seconds সেকেন্ড)" → "আবার পাঠান (৫৫ সেকেন্ড)" — ছাঁচটা ব্লেডের `data-template`-এ
         * (অনুবাদের লেখা এক্সপ্রেশনের ভিতরে বসালে উদ্ধৃতিচিহ্নে ভাঙত)।
         */
        get label () {
            const n = String(this.left)
            const template = String(this.$el.dataset.template ?? '')

            return template.replace(':seconds', n)
        },
    }
}

export function signinNewPassword () {
    /*
     * ⚠️ `...signinPassword()` নয় — স্প্রেড getter-কে একবারের মানে জমিয়ে দেয়, তখন `type` চিরকাল 'password' থাকত।
     * ⓘ বর্ণনা ধরে জোড়া, তাই getter getter-ই থাকে।
     */
    return Object.defineProperties(newPasswordParts(), Object.getOwnPropertyDescriptors(signinPassword()))
}

/** নতুন পাসওয়ার্ডের নিজের অংশ — মাপক আর মেলানো; চোখ-তালা আসে [[signinPassword]] থেকে */
function newPasswordParts () {
    return {
        first: '',
        second: '',
        busy: false,

        /** দ্বিতীয় জমা আটকানো — একটাই ডাক, CSP-Alpine-এর নিয়মে */
        send (event) {
            if (this.busy) {
                event.preventDefault()

                return
            }
            this.busy = true
        },

        typeFirst (event) {
            this.first = event.target.value
        },
        typeSecond (event) {
            this.second = event.target.value
        },
        get score () {
            return strength(this.first).score
        },
        /** মাপকের দাগ — transform দিয়ে (width নয়), কম্পোজিটরে চলে */
        get bar () {
            return 'transform: scaleX(' + (this.score / 4) + ')'
        },
        get level () {
            return this.score >= 4 ? 'strong' : (this.score >= 2 ? 'fair' : 'weak')
        },
        get has () {
            return strength(this.first).parts
        },
        get count () {
            return this.first.length
        },
        /** ":count অক্ষর" → "১০ অক্ষর" — ছাঁচ ব্লেডের `data-template`-এ */
        get lengthLabel () {
            const n = String(this.first.length)
            const template = String(this.$el.dataset.template ?? '')

            return template.replace(':count', n)
        },
        get matches () {
            return this.second !== '' && this.second === this.first
        },
    }
}

/**
 * ⭐ ব্যাকআপ কোডের পর্দা (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১০)।
 *
 * ⓘ কোডগুলো ব্লেডের `data-codes`-এ (একটা লাইনে একটা), মাথার লাইন `data-head`-এ, ফাইলের নাম `data-file`-এ — সব ব্রাউজারের
 * ভিতরে; সার্ভারে কোনো ফাইল বা ঠিকানা নেই, তাই কোডগুলো আর কোথাও থাকে না।
 */
export function signinCodes () {
    return {
        saved: false,
        copied: false,

        holder () {
            return this.$el.closest('[data-codes]')
        },
        get text () {
            const el = this.holder()

            return String(el.dataset.head ?? '') + '\n\n' + String(el.dataset.codes ?? '') + '\n'
        },
        get locked () {
            return ! this.saved
        },
        copy () {
            if (! navigator.clipboard) return

            // ⓘ কপি না গেলে (অনিরাপদ সংযোগ, অনুমতি নেই) "কপি হয়েছে" দেখানো হয় না — মিথ্যা খবর নয়
            navigator.clipboard.writeText(this.text).then(() => {
                this.copied = true
            }).catch(() => {})
        },
        download () {
            const url = URL.createObjectURL(new Blob([this.text], { type: 'text/plain;charset=utf-8' }))
            const link = document.createElement('a')

            link.href = url
            link.download = String(this.holder().dataset.file ?? 'backup-codes.txt')
            document.body.appendChild(link)
            link.click()
            link.remove()
            URL.revokeObjectURL(url)
        },
        tick (event) {
            this.saved = Boolean(event.target.checked)
        },
    }
}
