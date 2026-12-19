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
export function maxForBar (barHeight, text = '') {
    const h = Number(barHeight) || 0
    if (h <= 0) return 40
    // ⭐ বাংলা নাম ৮০%, ইংরেজি ৮৫% — বাংলার মাত্রা আর কার-চিহ্ন উপরে-নিচে বেরোয়, ৮৫%-এ মাথা কাটা পড়ত (মালিক, ২০ ডিসেম্বর ২০২৬)
    const share = /[\u0980-\u09FF]/.test(String(text ?? '')) ? 0.80 : 0.85

    return Math.round(h * share)
}

/** খোঁজা — প্রতিটা শব্দ নামে থাকতে হবে, বড়-ছোট হরফ নির্বিশেষে */
export function matches (name, query) {
    const words = String(query ?? '').toLowerCase().trim().split(/\s+/).filter((w) => w !== '')
    const text = String(name ?? '').toLowerCase()

    return words.every((w) => text.includes(w))
}

/** ⓘ ধাতব রঙের নাম — সার্ভারের [[BarName::METALS]]-এর একই চাবি (ঢালটা সেখানেই, পাতার <style>-এ ঘরের পটভূমি হয়ে আসে) */
export const METALS = ['gold', 'silver', 'rose-gold', 'bronze']

/** রং কেবল #rrggbb বা ধাতব নাম ('metal:gold') — বাকি সব খালি (রূপের নিজের) */
export function cleanColour (value) {
    const v = String(value ?? '').trim()
    if (v.startsWith('metal:')) return METALS.includes(v.slice(6)) ? v : ''

    return /^#[0-9a-fA-F]{6}$/.test(v) ? v.toLowerCase() : ''
}

/** 'metal:gold' → 'gold', নইলে '' */
export function metalOf (colour) {
    const v = cleanColour(colour)

    return v.startsWith('metal:') ? v.slice(6) : ''
}

/* ── রঙের হিসাব — নিজের রং (রঙের ঘর + উজ্জ্বলতার বাক্স), ছবি থেকে রং, আর বারের পটে পড়া যায় কি না ───────────── */

const clamp = (n, lo, hi) => Math.min(hi, Math.max(lo, n))
const hex2 = (n) => clamp(Math.round(n), 0, 255).toString(16).padStart(2, '0')

export function rgbToHex (r, g, b) {
    return '#' + hex2(r) + hex2(g) + hex2(b)
}

/** '#rrggbb' → {r, g, b}; ভুল হলে null */
export function hexToRgb (hex) {
    const v = cleanColour(hex)
    if (! v.startsWith('#')) return null

    return { r: parseInt(v.slice(1, 3), 16), g: parseInt(v.slice(3, 5), 16), b: parseInt(v.slice(5, 7), 16) }
}

/** রং-চাকার কোণ (০–৩৬০), গাঢ়ত্ব আর উজ্জ্বলতা (০–১) → '#rrggbb' */
export function hsvToHex (h, s, v) {
    const hh = ((Number(h) % 360) + 360) % 360
    const ss = clamp(Number(s) || 0, 0, 1)
    const vv = clamp(Number(v) || 0, 0, 1)
    const f = (n) => {
        const k = (n + hh / 60) % 6

        return vv - vv * ss * Math.max(0, Math.min(k, 4 - k, 1))
    }

    return rgbToHex(f(5) * 255, f(3) * 255, f(1) * 255)
}

/** '#rrggbb' → {h, s, v}; ভুল হলে null */
export function hexToHsv (hex) {
    const c = hexToRgb(hex)
    if (! c) return null
    const r = c.r / 255
    const g = c.g / 255
    const b = c.b / 255
    const max = Math.max(r, g, b)
    const d = max - Math.min(r, g, b)
    let h = 0
    if (d !== 0) {
        if (max === r) h = 60 * (((g - b) / d) % 6)
        else if (max === g) h = 60 * ((b - r) / d + 2)
        else h = 60 * ((r - g) / d + 4)
    }

    return { h: Math.round((h + 360) % 360), s: max === 0 ? 0 : d / max, v: max }
}

/** ব্রাউজারের 'rgb(1, 2, 3)' / 'rgba(1, 2, 3, 0.5)' / 'rgb(1 2 3 / 50%)' → {r, g, b, a}; না বুঝলে null */
export function parseCssColour (text) {
    const m = String(text ?? '').match(/rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:\s*[,/]\s*([\d.]+)(%?))?\s*\)/)
    if (! m) return null
    let a = m[4] === undefined ? 1 : Number(m[4])
    if (m[5] === '%') a /= 100

    return { r: Number(m[1]), g: Number(m[2]), b: Number(m[3]), a }
}

/** WCAG আপেক্ষিক উজ্জ্বলতা */
export function luminance ({ r, g, b }) {
    const ch = (c) => {
        const x = c / 255

        return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4)
    }

    return 0.2126 * ch(r) + 0.7152 * ch(g) + 0.0722 * ch(b)
}

/** দুই রঙের পার্থক্য (WCAG contrast ratio, ১–২১) */
export function contrast (a, b) {
    const la = luminance(a)
    const lb = luminance(b)

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05)
}

/**
 * ⓘ বড় লেখায় ৩:১-এর কম হলে পড়া কঠিন (WCAG 1.4.3, বড় লেখা) — সতর্ক করা হয়, থামানো নয় (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *   ধাতব আর রূপের নিজের রং মাপা হয় না।
 */
export function hardToRead (colour, background) {
    const c = hexToRgb(colour)
    if (! c || ! background) return false

    return contrast(c, background) < 3
}

/** একটা ঘরের আসল পটের রং — স্বচ্ছ হলে উপরের ঘরে খোঁজা, অর্ধস্বচ্ছ হলে সাদার উপর মেশানো; কিছু না পেলে সাদা */
export function backgroundOf (el, read = (e) => getComputedStyle(e).backgroundColor) {
    let node = el
    while (node && node.nodeType === 1) {
        const c = parseCssColour(read(node))
        if (c && c.a > 0) {
            return { r: c.r * c.a + 255 * (1 - c.a), g: c.g * c.a + 255 * (1 - c.a), b: c.b * c.a + 255 * (1 - c.a) }
        }
        node = node.parentElement
    }

    return { r: 255, g: 255, b: 255 }
}

/** বারের নামটা আঁটানো — ইউনিভার রূপে, কোম্পানির নাম আর তার পরের শাখার জায়গা রেখে */
export function fitBarName (root = document) {
    if (root.documentElement?.dataset.ui !== 'blue') return
    const name = root.querySelector('header[data-topbar] [data-company-name]')
    const box = name?.closest('[data-company-text]')
    const bar = name?.closest('header[data-topbar]')
    if (! name || ! box || ! bar) return

    fitName(name, maxForBar(bar.clientHeight, name.textContent))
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

/**
 * কোম্পানির প্রোফাইলের "টপ বারে কোম্পানির নাম" — খোঁজা, ফন্ট আর রং বাছা, নমুনা।
 * ⭐ ২০ ডিসেম্বর ২০২৬ (মালিক): নমুনা সবসময় চোখের সামনে (উপরে আটকানো), প্রতিটা বাছাই সাথে সাথে নমুনায় আর আসল বারে;
 *   নিজের রং এখানেই (রঙের ফিতে + উজ্জ্বলতার বাক্স + hex) — নমুনা ঢাকা কোনো পপআপ নয়; ছবি থেকে রং (ছবি রাখা হয় না, কেবল এই পাতায়)।
 */
export function barNameSettings () {
    return {
        q: '',
        font: '',
        colour: '',
        custom: '',
        none: false,
        // ⓘ নিজের রং — রং-চাকার কোণ, গাঢ়ত্ব, উজ্জ্বলতা; hex-এর ঘর
        hue: 220,
        sat: 0.85,
        val: 0.85,
        hexField: '',
        hexBad: false,
        // ⓘ শাখার পিলের রং — খালি = সাদা
        branchColour: '',
        // ⓘ বারের পটে পড়া কঠিন কি না — সতর্ক, থামানো নয়
        lowContrast: false,
        // ⓘ ছবি থেকে রং
        photo: false,
        pressing: false,
        canDrop: false,

        init () {
            this.branchColour = cleanColour(this.$root.dataset.branchColour).startsWith('#') ? cleanColour(this.$root.dataset.branchColour) : ''
            this.font = this.$root.dataset.font ?? ''
            this.colour = cleanColour(this.$root.dataset.colour)
            this.custom = this.colour.startsWith('#') ? this.colour : '#1d4ed8'
            this.syncPicker(this.custom)
            this.canDrop = typeof window !== 'undefined' && 'EyeDropper' in window
            this.paint()
            this.paintBranch()
            // ⓘ পর্দার মাপ বদলালে (ফোন ঘোরানো, জানালা ছোট) নমুনার নামও আবার আঁটানো — বারের মতোই
            if (typeof window !== 'undefined') {
                let timer = null
                window.addEventListener('resize', () => {
                    clearTimeout(timer)
                    timer = setTimeout(() => this.refit(), 120)
                })
            }
        },

        /** ধাতব রঙের ঢাল — তার ঘরের পটভূমি থেকেই পড়া ([[BarName::sampleRules()]]), দুই জায়গায় লেখা নয় */
        metalFill () {
            const metal = metalOf(this.colour)
            if (metal === '') return ''
            const swatch = this.$root.querySelector('[data-swatch][data-value="metal:' + metal + '"]')

            return swatch ? getComputedStyle(swatch).backgroundImage : ''
        },

        /** নমুনার বারে আর উপরের আসল বারে বাছাটা দেখানো */
        paint () {
            const box = this.$refs.preview
            const row = this.font === '' ? null : this.$root.querySelector('[data-font-row][data-value="' + this.font + '"]')
            const fill = this.metalFill()
            const hex = this.colour.startsWith('#') ? this.colour : ''

            if (box) {
                if (row?.dataset.stack) box.style.setProperty('--bar-name-font', row.dataset.stack)
                else box.style.removeProperty('--bar-name-font')
                if (fill !== '') {
                    box.style.setProperty('--bar-name-colour', 'transparent')
                    box.style.setProperty('--bar-name-fill', fill)
                } else {
                    box.style.removeProperty('--bar-name-fill')
                    if (hex !== '') box.style.setProperty('--bar-name-colour', hex)
                    else box.style.removeProperty('--bar-name-colour')
                }
            }

            // ⭐ উপরের আসল বারেও সাথে সাথে — নিচে নেমে বাছলেও বারে দেখা যায় (মালিক, ২০ ডিসেম্বর ২০২৬); সেভ না করলে পাতা বদলালেই আগেরটা ফেরে
            const bar = document.querySelector('header[data-topbar] [data-company-name]')
            if (bar) {
                if (row?.dataset.stack) bar.style.setProperty('font-family', row.dataset.stack, 'important')
                else bar.style.removeProperty('font-family')
                if (fill !== '') {
                    bar.style.setProperty('color', 'transparent', 'important')
                    bar.style.setProperty('background-image', fill, 'important')
                    bar.style.setProperty('-webkit-background-clip', 'text', 'important')
                    bar.style.setProperty('background-clip', 'text', 'important')
                } else {
                    for (const p of ['background-image', '-webkit-background-clip', 'background-clip']) bar.style.removeProperty(p)
                    if (hex !== '') bar.style.setProperty('color', hex, 'important')
                    else bar.style.removeProperty('color')
                }
                fitBarName(document)
            }

            for (const r of this.$root.querySelectorAll('[data-font-row]')) {
                r.dataset.on = r.dataset.value === this.font ? 'true' : 'false'
            }
            for (const s of this.$root.querySelectorAll('[data-swatch], [data-swatch-none]')) {
                s.setAttribute('aria-checked', s.dataset.value === this.colour ? 'true' : 'false')
            }
            this.checkContrast(hex, bar ?? box)
            this.refit()
        },

        /** বারের পটে রংটা পড়া যায় কি না — আসল বারের পট, না পেলে নমুনার */
        checkContrast (hex, against) {
            this.lowContrast = hex !== '' && !! against && hardToRead(hex, backgroundOf(against))
        },

        /** নমুনার নামও বারের মতো আঁটানো — ফন্ট এসে পৌঁছালে আবার */
        refit () {
            const name = this.$refs.previewName
            const box = this.$refs.preview
            if (! name || ! box || typeof name.scrollWidth !== 'number') return
            const run = () => fitName(name, maxForBar(box.clientHeight, name.textContent))
            run()
            const row = this.font === '' ? null : this.$root.querySelector('[data-font-row][data-value="' + this.font + '"]')
            if (row?.dataset.family && document.fonts?.load) {
                document.fonts.load('700 26px "' + row.dataset.family + '"').then(() => {
                    run()
                    fitBarName(document)
                }, () => {})
            }
        },

        search () {
            let shown = 0
            for (const r of this.$root.querySelectorAll('[data-font-row]')) {
                const see = r.dataset.value === '' || matches(r.dataset.name, this.q)
                r.hidden = ! see
                shown += see ? 1 : 0
            }
            // ⓘ দলের মাথা — দলে একটাও না দেখালে মাথাও লুকায়
            for (const g of this.$root.querySelectorAll('[data-font-group]')) {
                g.hidden = ! g.querySelector('[data-font-row]:not([hidden])')
            }
            this.none = shown <= 1 && this.q.trim() !== ''
        },

        pickFont (event) {
            // ⓘ সারির রেডিও থেকে আসে (value), বা data-value বসানো যেকোনো ঘর থেকে
            const el = event.currentTarget
            this.font = String(el.dataset?.value ?? el.value ?? '')
            this.paint()
        },

        /** ⭐ শাখার রং — কেবল #rrggbb; খালি = সাদা (মালিক, ২০ ডিসেম্বর ২০২৬) */
        pickBranchColour (event) {
            const v = cleanColour(event.currentTarget.dataset.value)
            this.branchColour = v.startsWith('#') ? v : ''
            this.paintBranch()
        },

        /** শাখার রং নমুনায় আর উপরের আসল বারে — সাথে সাথে, সেভ না করলে পাতা বদলালেই আগেরটা */
        paintBranch () {
            const targets = [this.$refs.preview, document.querySelector('header[data-topbar] [data-shell-branch]')]
            for (const el of targets) {
                if (! el) continue
                if (this.branchColour !== '') el.style.setProperty('--bar-branch-colour', this.branchColour)
                else el.style.removeProperty('--bar-branch-colour')
            }
            for (const s of this.$root.querySelectorAll('[data-branch-swatch], [data-branch-swatch-none]')) {
                s.setAttribute('aria-checked', s.dataset.value === this.branchColour ? 'true' : 'false')
            }
        },

        pickColour (event) {
            this.colour = cleanColour(event.currentTarget.dataset.value)
            if (this.colour.startsWith('#')) this.syncPicker(this.colour)
            this.paint()
        },

        /** একটা hex রং বাছা — নিজের রঙের ঘর, ছবি, বা EyeDropper থেকে */
        useHex (hex, moveKnob = true) {
            const v = cleanColour(hex)
            if (! v.startsWith('#')) return
            this.custom = v
            this.colour = v
            if (moveKnob) this.syncPicker(v)
            else this.hexField = v
            this.paint()
        },

        /** আগের ধাঁচ — <input type="color"> বা যেকোনো ঘরের value */
        customColour (event) {
            const v = cleanColour(event.currentTarget.value)
            this.useHex(v.startsWith('#') ? v : this.custom)
        },

        /** নিজের রঙের ঘরগুলো একটা hex-এ বসানো — ফিতে, বাক্সের কাঁটা, hex-এর লেখা */
        syncPicker (hex) {
            const hsv = hexToHsv(hex)
            if (! hsv) return
            // ⓘ ধূসর রঙে কোণ থাকে না — আগের কোণটাই রাখা, ফিতে লাফায় না
            if (hsv.s > 0) this.hue = hsv.h
            this.sat = hsv.s
            this.val = hsv.v
            this.hexField = cleanColour(hex)
            this.hexBad = false
            this.placeKnob()
        },

        /** বাক্সের রং আর কাঁটার জায়গা — CSS ভেরিয়েবলে, Blade-এ inline style নেই */
        placeKnob () {
            const sv = this.$refs?.sv
            if (! sv?.style) return
            sv.style.setProperty('--picker-hue', String(this.hue))
            sv.style.setProperty('--picker-x', (this.sat * 100).toFixed(2) + '%')
            sv.style.setProperty('--picker-y', ((1 - this.val) * 100).toFixed(2) + '%')
        },

        hueInput (event) {
            this.hue = clamp(Number(event.currentTarget.value) || 0, 0, 360)
            this.useHex(hsvToHex(this.hue, this.sat, this.val), false)
            this.placeKnob()
        },

        /** উজ্জ্বলতার বাক্সে চাপা বা টানা */
        svDown (event) {
            this.pressing = true
            event.currentTarget.setPointerCapture?.(event.pointerId)
            this.svAt(event)
        },

        svMove (event) {
            if (this.pressing) this.svAt(event)
        },

        svUp () {
            this.pressing = false
        },

        svAt (event) {
            const rect = event.currentTarget.getBoundingClientRect()
            if (! rect.width || ! rect.height) return
            this.sat = clamp((event.clientX - rect.left) / rect.width, 0, 1)
            this.val = clamp(1 - (event.clientY - rect.top) / rect.height, 0, 1)
            this.placeKnob()
            this.useHex(hsvToHex(this.hue, this.sat, this.val), false)
        },

        /** কিবোর্ডে — তীর দিয়ে বাক্সের কাঁটা নড়ে (Shift = বড় ধাপ) */
        svKey (event) {
            const step = event.shiftKey ? 0.1 : 0.02
            const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] }
            const m = moves[event.key]
            if (! m) return
            event.preventDefault()
            this.sat = clamp(this.sat + m[0], 0, 1)
            this.val = clamp(this.val + m[1], 0, 1)
            this.placeKnob()
            this.useHex(hsvToHex(this.hue, this.sat, this.val), false)
        },

        /** hex লেখা — ঠিক হলে সাথে সাথে, ভুল হলে কেবল দাগ */
        hexInput () {
            let v = String(this.hexField ?? '').trim()
            if (v !== '' && ! v.startsWith('#')) v = '#' + v
            const ok = cleanColour(v).startsWith('#')
            this.hexBad = v !== '' && ! ok
            if (ok) this.useHex(v)
        },

        /* ── ছবি থেকে রং — ছবি এই পাতাতেই থাকে, কোথাও যায় না, রাখা হয় না ─────────────────────────────── */

        photoFile (event) {
            const file = event.currentTarget.files?.[0]
            if (file) this.showPhoto(file)
            // ⓘ একই ছবি আবার বাছলেও চলে
            event.currentTarget.value = ''
        },

        /** Ctrl+V — কপি করা ছবি */
        paste (event) {
            for (const item of event.clipboardData?.items ?? []) {
                if (item.type?.startsWith('image/')) {
                    const file = item.getAsFile()
                    if (file) {
                        event.preventDefault()
                        this.showPhoto(file)

                        return
                    }
                }
            }
        },

        showPhoto (file) {
            const canvas = this.$refs.photo
            if (! canvas || typeof createImageBitmap !== 'function') return
            createImageBitmap(file).then((img) => {
                // ⓘ পাশে ধরে এমন মাপে — ৩৬০px চওড়া পর্যন্ত, অনুপাত ঠিক রেখে
                const scale = Math.min(1, 360 / img.width, 360 / img.height)
                canvas.width = Math.max(1, Math.round(img.width * scale))
                canvas.height = Math.max(1, Math.round(img.height * scale))
                canvas.getContext('2d', { willReadFrequently: true }).drawImage(img, 0, 0, canvas.width, canvas.height)
                img.close?.()
                this.photo = true
            }, () => {})
        },

        clearPhoto () {
            const canvas = this.$refs.photo
            if (canvas) {
                canvas.getContext('2d')?.clearRect(0, 0, canvas.width, canvas.height)
                canvas.width = 0
                canvas.height = 0
            }
            this.photo = false
        },

        photoDown (event) {
            this.pressing = true
            event.currentTarget.setPointerCapture?.(event.pointerId)
            this.photoAt(event)
        },

        photoMove (event) {
            if (this.pressing) this.photoAt(event)
        },

        photoUp () {
            this.pressing = false
            this.$refs.lens?.removeAttribute('data-on')
        },

        /** চাপা জায়গার রং নেওয়া, আর পাশে ছোট বড়-কাচে আশপাশটা দেখানো */
        photoAt (event) {
            const canvas = event.currentTarget
            const rect = canvas.getBoundingClientRect()
            if (! rect.width || ! canvas.width) return
            const x = clamp(Math.floor((event.clientX - rect.left) * canvas.width / rect.width), 0, canvas.width - 1)
            const y = clamp(Math.floor((event.clientY - rect.top) * canvas.height / rect.height), 0, canvas.height - 1)
            const ctx = canvas.getContext('2d', { willReadFrequently: true })
            const d = ctx.getImageData(x, y, 1, 1).data
            this.useHex(rgbToHex(d[0], d[1], d[2]))

            const lens = this.$refs.lens
            if (lens?.getContext) {
                const l = lens.getContext('2d')
                l.imageSmoothingEnabled = false
                l.clearRect(0, 0, lens.width, lens.height)
                // ⓘ ১১×১১ পিক্সেল, ৮ গুণ বড়
                l.drawImage(canvas, x - 5, y - 5, 11, 11, 0, 0, lens.width, lens.height)
                // ⓘ আঙুলের ঠিক উপরে, ছবির ভিতরেই — পর্দার কিনারায় পাতা পাশে সরে না (ফোন)
                const half = (lens.offsetWidth || 88) / 2
                lens.style.setProperty('--lens-x', clamp(event.clientX - rect.left, half, Math.max(half, rect.width - half)) + 'px')
                lens.style.setProperty('--lens-y', (event.clientY - rect.top) + 'px')
                lens.setAttribute('data-on', '')
            }
        },

        /** ব্রাউজারের নিজের রং-তোলা (Chrome/Edge) — পর্দার যেকোনো জায়গা থেকে */
        eyeDrop () {
            if (! this.canDrop) return
            new window.EyeDropper().open().then((r) => {
                // ⓘ কোনো ব্রাউজার hex নয়, 'rgb(…)' দেয়
                const c = parseCssColour(r.sRGBHex)
                this.useHex(c ? rgbToHex(c.r, c.g, c.b) : r.sRGBHex)
            }, () => {})
        },
    }
}
