/*
 * ⭐ টপ বারে কোম্পানির নাম (মালিক, ২০ ডিসেম্বর ২০২৬; [[BarName]]) — দুই কাজ:
 *  ১) ইউনিভার রূপে বারের নাম যতটা বড় ধরে ততটা, এক লাইনে; লম্বা নাম নিজে ছোট হয়, কখনো কাটে না, কখনো দুই লাইন নয় ([[fitBarName()]]).
 *  ২) কোম্পানির প্রোফাইলে ফন্ট আর রং বাছা — খোঁজা, বাছাই, আর উপরের হুবহু বারের নমুনায় সাথে সাথে দেখা ([[barNameSettings()]]).
 * ⓘ CSP-র Alpine: x-data-তে কেবল সরল কথা, যুক্তি এখানে। মাপ বসে CSS ভেরিয়েবলে (`--bar-name-size`, `--bar-name-font`, `--bar-name-colour`) —
 *   Blade-এ inline style নেই।
 */

/**
 * সবচেয়ে বড় যে মাপে লেখা ঘরে ধরে — `measure(px)` সেই মাপে লেখার চওড়া দেয়। অর্ধেক-অর্ধেক খোঁজা, আধা পিক্সেল পর্যন্ত।
 * ⓘ ধরে না এমন হলে সবচেয়ে ছোট মাপটা — তখনও কাটে না (CSS-এ nowrap), কেবল যতটা ছোট করা যায়।
 */
export function fitSize (measure, available, max, min = 12) {
    if (! (available >= 0) || ! (max > 0)) return max
    if (measure(max) <= available) return max
    // ⓘ আধা পিক্সেলের ধাপে খোঁজা — lo সবসময় ধরে, hi কখনো ধরে না
    let lo = Math.ceil(min * 2)
    let hi = Math.floor(max * 2)
    if (measure(lo / 2) > available) return min
    while (hi - lo > 1) {
        const mid = Math.floor((lo + hi) / 2)
        if (measure(mid / 2) <= available) lo = mid
        else hi = mid
    }

    return lo / 2
}

/** বারের উচ্চতা থেকে নামের সবচেয়ে বড় মাপ — উচ্চতার ৮৫% (মালিক, ২০ ডিসেম্বর ২০২৬: "টপ বারের উচ্চতার ৮৫% বড়") */
export function maxForBar (barHeight) {
    const h = Number(barHeight) || 0
    if (h <= 0) return 40

    return Math.round(h * 0.85)
}

/** খোঁজা — প্রতিটা শব্দ নামে থাকতে হবে, বড়-ছোট হরফ নির্বিশেষে */
export function matches (name, query) {
    const words = String(query ?? '').toLowerCase().trim().split(/\s+/).filter((w) => w !== '')
    const text = String(name ?? '').toLowerCase()

    return words.every((w) => text.includes(w))
}

/** রং কেবল #rrggbb — বাকি সব খালি (রূপের নিজের) */
export function cleanColour (value) {
    const v = String(value ?? '').trim()

    return /^#[0-9a-fA-F]{6}$/.test(v) ? v.toLowerCase() : ''
}

/** বারের নামটা আঁটানো — ইউনিভার রূপে, কোম্পানির নাম আর তার পরের শাখার জায়গা রেখে */
export function fitBarName (root = document) {
    if (root.documentElement?.dataset.ui !== 'blue') return
    const name = root.querySelector('header[data-topbar] [data-company-name]')
    const box = name?.closest('[data-company-text]')
    const bar = name?.closest('header[data-topbar]')
    if (! name || ! box || ! bar) return

    fitName(name, maxForBar(bar.clientHeight))
}

/**
 * একটা নাম তার নিজের বাক্সে আঁটানো — বারে আর প্রোফাইলের নমুনায় একই নিয়ম।
 * ⓘ ঘরের মাপ আন্দাজ নয় — লেখা নিজের বাক্সে উপচে পড়ছে কি না (scrollWidth > clientWidth), সেটাই মাপা।
 *   বাক্সটা CSS-এ ছোট হতে পারে (min-width: 0), শাখা পাশে নিজের জায়গা রাখে (flex: none) — তাই যেকোনো পর্দায় ঠিক।
 */
export function fitName (name, max) {
    const measure = (px) => {
        name.style.setProperty('--bar-name-size', px + 'px')

        return name.scrollWidth - name.clientWidth
    }
    name.style.setProperty('--bar-name-size', fitSize(measure, 0.5, max, 12) + 'px')
}

/** একবার বসানো — পাতা খোলা, পর্দার মাপ বদল আর ফন্ট এসে পৌঁছানোর পরে */
let watching = false

export function watchBarName () {
    if (watching || typeof window === 'undefined') return
    watching = true
    const run = () => fitBarName(document)
    let timer = null
    window.addEventListener('resize', () => {
        clearTimeout(timer)
        timer = setTimeout(run, 120)
    })
    document.fonts?.ready?.then(run)
    run()
}

/** কোম্পানির প্রোফাইলের "টপ বারে কোম্পানির নাম" — খোঁজা, ফন্ট আর রং বাছা, নমুনা */
export function barNameSettings () {
    return {
        q: '',
        font: '',
        colour: '',
        custom: '',
        none: false,

        init () {
            this.font = this.$root.dataset.font ?? ''
            this.colour = cleanColour(this.$root.dataset.colour)
            this.custom = this.colour || '#1d4ed8'
            this.paint()
        },

        /** নমুনার বারে বাছাটা দেখানো — CSS ভেরিয়েবল, নমুনার বাক্সেই */
        paint () {
            const box = this.$refs.preview
            if (! box) return
            const row = this.font === '' ? null : this.$root.querySelector('[data-font-row][data-value="' + this.font + '"]')
            if (row?.dataset.stack) box.style.setProperty('--bar-name-font', row.dataset.stack)
            else box.style.removeProperty('--bar-name-font')
            if (this.colour !== '') box.style.setProperty('--bar-name-colour', this.colour)
            else box.style.removeProperty('--bar-name-colour')
            // ⭐ উপরের আসল বারেও সাথে সাথে — নিচে নেমে বাছলেও বারে দেখা যায় (মালিক, ২০ ডিসেম্বর ২০২৬); সেভ না করলে পাতা বদলালেই আগেরটা ফেরে
            const bar = document.querySelector('header[data-topbar] [data-company-name]')
            if (bar) {
                if (row?.dataset.stack) bar.style.setProperty('font-family', row.dataset.stack, 'important')
                else bar.style.removeProperty('font-family')
                if (this.colour !== '') bar.style.setProperty('color', this.colour, 'important')
                else bar.style.removeProperty('color')
                if (typeof fitBarName === 'function') fitBarName(document)
            }
            for (const r of this.$root.querySelectorAll('[data-font-row]')) {
                r.dataset.on = r.dataset.value === this.font ? 'true' : 'false'
            }
            for (const s of this.$root.querySelectorAll('[data-swatch]')) {
                s.setAttribute('aria-checked', s.dataset.value === this.colour ? 'true' : 'false')
            }
            this.refit()
        },

        /** নমুনার নামও বারের মতো আঁটানো — ফন্ট এসে পৌঁছালে আবার */
        refit () {
            const name = this.$refs.previewName
            const box = this.$refs.preview
            if (! name || ! box || typeof name.scrollWidth !== 'number') return
            const run = () => fitName(name, maxForBar(box.clientHeight))
            run()
            const row = this.font === '' ? null : this.$root.querySelector('[data-font-row][data-value="' + this.font + '"]')
            if (row?.dataset.family && document.fonts?.load) {
                document.fonts.load('700 26px "' + row.dataset.family + '"').then(run, () => {})
            }
        },

        search () {
            let shown = 0
            for (const r of this.$root.querySelectorAll('[data-font-row]')) {
                const see = r.dataset.value === '' || matches(r.dataset.name, this.q)
                r.hidden = ! see
                shown += see ? 1 : 0
            }
            this.none = shown <= 1 && this.q.trim() !== ''
        },

        pickFont (event) {
            // ⓘ সারির রেডিও থেকে আসে (value), বা data-value বসানো যেকোনো ঘর থেকে
            const el = event.currentTarget
            this.font = String(el.dataset?.value ?? el.value ?? '')
            this.paint()
        },

        pickColour (event) {
            this.colour = cleanColour(event.currentTarget.dataset.value)
            this.paint()
        },

        customColour (event) {
            this.custom = cleanColour(event.currentTarget.value) || this.custom
            this.colour = this.custom
            this.paint()
        },
    }
}
