import { describe, expect, it } from 'vitest'
import {
    backgroundOf, barNameSettings, cleanColour, contrast, fitSize, hardToRead, hexToHsv, hexToRgb, hsvToHex, matches, maxForBar, metalOf,
    METALS, parseCssColour, rgbToHex,
} from './bar-name.js'

// ⓘ টপ বারে কোম্পানির নাম (মালিক, ২০ ডিসেম্বর ২০২৬) — বড়, এক লাইনে, লম্বা হলে ছোট, কখনো কাটা নয়
describe('company name in the top bar', () => {
    // ⓘ প্রতি পিক্সেল মাপে ১০টা অক্ষরের মতো চওড়া — measure(px) = px × অক্ষর × ০.৬
    const text = (chars) => (px) => px * chars * 0.6

    it('keeps the biggest size when the name fits', () => {
        expect(fitSize(text(10), 400, 34)).toBe(34)
    })

    it('shrinks a long name until it fits, to the half pixel', () => {
        const size = fitSize(text(40), 400, 34, 12)
        expect(text(40)(size)).toBeLessThanOrEqual(400)
        expect(text(40)(size + 0.5)).toBeGreaterThan(400)
        expect(size).toBe(16.5)
    })

    it('stops at the smallest size rather than cutting the name', () => {
        expect(fitSize(text(200), 400, 34, 12)).toBe(12)
    })

    it('the name may fill 85% of the bar height (owner, 20 Dec)', () => {
        expect(maxForBar(64)).toBe(54)
        expect(maxForBar(100)).toBe(85)
        expect(maxForBar(0)).toBe(40)
        expect(maxForBar(100, 'নকশী মোবাইল কর্নার')).toBe(80)
        expect(maxForBar(100, 'MR. GADGET CITY')).toBe(85)
    })

    it('finds fonts by every word in any order', () => {
        expect(matches('Playfair Display', 'display play')).toBe(true)
        expect(matches('Hind Siliguri', 'baloo')).toBe(false)
        expect(matches('Anek Bangla', '')).toBe(true)
    })

    it('takes only a #rrggbb colour or a known metal', () => {
        expect(cleanColour('metal:gold')).toBe('metal:gold')
        expect(cleanColour('metal:rose-gold')).toBe('metal:rose-gold')
        expect(cleanColour('metal:platinum')).toBe('')
        expect(cleanColour('metal:gold;color:red')).toBe('')
        expect(metalOf('metal:silver')).toBe('silver')
        expect(metalOf('#ffffff')).toBe('')
        expect(METALS).toEqual(['gold', 'silver', 'rose-gold', 'bronze'])
        expect(cleanColour('#1D4ED8')).toBe('#1d4ed8')
        expect(cleanColour('red')).toBe('')
        expect(cleanColour('#123')).toBe('')
        expect(cleanColour('#1d4ed8;background:url(x)')).toBe('')
    })

    it('picking a swatch or a custom colour keeps only a valid colour', () => {
        const c = barNameSettings()
        c.paint = () => {}
        c.pickColour({ currentTarget: { dataset: { value: '#B91C1C' } } })
        expect(c.colour).toBe('#b91c1c')
        c.custom = '#0e7490'
        c.customColour({ currentTarget: { value: 'nonsense' } })
        expect(c.colour).toBe('#0e7490')
        c.pickColour({ currentTarget: { dataset: { value: '' } } })
        expect(c.colour).toBe('')
    })

    it('picking a font from its radio keeps the radio value', () => {
        const c = barNameSettings()
        c.paint = () => {}
        c.pickFont({ currentTarget: { dataset: {}, value: 'hind-siliguri' } })
        expect(c.font).toBe('hind-siliguri')
        c.pickFont({ currentTarget: { dataset: {}, value: '' } })
        expect(c.font).toBe('')
    })

    it('turns hue, strength and brightness into hex and back', () => {
        expect(hsvToHex(0, 1, 1)).toBe('#ff0000')
        expect(hsvToHex(120, 1, 1)).toBe('#00ff00')
        expect(hsvToHex(240, 1, 0.5)).toBe('#000080')
        expect(hsvToHex(30, 0, 1)).toBe('#ffffff')
        expect(hsvToHex(400, 2, -1)).toBe('#000000')
        for (const hex of ['#1d4ed8', '#d4af37', '#0b1f33', '#f9a8d4', '#6b7280']) {
            const { h, s, v } = hexToHsv(hex)
            const back = hexToRgb(hsvToHex(h, s, v))
            const want = hexToRgb(hex)
            // ⓘ কোণ পূর্ণ সংখ্যায় — এক-দুই ধাপ সরে যেতে পারে, চোখে একই
            expect(Math.abs(back.r - want.r) + Math.abs(back.g - want.g) + Math.abs(back.b - want.b)).toBeLessThanOrEqual(9)
        }
        expect(hexToHsv('nonsense')).toBe(null)
        expect(rgbToHex(255, 128.4, -3)).toBe('#ff8000')
    })

    it('reads the browser colour forms', () => {
        expect(parseCssColour('rgb(11, 31, 51)')).toEqual({ r: 11, g: 31, b: 51, a: 1 })
        expect(parseCssColour('rgba(0, 0, 0, 0)')).toEqual({ r: 0, g: 0, b: 0, a: 0 })
        expect(parseCssColour('rgb(255 255 255 / 50%)')).toEqual({ r: 255, g: 255, b: 255, a: 0.5 })
        expect(parseCssColour('transparent')).toBe(null)
    })

    it('warns when a colour is hard to read on the bar, never for a dark one on white', () => {
        const white = { r: 255, g: 255, b: 255 }
        expect(contrast(white, { r: 0, g: 0, b: 0 })).toBeCloseTo(21, 5)
        expect(hardToRead('#ffffff', white)).toBe(true)
        expect(hardToRead('#fde047', white)).toBe(true)
        expect(hardToRead('#0b1f33', white)).toBe(false)
        expect(hardToRead('#ffffff', { r: 11, g: 31, b: 51 })).toBe(false)
        // ⓘ ধাতব আর রূপের নিজের রং মাপা হয় না
        expect(hardToRead('metal:gold', white)).toBe(false)
        expect(hardToRead('', white)).toBe(false)
    })

    it('finds the bar background through transparent boxes and mixes a see-through one on white', () => {
        const outer = { nodeType: 1, bg: 'rgb(11, 31, 51)', parentElement: null }
        const inner = { nodeType: 1, bg: 'rgba(0, 0, 0, 0)', parentElement: outer }
        expect(backgroundOf(inner, (e) => e.bg)).toEqual({ r: 11, g: 31, b: 51 })
        const half = { nodeType: 1, bg: 'rgba(0, 0, 0, 0.5)', parentElement: null }
        expect(backgroundOf(half, (e) => e.bg)).toEqual({ r: 127.5, g: 127.5, b: 127.5 })
        expect(backgroundOf(null)).toEqual({ r: 255, g: 255, b: 255 })
    })

    it('the own-colour box, band, arrows and hex field all set the colour at once', () => {
        const c = barNameSettings()
        let painted = 0
        c.paint = () => { painted++ }
        c.hue = 0
        c.sat = 1
        c.val = 1
        c.hueInput({ currentTarget: { value: '240' } })
        expect(c.colour).toBe('#0000ff')
        c.svKey({ key: 'ArrowDown', shiftKey: true, preventDefault () {} })
        expect(c.val).toBeCloseTo(0.9, 5)
        expect(c.colour).toBe(hsvToHex(240, 1, 0.9))
        c.svKey({ key: 'Tab', preventDefault () { throw new Error('Tab must not be stopped') } })
        c.hexField = 'd4af37'
        c.hexInput()
        expect(c.colour).toBe('#d4af37')
        expect(c.hexBad).toBe(false)
        c.hexField = '#zz'
        c.hexInput()
        expect(c.hexBad).toBe(true)
        expect(c.colour).toBe('#d4af37')
        c.pickColour({ currentTarget: { dataset: { value: 'metal:gold' } } })
        expect(c.colour).toBe('metal:gold')
        expect(painted).toBeGreaterThanOrEqual(4)
    })

    it('a picture never leaves the page: a file is only drawn, the field is emptied for the next one', () => {
        const c = barNameSettings()
        let shown = null
        c.showPhoto = (f) => { shown = f }
        const field = { files: ['picture'], value: 'C:/fake/picture.png' }
        c.photoFile({ currentTarget: field })
        expect(shown).toBe('picture')
        expect(field.value).toBe('')
        let stopped = false
        c.paste({ clipboardData: { items: [{ type: 'text/plain' }, { type: 'image/png', getAsFile: () => 'pasted' }] }, preventDefault () { stopped = true } })
        expect(shown).toBe('pasted')
        expect(stopped).toBe(true)
    })
})
