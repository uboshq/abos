// ⭐ দাম বদলের পাতার হিসাব — নমুনা `দাম-বদল-নমুনা.html` (12 Dec 2026; [[price-change.js]])
import { describe, expect, it } from 'vitest'
import priceChange, { readPrice, roundPrice, shifted } from './price-change.js'

const texts = { shown: ':shown / :all', picked: ':n picked', nProducts: ':n products', clearConfirm: 'clear?' }
const products = [
    { id: 1, code: 'A1', barcode: '111', name: 'Alpha phone', category: 'Phone', brand: 'Xiaomi', cost: '20000', price: '22000' },
    { id: 2, code: 'B2', barcode: '222', name: 'Beta cover', category: 'Cover', brand: 'Generic', cost: null, price: '450' },
]

function page() {
    return priceChange({ products, max: 2, draftKey: 'test.pch', texts })
}

describe('readPrice', () => {
    it('reads commas, spaces and the taka sign', () => {
        expect(readPrice('24,999')).toBe(24999)
        expect(readPrice('৳ 1,450')).toBe(1450)
        expect(readPrice('12.5')).toBe(12.5)
    })
    it('turns down empty, zero, negative and too many decimals', () => {
        expect(readPrice('')).toBeNull()
        expect(readPrice('0')).toBeNull()
        expect(readPrice('-5')).toBeNull()
        expect(readPrice('1.23456')).toBeNull()
        expect(readPrice('abc')).toBeNull()
    })
})

describe('roundPrice and shifted', () => {
    it('rounds to 1, to 10 and to a 9 ending', () => {
        expect(roundPrice(1234.4, '1')).toBe(1234)
        expect(roundPrice(1234, '10')).toBe(1230)
        expect(roundPrice(1234, '9')).toBe(1239)
        expect(roundPrice(3, '9')).toBe(9)
    })
    it('raises or lowers by percent or taka, never below 1', () => {
        expect(shifted(1000, { up: true, pct: true, by: 5, round: '1' })).toBe(1050)
        expect(shifted(1000, { up: false, pct: false, by: 200, round: '10' })).toBe(800)
        expect(shifted(10, { up: false, pct: false, by: 50, round: '1' })).toBe(1)
    })
})

describe('the page', () => {
    it('applies the together-change to the picked rows only', () => {
        const p = page()
        p.toggle(p.rows[0])
        p.applyPicked()
        expect(p.rows[0].nw).toBe('23100')
        expect(p.rows[1].nw).toBe('450')
        expect(p.changed.length).toBe(1)
        expect(p.upCount).toBe(1)
        expect(p.deltaText(p.rows[0])).toBe('+৳1,100 · +5.0%')
    })
    it('flags below cost and blocks a bad price', () => {
        const p = page()
        p.rows[0].nw = '19000'
        expect(p.lossCount).toBe(1)
        expect(p.marginClass(p.rows[0])).toBe('dl down')
        p.rows[1].nw = 'abc'
        expect(p.cannotSend).toBe(true)
        expect(p.npClass(p.rows[1])).toBe('np num bad')
    })
    it('names the hidden fields for the form and sends the read price', () => {
        const p = page()
        p.rows[1].nw = '1,000'
        expect(p.field(0, 'new_price')).toBe('lines[0][new_price]')
        expect(p.sendValue(p.rows[1])).toBe('1000')
    })
    it('filters by search, category and brand', () => {
        const p = page()
        p.q = 'beta'
        expect(p.visible.map((r) => r.id)).toEqual([2])
        p.q = ''
        p.cat = 'Phone'
        expect(p.visible.map((r) => r.id)).toEqual([1])
        expect(p.shownText()).toBe('1 / 2')
    })
    it('stops a paper without a reason', () => {
        const p = page()
        p.rows[0].nw = '23000'
        let stopped = false
        p.$refs = {}
        p.submit({ preventDefault: () => { stopped = true } })
        expect(stopped).toBe(true)
        expect(p.reasonBad).toBe(true)
    })
})
