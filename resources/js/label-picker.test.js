import { describe, expect, it } from 'vitest'
import { groupMatches, groupTarget, labelPicker, matches, packRows, summaryText, tally, visible } from './label-picker.js'

describe('label picker', () => {
    it('finds by every word, in any order, ignoring case', () => {
        const row = 'awei y887 wireless orange · ab-1001 · 8901234567890 · awei · earphone'
        expect(matches(row, 'AWEI orange')).toBe(true)
        expect(matches(row, 'orange awei')).toBe(true)
        expect(matches(row, '89012345')).toBe(true)
        expect(matches(row, 'awei black')).toBe(false)
        expect(matches(row, '   ')).toBe(true)
    })

    it('a search hides rows but never unchecks them, and "only chosen" shows the chosen ones', () => {
        expect(visible({ find: 'cable', checked: true }, 'charger', false)).toBe(false)
        expect(visible({ find: 'cable', checked: false }, '', true)).toBe(false)
        expect(visible({ find: 'cable', checked: true }, '', true)).toBe(true)
    })

    it('counts the chosen rows even when the search hides them, per stock or at one number each', () => {
        const rows = [
            { checked: true, qty: '3' },
            { checked: true, qty: '0' },
            { checked: false, qty: '9' },
            { checked: true, qty: 'x' },
        ]
        expect(tally(rows, 'stock', 1)).toEqual({ products: 3, labels: 3 })
        expect(tally(rows, 'fixed', 2)).toEqual({ products: 3, labels: 6 })
        expect(tally(rows, 'fixed', -4)).toEqual({ products: 3, labels: 0 })
    })

    it('a group chip chooses the whole group, and empties it when all are already chosen', () => {
        const rows = [{ brand: '7', checked: true }, { brand: '7', checked: false }, { brand: '8', checked: false }]
        expect(groupTarget(rows, 'brand', '7')).toBe(true)
        expect(groupTarget(rows.map((r) => ({ ...r, checked: r.brand === '7' })), 'brand', '7')).toBe(false)
        expect(groupTarget(rows, 'brand', '99')).toBe(true)
    })

    it('on the IMEI and serial lists every chosen piece is one sticker, whatever the row says', () => {
        const rows = [{ checked: true, qty: '0' }, { checked: true, qty: '7' }, { checked: false, qty: '3' }]
        expect(tally(rows, 'piece', 9)).toEqual({ products: 2, labels: 2 })
    })

    it('the preview follows the code type: barcode or QR, on a sticker only', () => {
        const picker = labelPicker()
        let value = 'qr'
        picker.$root = { querySelector: () => ({ value }) }
        picker.sticker = true
        picker.codeChanged()
        expect([picker.qrSticker, picker.barcodeSticker]).toEqual([true, false])
        value = 'barcode'
        picker.codeChanged()
        expect([picker.qrSticker, picker.barcodeSticker]).toEqual([false, true])
        picker.sticker = false
        expect([picker.qrSticker, picker.barcodeSticker]).toEqual([false, false])
    })

    it('the brand and category menus find a name by any part, any case', () => {
        expect(groupMatches('samsung', 'SAM')).toBe(true)
        expect(groupMatches('samsung', 'apple')).toBe(false)
        expect(groupMatches('মোবাইল ফোন', 'ফোন')).toBe(true)
        expect(groupMatches('anything', '  ')).toBe(true)
    })

    it('the on-label menu counts shop, name, colour, price and the always-on bars', () => {
        const picker = labelPicker()
        picker.$root = { querySelector: () => ({ dataset: { count: 'লেবেলে: :n' } }) }
        // ⓘ রং শুরুতে চালু (মালিক, ২০ ডিসেম্বর ২০২৬)
        expect(picker.showColour).toBe(true)
        Object.assign(picker, { showShop: true, showName: true, showColour: false, showPrice: false })
        expect(picker.fieldsSummary).toBe('লেবেলে: 3')
        Object.assign(picker, { showColour: true })
        expect(picker.fieldsSummary).toBe('লেবেলে: 4')
        Object.assign(picker, { showShop: false, showName: false, showColour: false })
        expect(picker.fieldsSummary).toBe('লেবেলে: 1')
    })

    it('says how many products and labels', () => {
        expect(summaryText(':n টা পণ্য, :m টা লেবেল বাছা', 4, 37)).toBe('4 টা পণ্য, 37 টা লেবেল বাছা')
    })

    it('a folded group menu closes from outside or Esc, and a closed one stays closed', () => {
        const picker = labelPicker()
        picker.$el = { open: true }
        picker.closeMenu()
        expect(picker.$el.open).toBe(false)
        picker.closeMenu()
        expect(picker.$el.open).toBe(false)
    })
})

describe('packRows - the chosen rows travel in one field (the server takes 1,000 fields)', () => {
    const rows = [{ id: '7', checked: true, qty: '3' }, { id: '8', checked: false, qty: '5' }, { id: '9', checked: true, qty: '' }]

    it('sends only the chosen rows, each with its own count in stock mode', () => {
        expect(packRows(rows, true)).toBe('7:3,9:0')
    })

    it('sends ids alone when every product takes the same copies', () => {
        expect(packRows(rows, false)).toBe('7,9')
    })

    it('carries 3,000 rows in one string', () => {
        const many = Array.from({ length: 3000 }, (_, i) => ({ id: String(i + 1), checked: true, qty: '1' }))
        expect(packRows(many, true).split(',')).toHaveLength(3000)
    })
})
