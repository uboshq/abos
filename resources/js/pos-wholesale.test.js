// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — দর পণ্যের পাইকারি দরে, না থাকলে সাধারণ দামে আর নোট; ধরন বদলালে সারির দর নতুন করে

const catalogue = [
    { id: 1, name: 'চাল', rate: '100.0000', wsale: '90.0000', available: '50', service: false },
    { id: 2, name: 'ডাল', rate: '150.0000', wsale: null, available: '50', service: false },
]

const counter = (resumed = []) => {
    document.body.innerHTML = '<form id="pos-billform"></form>'
    const c = pos(catalogue, 0, resumed, true, [], false, { texts: {} })
    c.$nextTick = (fn) => fn()
    c.pushDisplay = () => {}
    c.$refs = { search: { focus: () => {}, select: () => {} } }

    return c
}

const pick = (c, value) => c.kindChanged({ target: { value } })

describe('a wholesale sale', () => {
    it('puts the wholesale price on a new line', () => {
        const c = counter()
        pick(c, 'wholesale')
        c.add(catalogue[0])

        expect(c.mode).toBe('sale')
        expect(c.kindValue).toBe('wholesale')
        expect(Number(c.lines[0].rate)).toBe(90)
        expect(c.wsaleMissing(c.lines[0])).toBe(false)
    })

    it('falls back to the regular price and says so when there is no wholesale price', () => {
        const c = counter()
        pick(c, 'wholesale')
        c.add(catalogue[1])

        expect(Number(c.lines[0].rate)).toBe(150)
        expect(c.wsaleMissing(c.lines[0])).toBe(true)
    })

    it('reprices the lines already on the bill when the kind changes, both ways', () => {
        const c = counter()
        c.add(catalogue[0])
        expect(Number(c.lines[0].rate)).toBe(100)

        pick(c, 'wholesale')
        expect(Number(c.lines[0].rate)).toBe(90)

        pick(c, 'sale')
        expect(Number(c.lines[0].rate)).toBe(100)
        expect(c.wholesale).toBe(false)
    })

    it('leaves a price that was set by hand alone', () => {
        const c = counter()
        c.add(catalogue[0])
        c.lines[0].rate = '95'

        pick(c, 'wholesale')
        expect(c.lines[0].rate).toBe('95')
    })

    it('leaves a line priced on another screen (beauty) alone', () => {
        const c = counter([{ product_id: 1, name: 'চাল', rate: '100.0000', qty: '1', locked: true }])

        pick(c, 'wholesale')
        expect(Number(c.lines[0].rate)).toBe(100)
    })

    it('shows the wholesale price in the list and the price check', () => {
        const c = counter()
        expect(Number(c.priceOf(catalogue[0]))).toBe(100)

        pick(c, 'wholesale')
        expect(Number(c.priceOf(catalogue[0]))).toBe(90)
        expect(Number(c.priceOf(catalogue[1]))).toBe(150)
    })

    it('opens a held wholesale bill as wholesale', () => {
        const c = counter([{ product_id: 1, name: 'চাল', rate: '90.0000', qty: '2', wholesale: true }])

        expect(c.wholesale).toBe(true)
        expect(c.kindValue).toBe('wholesale')
    })
})
