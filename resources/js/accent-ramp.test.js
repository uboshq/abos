// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { accentPicker, buildRamp, contrastRgb, rampVars } from './accent-ramp.js'

const rgb = (s) => s.split(' ').map(Number)

// ⭐ নিজের রং — একটা রং থেকে ধাপ, তালিকার রঙের একই পাহারা ([[AccentRamp]]-এর হুবহু)
describe('the accent ramp from one colour', () => {
    it('keeps the five greens exact on the button, with the ink that reads', () => {
        const emerald = buildRamp('#10B981')
        expect(emerald.scale[600]).toBe('16 185 129')
        expect(emerald.ink).toBe('26 26 26')
        expect(emerald.scale[700]).toBe('13 152 106')
        const royal = buildRamp('#0b7a55')
        expect(royal.ink).toBe('255 255 255')
        expect(royal.dark).toBe('14 150 105')
        expect(royal.adjusted).toBe(false)
    })

    it('every colour passes the same guards as the offered ones', () => {
        for (const hex of ['#10b981', '#ffeb3b', '#808080', '#1e3a8a', '#ff00ff', '#000000', '#ffffff', '#00a86b']) {
            const r = buildRamp(hex)
            expect(contrastRgb(rgb(r.scale[600]), rgb(r.ink))).toBeGreaterThanOrEqual(4.5)
            expect(contrastRgb(rgb(r.scale[700]), rgb(r.ink))).toBeGreaterThanOrEqual(4.5)
            expect(contrastRgb(rgb(r.dark), rgb(r.darkInk))).toBeGreaterThanOrEqual(4.5)
            expect(contrastRgb(rgb(r.dark), [23, 24, 27])).toBeGreaterThanOrEqual(3)
        }
    })

    it('says when it had to darken the colour for the button', () => {
        expect(buildRamp('#808080').adjusted).toBe(true)
        expect(buildRamp('#1e3a8a').adjusted).toBe(false)
    })

    it('rejects what is not #rrggbb', () => {
        expect(buildRamp('red')).toBe(null)
        expect(buildRamp('#123')).toBe(null)
    })

    it('names the same CSS variables the server writes', () => {
        const v = rampVars(buildRamp('#009b77'))
        expect(Object.keys(v)).toEqual(expect.arrayContaining(['--accent-600', '--accent-ink', '--accent-dark', '--accent-dark-600', '--accent-dark-ink', '--accent-chrome']))
    })

    it('the picker previews on the page and flags a hard colour', () => {
        document.body.innerHTML = '<div id="p" data-current=""></div>'
        const p = accentPicker()
        p.$root = document.getElementById('p')
        p.$refs = {}
        p.init()
        expect(p.chosen).toBe(false)
        p.hexField = '808080'
        p.hexInput()
        expect(p.hex).toBe('#808080')
        expect(p.adjusted).toBe(true)
        expect(p.chosen).toBe(true)
        expect(document.documentElement.style.getPropertyValue('--accent-500')).toBe('128 128 128')
        p.hexField = 'zz'
        p.hexInput()
        expect(p.hexBad).toBe(true)
    })
})
