// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ ফেরত দিন — কাউন্টারের হিসাব: নগদে বেশি দিলে বাক্সে ফেরত; ভাগে পরিশোধে নগদের ভাগে যা দিলেন, "যা দিলেন" = ভাগের যোগ;
//   বিল শেষের পর্দা Esc-এ বন্ধ

const counter = () => {
    document.body.innerHTML = '<form id="pos-billform"></form><select name="customer_id"><option value="5">A</option></select>'
    const methods = [{ id: 7, label: 'Card', group: 'card' }]
    const c = pos([], 0, [], true, methods, false, { urls: {}, texts: { cashPart: 'cash part :amount' } })
    c.$nextTick = (fn) => fn()
    c.$refs = {}
    c.offerWorth = () => 0
    c.couponWorth = () => 0
    c.lines = [{ id: 1, qty: 1, rate: '700', discount: '' }]

    return c
}

describe('change due on the counter', () => {
    it('cash ৳1,000 for a ৳700 bill shows ৳300 to give back', () => {
        const c = counter()
        expect(c.total).toBe(700)
        c.openTender('cash')
        c.tp.amount = '1000'
        c.tpApply()
        expect(c.paid).toBe('1000.00')
        expect(c.cashGiven).toBe(1000)
        expect(c.changeDue).toBe(300)
        expect(c.cashPartText).toBe('')
    })

    it('card ৳500 + cash ৳500 handed for the ৳200 rest: ৳300 back, paid is the sum of the parts', () => {
        const c = counter()
        c.openTender('card')
        c.tp.amount = '500'
        expect(c.tpRest).toBe(200)
        c.tp.cash = '500'
        expect(c.tpCashChange).toBe(300)
        c.tpApply()
        expect(c.payments.map((p) => p.amount)).toEqual(['500.00', '500.00'])
        expect(c.paid).toBe('1000.00')
        expect(c.changeDue).toBe(300)
        expect(c.cashPartText).toContain('200')
    })

    it('card with the exact cash rest gives no change', () => {
        const c = counter()
        c.openTender('card')
        c.tp.amount = '500'
        c.tpApply()
        expect(c.paid).toBe('700.00')
        expect(c.changeDue).toBe(0)
    })

    it('the done screen closes on Esc', () => {
        const c = counter()
        c.done = { bill_no: 'POS-0042', change: '300.0000' }
        expect(c.doneBill).toBe('POS-0042')
        expect(c.doneChange).toContain('300')
        c.escape()
        expect(c.done).toBe(null)
    })
})
