// ⭐ ক্রেতার ডিসপ্লের সুতো — `abos:cart` ঘটনার অবস্থা (12 Dec 2026; [[pos-display.js]])
import { describe, expect, it } from 'vitest'
import { cartState, emitCart, paidOnPage, paidState } from './pos-display.js'

const counter = (lines, extra = {}) => ({
    lines,
    lineBase: (l) => Number(l.rate) * Number(l.qty),
    lineTotal: (l) => Number(l.rate) * Number(l.qty) - (Number(l.discount) || 0),
    pointsTaka: 0,
    pointsInfo: null,
    get total() {
        return this.lines.reduce((s, l) => s + this.lineTotal(l), 0) - this.pointsTaka
    },
    ...extra,
})

describe('cartState', () => {
    it('is idle with an empty cart', () => {
        const s = cartState(counter([]))
        expect(s.phase).toBe('idle')
        expect(s.lines).toEqual([])
        expect(s.totals.payable).toBe(0)
    })

    it('shows each line with its colour, discount and the last one fresh', () => {
        const s = cartState(counter([
            { name: 'Redmi A3', code: 'RA3-1', colour: { name: 'নীল', swatch: '#2f5bd3' }, rate: '12500', qty: 1, discount: '500' },
            { name: 'Cable', code: 'C1', colour: null, rate: '150.50', qty: 2, discount: '' },
        ]), 'Karim Store')

        expect(s.phase).toBe('sale')
        expect(s.customer).toEqual({ name: 'Karim Store', tier: '' })
        expect(s.lines[0]).toEqual({ name: 'Redmi A3', detail: 'RA3-1', colour: { name: 'নীল', swatch: '#2f5bd3' }, qty: 1, unit_price: 12500, discount: 500, amount: 12000, fresh: false })
        expect(s.lines[1].colour).toBeNull()
        expect(s.lines[1].amount).toBe(301)
        expect(s.lines[1].fresh).toBe(true)
        expect(s.totals).toEqual({ pieces: 3, gross: 12801, discount: 500, points: 0, payable: 12301 })
    })

    it('carries points spent, earned and the balance', () => {
        const s = cartState(counter([{ name: 'A', rate: '1000', qty: 1 }], { pointsTaka: 124, pointsInfo: { points: 1240, earn: 10, tier: 'Gold' } }))
        expect(s.totals.points).toBe(124)
        expect(s.totals.payable).toBe(876)
        expect(s.points).toEqual({ earn: 10, balance: 1240 })
        expect(s.customer.tier).toBe('Gold')
    })
})

describe('paidState and the page data', () => {
    it('turns the server summary into the paid screen', () => {
        const s = paidState({ bill_no: 'INV-0042', customer: '', pieces: 3, payable: '12301.0000', parts: [{ label: 'নগদ', amount: '13000' }], change: '699' })
        expect(s.phase).toBe('paid')
        expect(s.bill_no).toBe('INV-0042')
        expect(s.totals.payable).toBe(12301)
        expect(s.paid).toEqual({ parts: [{ label: 'নগদ', amount: 13000 }], change: 699 })
    })

    it('reads the JSON left on the page and ignores a broken one', () => {
        const doc = (text) => ({ getElementById: (id) => (id === 'pos-display-paid' && text !== null ? { textContent: text } : null) })
        expect(paidOnPage(doc('{"bill_no":"INV-1"}'))).toEqual({ bill_no: 'INV-1' })
        expect(paidOnPage(doc('not json'))).toBeNull()
        expect(paidOnPage(doc(null))).toBeNull()
    })
})

describe('emitCart', () => {
    it('sends abos:cart once per different state', () => {
        const got = []
        const win = { CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init.detail } }, dispatchEvent: (e) => got.push(e) }
        const last = { key: '' }
        const s = cartState(counter([{ name: 'A', rate: '10', qty: 1 }]))

        expect(emitCart(s, win, last)).toBe(true)
        expect(emitCart(s, win, last)).toBe(false)
        expect(emitCart({ ...s, phase: 'idle' }, win, last)).toBe(true)
        expect(got.map((e) => e.type)).toEqual(['abos:cart', 'abos:cart'])
        expect(got[0].detail).toEqual(s)
    })
})
