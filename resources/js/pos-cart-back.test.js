// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { CART_BACK, pos, saveCartBack, takeCartBack } from './pos.js'

// ⭐ সার্ভার বিল ফেরালে কার্ট ফেরে — একই ট্যাব, একই বিলের চাবি, একবারই (Abos CO, ১৮ ডিসেম্বর ২০২৬)

const KEY = '1a2b3c4d-0000-4000-8000-000000000000'

const store = () => {
    const m = new Map()

    return { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k), m }
}

const counter = (cartBack = '') => {
    document.body.innerHTML = '<form id="pos-billform"><input name="idempotency_key" value="' + KEY + '"></form>'
    const methods = [{ id: 17, label: 'CARD', group: 'card', needs_reference: false }]
    const c = pos([], 0, [], true, methods, false, { cardTerminals: [{ id: 1, name: 'City Bank POS-1', method_id: '17' }], texts: {}, cartBack })
    c.$nextTick = (fn) => fn()

    return c
}

const phoneLine = () => ({ id: 5, name: 'Phone', rate: '25000', qty: 1, discount: '', serial: true, warranty: '12',
    serials: [{ id: 91, number: '356789012345678', imei2: '356789012345686' }] })

describe('the cart comes back when the server sends the bill back', () => {
    it('the same key gets the cart once; a second look finds nothing', () => {
        const s = store()
        saveCartBack({ mode: 'sale', lines: [phoneLine()], payments: [] }, KEY, s, 1000)
        expect(takeCartBack(KEY, s, 2000).lines[0].serials[0].number).toBe('356789012345678')
        expect(takeCartBack(KEY, s, 2000)).toBeNull()
    })

    it('another bill\'s key, an old picture or no key brings nothing back, and the picture is gone', () => {
        const s = store()
        saveCartBack({ mode: 'sale', lines: [phoneLine()] }, KEY, s, 1000)
        expect(takeCartBack('other-key', s, 2000)).toBeNull()
        expect(s.m.has(CART_BACK)).toBe(false)

        saveCartBack({ mode: 'sale', lines: [phoneLine()] }, KEY, s, 1000)
        expect(takeCartBack(KEY, s, 1000 + 31 * 60 * 1000)).toBeNull()

        saveCartBack({ mode: 'sale', lines: [phoneLine()] }, KEY, s, 1000)
        expect(takeCartBack('', s, 2000)).toBeNull()
        expect(s.m.has(CART_BACK)).toBe(false)
    })

    it('a buy-back keeps no picture — it is sent its own way', () => {
        const s = store()
        saveCartBack({ mode: 'buy', lines: [] }, KEY, s)
        expect(s.m.has(CART_BACK)).toBe(false)
    })

    it('F9 keeps the picture; the page that comes back with the same key has the lines, pieces, offers and payment parts again', () => {
        const before = counter()
        let sent = 0
        before.$refs = { checkout: { form: { requestSubmit: () => sent++ } } }
        Object.defineProperty(before, 'total', { get: () => 25000 })
        before.lines = [phoneLine()]
        before.chosen = { 5: 'offer-3' }
        before.chooseGroup('card')
        before.payments[0].card_charge_id = 'c-77'
        before.pay()
        expect(sent).toBe(1)

        const after = counter(KEY)
        expect(after.restoreCart(globalThis.sessionStorage)).toBe(true)
        expect(after.lines).toEqual([phoneLine()])
        expect(after.chosen).toEqual({ 5: 'offer-3' })
        expect(after.payments).toEqual([{ method_id: '17', amount: '25000.00', reference: '', card_charge_id: 'c-77' }])
        expect([after.tender, after.tenderGroup, after.splitting, after.cartBackNote]).toEqual(['17', 'card', true, true])
        expect(globalThis.sessionStorage.getItem(CART_BACK)).toBeNull()
    })

    it('a page without an error (sale done, or a fresh counter) brings nothing back and drops the picture', () => {
        const s = store()
        saveCartBack({ mode: 'sale', lines: [phoneLine()] }, KEY, s)
        const c = counter('')
        expect(c.restoreCart(s)).toBe(false)
        expect(c.lines).toEqual([])
        expect(c.cartBackNote).toBe(false)
        expect(s.m.has(CART_BACK)).toBe(false)
    })
})
