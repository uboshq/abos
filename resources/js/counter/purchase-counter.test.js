/**
 * ⭐ রিটেইল ক্রয় কাউন্টার v2 — পর্দার আগাম যাচাই, রং আর অঙ্ক ([[purchase-counter.js]], 12 Dec 2026; নমুনা পর্দা 2, 2খ)।
 */
import { describe, expect, it } from 'vitest'
import purchaseCounter, { imeiOk, pageOf, parsePieces } from './purchase-counter.js'

const IMEI = ['490154203237518', '356938035643809', '352099001761481']

const make = () => {
    const c = purchaseCounter({
        catalogue: [
            { id: 1, name: 'Redmi Note 14', name_en: 'Redmi Note 14', name_bn: '', code: 'P1', last_rate: 100, sales_price: 150, unit_id: '1' },
            { id: 2, name: 'Redmi Note 14 · নীল', name_en: 'Redmi Note 14 · নীল', name_bn: '', code: 'P1-1', unit_id: '1' },
            { id: 3, name: 'Redmi Note 14 · কালো', name_en: 'Redmi Note 14 · কালো', name_bn: '', code: 'P1-2', unit_id: '1' },
            { id: 4, name: 'Cable', name_en: 'Cable', name_bn: '', code: 'C1', last_rate: 3, sales_price: 4, unit_id: '1' },
        ],
        extras: {
            1: { barcode: '', track: true, of: null },
            2: { barcode: '6941812700011', track: true, of: 1, label: 'নীল', swatch: '#2f5bd3' },
            3: { barcode: '6941812700028', track: true, of: 1, label: 'কালো', swatch: '#1f2430' },
            4: { barcode: '0194644031107', track: false, of: null },
        },
        packs: { 10194644031107: { product_id: 4, unit_id: 1, factor: '50.0000' } },
        urls: { piece: '/x', piecesFile: '/xf', csrf: 't' }, texts: new Proxy({}, { get: (_, k) => String(k) }), needsSignature: true, draftKey: 'k', defaults: {},
    })
    c.$refs = {}
    return c
}

const scan = (c, code) => {
    c.term = code
    c.enter()
}

describe('purchase counter v2', () => {
    it('checks the IMEI check digit (GSMA Luhn)', () => {
        expect(imeiOk('490154203237518')).toBe(true)
        expect(imeiOk('490154203237519')).toBe(false)
        expect(imeiOk('49015420323751')).toBe(false)
    })

    it('reads a supplier file, a pasted list and a carton QR', () => {
        expect(parsePieces('IMEI 1,IMEI 2,Colour\n490154203237518,356938035643809,Blue\n352099001761481;;নীল')).toEqual([
            { no: '490154203237518', no2: '356938035643809', colour: 'Blue' },
            { no: '352099001761481', no2: '', colour: 'নীল' },
        ])
        expect(parsePieces('490154203237518 356938035643809 352099001761481')).toHaveLength(3)
    })

    it('pages 2000 pieces fifty at a time', () => {
        const rows = Array.from({ length: 2000 }, (_, i) => i)
        const p = pageOf(rows, 40)
        expect(p.pages).toBe(40)
        expect(p.rows[0]).toBe(1950)
        expect(pageOf(rows, 99).page).toBe(40)
    })

    it('puts one row per model, the box barcode picks the colour, a carton adds its pieces', () => {
        const c = make()
        scan(c, '6941812700011')
        scan(c, '6941812700011')
        scan(c, '6941812700028')
        expect(c.lines).toHaveLength(1)
        expect(c.lines[0].colours.map((x) => [x.label, x.qty])).toEqual([['নীল', '2'], ['কালো', '1']])
        expect(c.qty(c.lines[0])).toBe(3)

        scan(c, '10194644031107')
        expect(c.lines).toHaveLength(2)
        expect(c.qty(c.lines[1])).toBe(50)

        // ⓘ মডেল নিজে স্ক্যান, অথচ রং আছে — রং বাছতে বলে, সংখ্যা বাড়ে না
        scan(c, 'P1')
        expect(c.miss).toBe('pickColour')
        expect(c.qty(c.lines[0])).toBe(3)
    })

    it('sends one bill line per colour and every piece with its own colour; moving a piece moves its line', () => {
        const c = make()
        scan(c, '6941812700011')
        scan(c, '6941812700028')
        const line = c.lines[0]
        line.rate = '19800.50'
        line.pieces.push({ no: IMEI[0], no2: '', colourId: '2', state: 'ok', msg: '' })
        line.pieces.push({ no: IMEI[1], no2: '', colourId: '3', state: 'ok', msg: '' })

        expect(c.postLines.map((x) => [x.c.id, x.c.qty, x.pieces.map((p) => p.no)])).toEqual([
            ['2', '1', [IMEI[0]]], ['3', '1', [IMEI[1]]],
        ])
        expect(c.goods).toBe(3960100)

        c.setPieceColour(line, line.pieces[1], '2')
        expect(c.postLines.map((x) => [x.c.id, x.c.qty, x.pieces.map((p) => p.no)])).toEqual([['2', '2', [IMEI[0], IMEI[1]]]])
        expect(c.qty(line)).toBe(2)
    })

    it('marks a price change and blocks confirm until every piece of every colour is in', () => {
        const c = make()
        scan(c, '6941812700011')
        const line = c.lines[0]
        line.sales = '160'
        expect(c.priceChanged(line)).toBe(true)
        c.supplierId = '1'
        c.supplierBillNo = 'X'
        expect(c.ready).toBe(false)
        line.pieces.push({ no: IMEI[2], no2: '', colourId: '2', state: 'ok', msg: '' })
        expect(c.ready).toBe(true)
        c.discount = '50.50'
        expect(c.payable).toBe(10000 - 5050)
    })
})

describe('supplier Excel file (12 Dec 2026, [[SupplierPieceFile]])', () => {
    const fake = (status, body) => async (url, opts) => {
        fake.last = { url, opts }
        return { ok: status < 300, status, json: async () => body }
    }

    it('sends an .xlsx to the server and adds the pieces it returns', async () => {
        const c = make()
        const added = []
        c.bulk = (line, rows) => added.push(...rows)
        c.im = { note: '' }
        const pieces = [{ no: IMEI[0], no2: '', colour: 'নীল' }]
        globalThis.fetch = fake(200, { pieces, skipped: 1, note: 'read 1' })

        await c.excelIn({ key: 'L1' }, new Blob(['x']))

        expect(fake.last.url).toBe('/xf')
        expect(fake.last.opts.body).toBeInstanceOf(FormData)
        expect(fake.last.opts.headers['X-CSRF-TOKEN']).toBe('t')
        expect(added).toEqual(pieces)
        expect(c.im.note).toBe('read 1')
    })

    it('shows the server reason and adds nothing when the file is turned back', async () => {
        const c = make()
        let called = false
        c.bulk = () => { called = true }
        c.im = { note: '' }
        globalThis.fetch = fake(422, { errors: { file: ['no IMEI column'] } })

        await c.excelIn({ key: 'L1' }, new Blob(['x']))

        expect(called).toBe(false)
        expect(c.im.note).toBe('no IMEI column')
    })

    it('routes .xlsx to the server and keeps CSV in the page', async () => {
        const c = make()
        const seen = []
        c.excelIn = async () => seen.push('xlsx')
        c.bulk = (line, rows) => seen.push('csv:' + rows.length)
        c.im = { note: '', key: 'L1' }
        Object.defineProperty(c, 'imLine', { get: () => ({ key: 'L1' }) })
        const file = (name, text) => ({ target: { files: [{ name, text: async () => text }], value: name } })

        await c.fileIn(file('list.XLSX', ''))
        await c.fileIn(file('list.csv', IMEI.join('\n')))
        await c.fileIn(file('list.pdf', ''))

        expect(seen).toEqual(['xlsx', 'csv:3'])
        expect(c.im.note).toBe('csvOnly')
    })
})
