/**
 * ⭐ রিটেইল ক্রয় কাউন্টার — পর্দার আগাম যাচাই আর অঙ্ক ([[purchase-counter.js]], 12 Dec 2026)।
 */
import { describe, expect, it } from 'vitest'
import purchaseCounter, { imeiOk } from './purchase-counter.js'

const make = () => {
    const c = purchaseCounter({
        catalogue: [{ id: 1, name: 'Phone', name_en: 'Phone', name_bn: '', code: 'P1', last_rate: 100, sales_price: 150, unit_id: '1' }],
        extras: { 1: { barcode: '8901234567012', track: true } },
        urls: { piece: '/x', csrf: 't' }, texts: new Proxy({}, { get: (_, k) => String(k) }), needsSignature: true, draftKey: 'k', defaults: {},
    })
    c.$refs = {}
    return c
}

describe('purchase counter', () => {
    it('checks the IMEI check digit (GSMA Luhn)', () => {
        expect(imeiOk('490154203237518')).toBe(true)
        expect(imeiOk('490154203237519')).toBe(false)
        expect(imeiOk('49015420323751')).toBe(false)
    })

    it('adds a product by its barcode and counts totals in paisa', () => {
        const c = make()
        c.term = '8901234567012'
        c.enter()
        expect(c.lines).toHaveLength(1)
        c.lines[0].qty = '3'
        c.lines[0].rate = '19800.50'
        expect(c.goods).toBe(5940150)
        c.discount = '150.50'
        expect(c.payable).toBe(5925100)
    })

    it('marks a price change and blocks confirm until every piece is scanned', () => {
        const c = make()
        c.add({ id: 1, name: 'Phone', code: 'P1', last_rate: 100, sales_price: 150, unit_id: '1' })
        c.lines[0].sales = '160'
        expect(c.priceChanged(c.lines[0])).toBe(true)
        c.supplierId = '1'
        c.supplierBillNo = 'X'
        expect(c.ready).toBe(false)
        c.lines[0].pieces.push({ no: '490154203237518', state: 'ok', msg: '' })
        expect(c.ready).toBe(true)
    })
})
