/*
 * দর এই গ্রাহকের — পণ্য আগে না গ্রাহক আগে, দুই ক্রমেই ([[salesLineEditor()]], ৩০ ডিসেম্বর ২০২৬)।
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { salesLineEditor } from './documents.js'

const BOOK = { 7: { 3: { rate: '100' }, 4: { rate: '40' } }, 9: { 3: { rate: '90' }, 5: { rate: '0.0000' } } }

const paper = (rows, customer = '', pricesUrl = '/quote') => {
    const select = { value: customer }
    const e = salesLineEditor({ rows, packs: {}, pricesUrl })
    e.$root = { closest: () => ({ elements: { customer_id: select } }) }

    return { e, pick: (id) => { select.value = id; return e.customerPicked({ target: select }) }, select }
}

const row = (extra = {}) => ({ product_id: '3', qty: '1', rate: '', ...extra })

describe('সারির দর গ্রাহকের সাথে চলে', () => {
    beforeEach(() => {
        vi.stubGlobal('fetch', vi.fn(async (url) => ({ ok: true, json: async () => ({ prices: BOOK[url.split('customer=')[1]] ?? {} }) })))
    })
    afterEach(() => vi.unstubAllGlobals())

    it('পণ্য আগে, গ্রাহক পরে — খালি দর ভরে', async () => {
        const { e, pick } = paper([row()])
        await e.productChosen(e.rows[0])
        expect(e.rows[0].rate).toBe('')
        await pick('7')
        expect(e.rows[0].rate).toBe('100')
    })

    it('⛔ গ্রাহক বদলালে আগের গ্রাহকের দর থাকে না; তালিকায় না থাকলে খালি', async () => {
        const { e, pick } = paper([row(), row({ product_id: '4' })])
        await pick('7')
        expect(e.rows.map((r) => r.rate)).toEqual(['100', '40'])
        await pick('9')
        expect(e.rows.map((r) => r.rate)).toEqual(['90', ''])
    })

    it('⛔ হাতে লেখা দর কেউ ছোঁয় না — গ্রাহক বা পণ্য বদলালেও', async () => {
        const { e, pick } = paper([row({ rate: '77' })])
        await pick('7')
        await pick('9')
        expect(e.rows[0].rate).toBe('77')
        e.rows[0].product_id = '4'
        await e.productChosen(e.rows[0])
        expect(e.rows[0].rate).toBe('77')
    })

    it('পণ্য বদলালে আগের পণ্যের বসানো দর নতুন পণ্যে থাকে না', async () => {
        const { e } = paper([row()], '7')
        await e.productChosen(e.rows[0])
        e.rows[0].product_id = '4'
        await e.productChosen(e.rows[0])
        expect(e.rows[0].rate).toBe('40')
    })

    it('উত্তর আসার আগে গ্রাহক বদলালে পুরনো উত্তর বসে না', async () => {
        const { e, select } = paper([row()], '7')
        const waiting = e.productChosen(e.rows[0])
        select.value = '9'
        await waiting
        expect(e.rows[0].rate).toBe('')
    })

    it('⛔ দাম বসানো হয়নি এমন পণ্যে শূন্য দর বসে না', async () => {
        const { e } = paper([row({ product_id: '5' })], '9')
        await e.productChosen(e.rows[0])
        expect(e.rows[0].rate).toBe('')
    })

    it('অন্য ঘর বদলালে, বা দরের ঠিকানা না থাকলে কিছুই না', async () => {
        const { e } = paper([row()], '7')
        await e.customerPicked({ target: { value: '7' } })
        expect(e.rows[0].rate).toBe('')
        const plain = paper([row()], '', '')
        await plain.pick('7')
        expect(plain.e.rows[0].rate).toBe('')
        expect(fetch).not.toHaveBeenCalled()
    })
})
