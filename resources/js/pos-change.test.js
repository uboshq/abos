import { describe, expect, it } from 'vitest'
import { cashChange, cashPartFor, doneWithChange, isCashPart } from './pos-change.js'

// ⭐ ফেরত দিন — বাক্সে নগদ জমা আর ফেরত, ভাগে পরিশোধে নগদের ভাগ; বিল শেষের পর্দা কেবল ফেরত থাকলে
describe('change due at the counter', () => {
    it('cash only: ৳1,000 handed for ৳700 gives ৳300 back', () => {
        expect(cashChange({ total: 700, paid: '1000', payments: [] })).toEqual({ part: 700, given: 1000, change: 300, split: false })
    })

    it('exact or short cash gives no change', () => {
        expect(cashChange({ total: 700, paid: '700', payments: [] }).change).toBe(0)
        expect(cashChange({ total: 700, paid: '500', payments: [] }).change).toBe(0)
        expect(cashChange({ total: 700, paid: '', payments: [] }).change).toBe(0)
    })

    it('counts in paisa, never 0.01 off', () => {
        expect(cashChange({ total: 0.3, paid: '0.5', payments: [] }).change).toBe(0.2)
        expect(cashChange({ total: 199.99, paid: '200', payments: [] }).change).toBe(0.01)
    })

    it('split: card ৳500 + cash part ৳200, customer hands ৳500 cash → ৳300 back', () => {
        const r = cashChange({ total: 700, paid: '1000', payments: [{ method_id: 7, amount: '500' }, { method_id: '', amount: '500' }] })
        expect(r).toEqual({ part: 200, given: 500, change: 300, split: true })
    })

    it('split with the exact cash part gives no change', () => {
        expect(cashChange({ total: 700, paid: '700', payments: [{ method_id: 7, amount: '500' }, { method_id: '', amount: '200' }] }).change).toBe(0)
    })

    it('card alone never makes change', () => {
        expect(cashChange({ total: 700, paid: '700', payments: [{ method_id: 7, amount: '700' }] }).change).toBe(0)
    })

    it('a part with no method is cash', () => {
        expect(isCashPart({ method_id: '' })).toBe(true)
        expect(isCashPart({ method_id: null })).toBe(true)
        expect(isCashPart({ method_id: 3 })).toBe(false)
    })

    it('the cash part takes what was handed, never less than needed', () => {
        expect(cashPartFor(200, '500')).toBe(500)
        expect(cashPartFor(200, '')).toBe(200)
        expect(cashPartFor(200, '100')).toBe(200)
    })

    it('the done screen shows only when there is change', () => {
        expect(doneWithChange({ bill_no: 'POS-1', change: '300.0000' })).toBe(true)
        expect(doneWithChange({ bill_no: 'POS-1', change: '0.0000' })).toBe(false)
        expect(doneWithChange(null)).toBe(false)
    })
})
