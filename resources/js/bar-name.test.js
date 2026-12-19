import { describe, expect, it } from 'vitest'
import { barNameSettings, cleanColour, fitSize, matches, maxForBar } from './bar-name.js'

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
    })

    it('finds fonts by every word in any order', () => {
        expect(matches('Playfair Display', 'display play')).toBe(true)
        expect(matches('Hind Siliguri', 'baloo')).toBe(false)
        expect(matches('Anek Bangla', '')).toBe(true)
    })

    it('takes only a #rrggbb colour', () => {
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
})
