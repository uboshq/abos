// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('./print-frame.js', () => ({ printInFrame: vi.fn() }))

const { pos } = await import('./pos.js')
const { printInFrame } = await import('./print-frame.js')

/*
 * ⭐ কাউন্টারের দ্রুত পথ — বিল fetch-এ যায়, পাতা আবার আসে না (লাইভ মাপ, ২২ ডিসেম্বর ২০২৬: পরিশোধ ২.৮ সে, তার ১.৫ সে alive + নতুন
 *   পাতা + ব্রাউজার)। এখানে দেখা: পরের ক্রেতার বিল সত্যিই নতুন পাতার মতো খালি, আর প্রতিটা উত্তরে ঠিক পথ —
 *   সফল / সার্ভার অন্য পাতায় পাঠাল / পৌঁছাল না / অচেনা উত্তর।
 */

const WALKIN = 6

function page () {
    document.body.innerHTML = `<form id="pos-billform" method="POST" action="/sales/pos?counter=1" data-submitted="1">
        <input type="hidden" name="_once" value="once-old">
        <input type="hidden" name="idempotency_key" value="key-old">
        <input name="paid" value="1000">
        <button type="submit" disabled aria-busy="true">Pay</button>
    </form>
    <input type="hidden" name="customer_id" form="pos-billform" value="1" data-pos-customer-input data-label="Rahim">
    <div role="status" class="pos-saved" data-pos-flash>old flash</div>`

    return document.getElementById('pos-billform')
}

function counter (extra = {}) {
    const custList = [{ id: 1, name: 'Rahim', due: '0', points: '0' }, { id: WALKIN, name: 'Walk-in', due: '0', points: '0' }]
    const c = pos([{ id: 9, name: 'Biscuit' }], WALKIN, [], true, [], false, { urls: { lastNo: '' }, texts: {}, custList, doctors: [{ id: 1, name: 'Dr A' }], ...extra })
    c.$nextTick = (fn) => fn()
    c.$refs = {}

    return { c, custList }
}

const answer = (over = {}) => ({
    ok: true, saved: 'INV-0011 — done', print_url: '/sales/print/invoice/11?paper=80mm', gift_slip_url: '',
    display_paid: { bill_no: 'INV-0011', change: '0.00', payable: '700' },
    last: { no: 'INV-0011', print: '/sales/print/invoice/11?paper=80mm', show: '/sales/invoices/11' },
    customer: { id: 1, due: '300.0000', points: '12' },
    once: 'once-new',
    ...over,
})

const jsonResponse = (body) => ({ ok: true, status: 200, type: 'basic', headers: { get: () => 'application/json' }, json: async () => body })

describe('a sale answered in the page — the next customer starts on a clean bill', () => {
    beforeEach(() => { vi.mocked(printInFrame).mockClear() })

    it('every bill field goes back to its start, the page and shift state stays', () => {
        const form = page()
        const { c, custList } = counter()
        c.lines = [{ id: 9, name: 'Biscuit', qty: 2, rate: '10' }]
        c.voided = [{ product_id: 9, qty: 1, reason: 'wrong' }]
        c.payments = [{ method_id: '17', amount: '500' }]
        c.pointsInput = '50'
        c.billDiscInput = '20'
        c.couponInput = 'SAVE10'
        c.wholesale = true
        c.docList.push({ id: 2, name: 'Dr B' })
        c.clock = '22/12/2026, 21:00'

        c.afterFastSale(form, answer())

        expect(c.lines).toEqual([])
        expect(c.voided).toEqual([])
        expect(c.payments).toEqual([])
        expect([c.pointsInput, c.billDiscInput, c.couponInput, c.wholesale]).toEqual(['', '', '', false])
        // ⓘ পাতার/শিফটের — যেমন ছিল
        expect(c.catalogue).toHaveLength(1)
        expect(c.docList.map((d) => d.name)).toEqual(['Dr A', 'Dr B'])
        expect(c.clock).toBe('22/12/2026, 21:00')
        // ⛔ গ্রাহকের লুকানো ঘর — reset() একে ফেরায় না; না ফেরালে পরের বিল আগের গ্রাহকের নামে যেত
        expect(document.querySelector('[data-pos-customer-input]').value).toBe(String(WALKIN))
        // ⭐ বিলের গ্রাহকের নতুন বাকি আর পয়েন্ট — পরের বার তাকে বাছলে পুরনো সংখ্যা নয়
        expect(custList[0]).toMatchObject({ due: '300.0000', points: '12' })
    })

    it('a new bill key and a new _once, and the one-submit mark is gone', () => {
        const form = page()
        const { c } = counter()

        c.afterFastSale(form, answer())

        expect(form.querySelector('[name=idempotency_key]').value).not.toBe('key-old')
        expect(form.querySelector('[name=_once]').value).toBe('once-new')
        expect(form.dataset.submitted).toBeUndefined()
        expect(form.querySelector('button').disabled).toBe(false)
        expect(form.querySelector('button').hasAttribute('aria-busy')).toBe(false)
    })

    it('prints in the page, F10/F12 move to this bill, the old flash goes and the new note shows', () => {
        const form = page()
        const { c } = counter()

        c.afterFastSale(form, answer())

        expect(printInFrame).toHaveBeenCalledWith('/sales/print/invoice/11?paper=80mm')
        expect(c.lastBillNo).toBe('INV-0011')
        vi.mocked(printInFrame).mockClear()
        c.printLast()
        expect(printInFrame).toHaveBeenCalledWith('/sales/print/invoice/11?paper=80mm')
        expect(document.querySelector('[data-pos-flash]')).toBeNull()
        expect(c.saleText).toBe('INV-0011 — done')
    })

    it('change to give back opens the big screen; no change leaves it closed, even after a bill that had change', () => {
        const { c } = counter()
        c.afterFastSale(page(), answer({ display_paid: { bill_no: 'INV-0011', change: '300.00', payable: '700' } }))
        expect(c.done).toMatchObject({ change: '300.00' })

        c.afterFastSale(page(), answer({ display_paid: { bill_no: 'INV-0012', change: '0.00', payable: '700' } }))
        expect(c.done).toBeNull()
    })
})

describe('the answer decides the way', () => {
    it('a sale (JSON ok) stays in the page', async () => {
        const form = page()
        const { c } = counter()
        c.afterFastSale = vi.fn()
        c.sendFastTiming = vi.fn()
        globalThis.fetch = vi.fn(async () => jsonResponse(answer()))

        await c.sendBill(form, Date.now())

        expect(c.afterFastSale).toHaveBeenCalledOnce()
        const [, init] = vi.mocked(globalThis.fetch).mock.calls[0]
        expect(init.headers['X-Counter-Fast']).toBe('1')
        expect(init.redirect).toBe('manual')
    })

    it('the server sent another page (errors, a signature wait, already saved) — that page opens, as before', async () => {
        const { c } = counter()
        c.goTo = vi.fn()
        c.afterFastSale = vi.fn()
        globalThis.fetch = vi.fn(async () => ({ ok: false, status: 0, type: 'opaqueredirect', headers: { get: () => '' } }))

        await c.sendBill(page(), Date.now())

        expect(c.goTo).toHaveBeenCalledOnce()
        expect(c.afterFastSale).not.toHaveBeenCalled()
    })

    it('the bill did not get there — it is kept offline with the same key', async () => {
        const form = page()
        const { c } = counter()
        c.keepOffline = vi.fn()
        globalThis.fetch = vi.fn(async () => { throw new TypeError('Failed to fetch') })

        await c.sendBill(form, Date.now())

        expect(c.keepOffline).toHaveBeenCalledWith(form)
        expect(form.querySelector('[name=idempotency_key]').value).toBe('key-old')
        expect(form.dataset.submitted).toBeUndefined()
    })

    it('an answer it does not know (419, 500) goes the old full way with the same key', async () => {
        const form = page()
        const { c } = counter()
        c.submitOldWay = vi.fn()
        c.afterFastSale = vi.fn()
        globalThis.fetch = vi.fn(async () => ({ ok: false, status: 500, type: 'basic', headers: { get: () => 'text/html' } }))

        await c.sendBill(form, Date.now())

        expect(c.submitOldWay).toHaveBeenCalledWith(form)
        expect(c.afterFastSale).not.toHaveBeenCalled()
        expect(form.querySelector('[name=idempotency_key]').value).toBe('key-old')
    })
})

describe('when the fast way is not taken', () => {
    it('a resumed draft, a swap or buy-back, or a browser without fetch takes the old full way', () => {
        page()
        expect(counter().c.fastAllowed()).toBe(true)

        const resumed = pos([], WALKIN, [{ id: 9, name: 'Biscuit', qty: 1, rate: '10' }], true, [], false, { urls: {}, texts: {} })
        expect(resumed.fastAllowed()).toBe(false)

        const swap = counter().c
        swap.mode = 'swap'
        expect(swap.fastAllowed()).toBe(false)

        const saved = globalThis.fetch
        globalThis.fetch = undefined
        expect(counter().c.fastAllowed()).toBe(false)
        globalThis.fetch = saved
    })
})

describe('picking from the product popup puts the cursor back in the search box', () => {
    it('finds the box itself when Alpine has no search ref (the row clicked is already gone)', () => {
        page()
        document.body.insertAdjacentHTML('beforeend', '<input type="search" x-ref="search">')
        const { c } = counter()
        c.popOpen = true
        c.pickFromPop({ id: 9, name: 'Biscuit', rate: '10' })
        expect(c.popOpen).toBe(false)
        expect(c.lines.length).toBe(1)
        expect(document.activeElement).toBe(document.querySelector('input[x-ref="search"]'))
    })
})
