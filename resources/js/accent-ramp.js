/*
 * ⭐ নিজের রং — চেহারার পাতায় হাতে বাছা রং থেকে পুরো ধাপ, আর সাথে সাথে গোটা পাতায় নমুনা (মালিক, ২০ ডিসেম্বর ২০২৬)।
 * ⓘ হিসাব সার্ভারের [[AccentRamp]]-এর হুবহু — সেভের পরে পাতা যা আঁকে, নমুনাও তাই। রং বাছার ঘর (উজ্জ্বলতার বাক্স, রঙের ফিতে, hex)
 *   টপ বারের নামের রঙের একই ([[bar-name.js]]-এর সাহায্যকারী, app.css-এর [data-picker-*])।
 */
import { cleanColour, hexToHsv, hsvToHex } from './bar-name.js'

const WHITE = [255, 255, 255]
const DARK_INK = [26, 26, 26]
const DARKEST_CARD = [23, 24, 27]

const lin = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4 }
const lum = (c) => 0.2126 * lin(c[0]) + 0.7152 * lin(c[1]) + 0.0722 * lin(c[2])

export function contrastRgb (a, b) {
    const la = lum(a)
    const lb = lum(b)

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05)
}

/** HLS, Python-এর colorsys-এর মতো (০–১) */
export function toHls ([r8, g8, b8]) {
    const r = r8 / 255; const g = g8 / 255; const b = b8 / 255
    const max = Math.max(r, g, b); const min = Math.min(r, g, b)
    const l = (max + min) / 2
    if (max === min) return [0, l, 0]
    const d = max - min
    const s = l <= 0.5 ? d / (max + min) : d / (2 - max - min)
    const rc = (max - r) / d; const gc = (max - g) / d; const bc = (max - b) / d
    let h = r === max ? bc - gc : (g === max ? 2 + rc - bc : 4 + gc - rc)
    h = ((h / 6) % 1 + 1) % 1

    return [h, l, s]
}

// ⓘ PHP-এর round()-এর মতো (অর্ধেক উপরে) — Math.round ঋণাত্মকে আলাদা, কিন্তু এখানে সব ধনাত্মক
const round = (x) => Math.round(x)

export function fromHls (h, l, s) {
    if (s === 0) { const v = round(l * 255); return [v, v, v] }
    const m2 = l <= 0.5 ? l * (1 + s) : l + s - l * s
    const m1 = 2 * l - m2
    const v = (hue) => {
        hue = ((hue % 1) + 1) % 1
        if (hue < 1 / 6) return m1 + (m2 - m1) * hue * 6
        if (hue < 0.5) return m2
        if (hue < 2 / 3) return m1 + (m2 - m1) * (2 / 3 - hue) * 6

        return m1
    }

    return [round(v(h + 1 / 3) * 255), round(v(h) * 255), round(v(h - 1 / 3) * 255)]
}

const rgbOf = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
const str = (c) => c.join(' ')

/**
 * একটা #rrggbb থেকে ধাপ — [[AccentRamp::fromHex()]]-এর হুবহু।
 * @returns {{ ink: string, scale: Record<string,string>, dark: string, dark600: string, darkInk: string, adjusted: boolean } | null}
 */
export function buildRamp (hex) {
    const v = cleanColour(hex)
    if (! v.startsWith('#')) return null
    const c = rgbOf(v)
    const [h, l, s] = toHls(c)
    const onWhite = contrastRgb(c, WHITE)
    const onDark = contrastRgb(c, DARK_INK)
    let ink = WHITE
    let p600 = c
    let adjusted = false

    if (Math.max(onWhite, onDark) >= 4.5) {
        ink = onWhite >= onDark ? WHITE : DARK_INK
    } else {
        for (let step = 1; step <= 90 && contrastRgb(p600, ink) < 4.5; step++) p600 = fromHls(h, Math.max(0, l - step / 100), s)
        adjusted = true
    }

    const [h6, l6, s6] = toHls(p600)
    let p700 = p600
    for (let step = 1; step <= 8; step++) {
        const t = fromHls(h6, Math.max(0, l6 - step / 100), s6)
        if (contrastRgb(t, ink) < 4.6) break
        p700 = t
    }

    let dark = c
    if (! (contrastRgb(dark, DARKEST_CARD) >= 3 && contrastRgb(dark, DARK_INK) >= 4.5)) {
        for (let step = 1; step <= 90; step++) {
            const t = fromHls(h, Math.min(1, l + step / 100), s)
            if (contrastRgb(t, DARKEST_CARD) >= 3 && contrastRgb(t, DARK_INK) >= 4.5) { dark = t; break }
        }
    }
    const [hd, ld, sd] = toHls(dark)

    return {
        ink: str(ink),
        scale: {
            50: str(fromHls(h, 0.96, s)), 100: str(fromHls(h, 0.9, s)), 500: str(c),
            600: str(p600), 700: str(p700), 900: str(fromHls(h, 0.13, s)),
        },
        dark: str(dark),
        dark600: str(fromHls(hd, Math.min(0.85, ld + 0.1), sd)),
        darkInk: str(DARK_INK),
        adjusted,
    }
}

/** ধাপ থেকে CSS ভেরিয়েবল — [[Accent::styleFor()]]-এর একই নাম */
export function rampVars (ramp) {
    const out = {}
    for (const [step, rgb] of Object.entries(ramp.scale)) out['--accent-' + step] = rgb
    out['--accent-ink'] = ramp.ink
    out['--accent-chrome'] = ramp.scale[600]
    out['--accent-dark'] = ramp.dark
    out['--accent-dark-600'] = ramp.dark600
    out['--accent-dark-ink'] = ramp.darkInk

    return out
}

const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v))

/** চেহারার পাতার "নিজের রং" — বাক্স, ফিতে, hex; বাছলেই গোটা পাতায় নমুনা, "রাখুন" চাপলে সেভ */
export function accentPicker () {
    return {
        hex: '',
        hexField: '',
        hexBad: false,
        hue: 160,
        sat: 0.8,
        val: 0.7,
        pressing: false,
        adjusted: false,
        chosen: false,

        init () {
            const start = cleanColour(this.$root.dataset.current ?? '')
            this.chosen = start.startsWith('#')
            this.use(start.startsWith('#') ? start : '#10b981', true, false)
        },

        /** একটা রং বসানো — ঘর, নমুনা, সতর্কতা */
        use (hex, moveKnob = true, preview = true) {
            const v = cleanColour(hex)
            if (! v.startsWith('#')) return
            this.hex = v
            this.hexField = v
            this.hexBad = false
            if (moveKnob) {
                const hsv = hexToHsv(v)
                if (hsv) { if (hsv.s > 0) this.hue = hsv.h; this.sat = hsv.s; this.val = hsv.v }
            }
            this.placeKnob()
            this.$root?.style?.setProperty('--custom-accent', v)
            const ramp = buildRamp(v)
            this.adjusted = !! ramp?.adjusted
            if (preview && ramp) {
                this.chosen = true
                const root = document.documentElement
                for (const [k, val] of Object.entries(rampVars(ramp))) root.style.setProperty(k, val)
            }
        },

        placeKnob () {
            const sv = this.$refs?.sv
            if (! sv?.style) return
            sv.style.setProperty('--picker-hue', String(this.hue))
            sv.style.setProperty('--picker-x', (this.sat * 100).toFixed(2) + '%')
            sv.style.setProperty('--picker-y', ((1 - this.val) * 100).toFixed(2) + '%')
        },

        hueInput (event) {
            this.hue = clamp(Number(event.currentTarget.value) || 0, 0, 360)
            this.use(hsvToHex(this.hue, this.sat, this.val), false)
        },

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
            this.use(hsvToHex(this.hue, this.sat, this.val), false)
        },

        svKey (event) {
            const step = event.shiftKey ? 0.1 : 0.02
            const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] }
            const m = moves[event.key]
            if (! m) return
            event.preventDefault()
            this.sat = clamp(this.sat + m[0], 0, 1)
            this.val = clamp(this.val + m[1], 0, 1)
            this.use(hsvToHex(this.hue, this.sat, this.val), false)
        },

        hexInput () {
            let v = String(this.hexField ?? '').trim()
            if (v !== '' && ! v.startsWith('#')) v = '#' + v
            const ok = cleanColour(v).startsWith('#')
            this.hexBad = v !== '' && ! ok
            if (ok) this.use(v)
        },
    }
}
