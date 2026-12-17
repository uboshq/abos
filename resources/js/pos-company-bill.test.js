// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ কোম্পানির বিলের অংশ — কার্ট বদলালেও কোম্পানির ভাগ বাছা অঙ্কেই থাকে, বাড়তিটা ক্রেতার নগদে (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)

describe('company bill, part share', () => {
    it('F9 recomputes the cash from the current total, so a grown cart is not billed to the company', () => {
        document.body.innerHTML = '<form id="pos-billform"><input name="customer_id" value=""></form>'
        const c = pos([], 9, [], true, [], false, { features: { company_bill: true }, custList: [{ id: 5, name: 'Acme Ltd', corp: true }], texts: {} })
        let total = 1000
        let sent = 0
        Object.defineProperty(c, 'total', { get: () => total })
        c.$nextTick = (fn) => fn()
        c.$refs = { checkout: { form: { requestSubmit: () => sent++ } } }
        c.setCustomer = () => {}
        c.lines = [{ id: 1, qty: 1, rate: '1000' }]

        c.cb.id = '5'
        c.cb.name = 'Rahim'
        c.cbPart()
        c.cb.share = '300'
        c.applyCompanyBill()
        expect([c.cb.on, c.paid]).toEqual([true, '700.00'])

        total = 1500 // ⓘ ভাগ বাছার পরে আরেকটা মাল
        c.pay()
        expect([c.paid, sent]).toEqual(['1200.00', 1])
    })
})
