// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ মজুদের বেশি বিলে নয় (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — স্ক্যান, + বা লিখে; একই পণ্যের সব সারি মিলিয়ে; সেবায় সীমা নেই

const catalogue = [
    { id: 1, name: 'সাবান', rate: '50', available: '3.0000', service: false },
    { id: 2, name: 'ফিটিং', rate: '200', available: '0', service: true },
    { id: 3, name: 'শেষ', rate: '10', available: '0', service: false },
]

const counter = (features = {}) => {
    document.body.innerHTML = '<form id="pos-billform"></form>'
    const c = pos(catalogue, 0, [], true, [], false, {
        texts: { stockOnly: 'স্টকে আছে মাত্র :n টা', stockLine: 'স্টক :n' },
        features,
    })
    c.$nextTick = (fn) => fn()
    c.pushDisplay = () => {}
    c.$refs = { search: { focus: () => {}, select: () => {} } }

    return c
}

describe('the bill never goes above the stock', () => {
    it('stops a scan at the stock, with the notice', () => {
        const c = counter()
        for (let n = 0; n < 5; n++) c.add(catalogue[0])

        expect(c.lines).toHaveLength(1)
        expect(c.lines[0].qty).toBe(3)
        expect(c.stockMsg).toBe('স্টকে আছে মাত্র 3 টা')
    })

    it('adds no line when the stock is zero', () => {
        const c = counter()
        c.add(catalogue[2])

        expect(c.lines).toHaveLength(0)
        expect(c.stockMsg).toBe('স্টকে আছে মাত্র 0 টা')
    })

    it('stops the + button at the stock', () => {
        const c = counter()
        c.add(catalogue[0])
        c.more(c.lines[0], 0)
        c.more(c.lines[0], 0)
        c.more(c.lines[0], 0)

        expect(c.lines[0].qty).toBe(3)
        expect(c.stockMsg).not.toBe('')
    })

    it('brings a typed qty down to the stock, counting every line of the product', () => {
        const c = counter()
        c.add(catalogue[0])
        c.lines.push({ ...c.lines[0], usedPrice: 40, qty: 1 })
        c.lines[0].qty = 9
        c.capQty(c.lines[0])

        expect(c.lines[0].qty).toBe(2)
        expect(c.inBill(1)).toBe(3)
    })

    it('never limits a service', () => {
        const c = counter()
        c.add(catalogue[1])
        c.add(catalogue[1])

        expect(c.lines[0].qty).toBe(2)
        expect(c.stockMsg).toBe('')
        expect(c.stockNote(c.lines[0])).toBe('')
    })

    it('only warns when selling above the stock is allowed', () => {
        const c = counter({ allow_negative: true })
        for (let n = 0; n < 4; n++) c.add(catalogue[0])

        expect(c.lines[0].qty).toBe(4)
        expect(c.stockMsg).toBe('স্টকে আছে মাত্র 3 টা')
    })

    it('shows only the stock under the stepper — the bill quantity is already above', () => {
        const c = counter()
        c.add(catalogue[0])
        c.add(catalogue[0])

        expect(c.stockNote(c.lines[0])).toBe('স্টক 3')
        expect(c.stockClass(c.lines[0])).toBe('')
        c.add(catalogue[0])
        expect(c.stockClass(c.lines[0])).toBe('is-full')
    })
})
