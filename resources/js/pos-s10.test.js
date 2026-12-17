// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ s10 — মেশিন-থাকা পদ্ধতিতে চার্জ ছাড়া, QR-থাকা পদ্ধতিতে রেফারেন্স ছাড়া F9 বিল জমা দেয় না, আগে s10-এর পর্দা খোলে

const counter = () => {
    document.body.innerHTML = '<form><input name="idempotency_key" value="1a2b3c4d-0000-4000-8000-000000000000"><button id="go" type="submit"></button></form>'
    const c = pos([], 0, [], true, [], false, {
        cardTerminals: [{ id: 7, name: 'EBL', method_id: '5' }],
        qrMethodIds: ['9'],
        texts: { s10Title: 'বিল :bill · :amount' },
    })
    c.lines = [{ id: 1 }]
    c.$nextTick = (fn) => fn()
    c.$refs = { checkout: document.getElementById('go') }
    c.money = (v) => Number(v).toFixed(2)

    return c
}

describe('s10 card machine and Bangla QR', () => {
    it('a card part on a method with a machine waits for the machine', () => {
        const c = counter()
        c.payments = [{ method_id: '5', amount: '1000.00', reference: '' }]
        expect(c.s10Needs(c.payments[0])).toBe('card')
        c.payments[0].card_charge_id = '12'
        expect(c.s10Needs(c.payments[0])).toBe('')
    })

    it('a QR method waits for the bank reference; other methods and zero parts never wait', () => {
        const c = counter()
        expect(c.s10Needs({ method_id: '9', amount: '50', reference: '' })).toBe('qr')
        expect(c.s10Needs({ method_id: '9', amount: '50', reference: 'BQR1' })).toBe('')
        expect(c.s10Needs({ method_id: '3', amount: '50', reference: '' })).toBe('')
        expect(c.s10Needs({ method_id: '5', amount: '0', reference: '' })).toBe('')
    })

    it('the bill number comes from the one-time key, the same on every press', () => {
        const c = counter()
        expect(c.s10BillNo).toBe('POS-1A2B3C4D')
        expect(c.s10BillNo).toBe('POS-1A2B3C4D')
    })

    it('openS10 picks the method\'s first machine and the card side', () => {
        const c = counter()
        c.payments = [{ method_id: '5', amount: '1000.00', reference: '' }]
        c.openS10(0)
        expect([c.s10.open, c.s10.side, c.s10.terminal]).toEqual([true, 'card', '7'])
        expect(c.s10Terminals.map((t) => t.name)).toEqual(['EBL'])
    })

    it('the real path: card button, then F9, opens s10 and does not send the bill (demo 18 Dec: method 17 + machine)', () => {
        document.body.innerHTML = '<form><input name="idempotency_key" value="1a2b3c4d-0000-4000-8000-000000000000"></form>'
        const methods = [{ id: 17, label: 'CARD', group: 'card', needs_reference: false }, { id: 18, label: 'BQR', group: 'bank', needs_reference: true }]
        const c = pos([], 0, [], true, methods, false, { cardTerminals: [{ id: 1, name: 'City Bank POS-1', method_id: '17' }], qrMethodIds: ['18'], texts: {} })
        let sent = 0
        globalThis.fetch = () => new Promise(() => {}) // ⓘ QR-এর ছবি আনা — এখানে নেটওয়ার্ক নেই
        c.lines = [{ id: 1 }]
        c.$nextTick = (fn) => fn()
        c.$refs = { checkout: { form: { requestSubmit: () => sent++ } } }
        Object.defineProperty(c, 'total', { get: () => 897.04 })
        c.chooseGroup('card')
        c.pay()
        expect([c.s10.open, c.s10.side, sent]).toEqual([true, 'card', 0])
        c.s10.open = false
        c.chooseGroup('bank')
        c.pay()
        expect([c.s10.open, c.s10.side, sent]).toEqual([true, 'qr', 0])
    })
})
