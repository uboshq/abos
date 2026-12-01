import { describe, expect, it } from 'vitest'
import siEntry, { cartonText, lineAmount, pieces } from './entry.js'

/** নমুনা v2 (মালিক "ok", ১ ডিসেম্বর ২০২৬) — হাতে মেলানো সংখ্যা */
describe('siEntry — carton + piece and the money', () => {
    it('turns cartons and pieces into pieces and back', () => {
        expect(pieces(10, 0, 24)).toBe(240)
        expect(pieces(0, 12, 24)).toBe(12)
        expect(cartonText(228, 24)).toBe('9 কা 12 পি')
        expect(cartonText(456, 48)).toBe('9 কা 24 পি')
        expect(cartonText(7, 1)).toBe('7')
    })

    it('gives the sample line amount: (240 − 12) × 45 = 10,260; free goods cost nothing', () => {
        expect(lineAmount({ ctn: 10, pcs: 0, rctn: 0, rpcs: 12, fctn: 0, fpcs: 12, carton: 24, rate: '45' })).toBe(10260)
    })

    it('adds the four sample lines to 46,500 and refuses a return above what went', () => {
        const c = siEntry()
        c.mode = 'product'
        c.discount = ''
        c.rows = [
            { carton: 24, rate: '45', ctn: 10, pcs: 0, rctn: 0, rpcs: 12, fctn: 0, fpcs: 12 },
            { carton: 12, rate: '160', ctn: 8, pcs: 0, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0 },
            { carton: 48, rate: '30', ctn: 10, pcs: 0, rctn: 0, rpcs: 24, fctn: 0, fpcs: 0 },
            { carton: 36, rate: '20', ctn: 10, pcs: 0, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0 },
        ]
        expect(c.sums).toEqual({ gross: 47760, ret: 1260, discount: 0, net: 46500 })
        expect(c.netWrong()).toBe(false)

        c.rows[0].rctn = 11
        expect(c.rowWrong(c.rows[0])).toBe(true)
        expect(c.netWrong()).toBe(true)
    })

    it('delivery (sample v3 screen 7): 120 sent, 118 reached × 45 = 5,310; bill 9,240, net 9,150', () => {
        const c = siEntry()
        c.kind = 'delivery'
        c.mode = 'product'
        c.discount = ''
        c.rows = [
            { carton: 24, rate: '45', ctn: 5, pcs: 0, ectn: 4, epcs: 22, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0, reason: '' },
            { carton: 12, rate: '160', ctn: 2, pcs: 0, ectn: 2, epcs: 0, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0, reason: '' },
        ]
        expect(lineAmount(c.rows[0], 'delivery')).toBe(5310)
        expect(c.sums).toEqual({ gross: 9240, ret: 90, discount: 0, net: 9150 })
        expect(c.shortText(c.rows[0])).toBe('2 পি')

        c.rows[0].ectn = 6
        expect(c.rowWrong(c.rows[0])).toBe(true)
    })

    it('return (sample v3 screen 8): 12 × 45 + 24 × 30 = 1,260, and a line without a reason is wrong', () => {
        const c = siEntry()
        c.kind = 'return'
        c.mode = 'product'
        c.discount = ''
        c.rows = [
            { carton: 24, rate: '45', ctn: 0, pcs: 12, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0, ectn: 0, epcs: 0, reason: 'expired' },
            { carton: 48, rate: '30', ctn: 0, pcs: 24, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0, ectn: 0, epcs: 0, reason: '' },
        ]
        expect(c.sums.net).toBe(1260)
        expect(c.rowWrong(c.rows[1])).toBe(true)
        expect(c.netWrong()).toBe(true)
    })

    it('value way: 1,19,040 − 0 − 2,380.80 = 1,16,659.20, and a closed way cannot be picked', () => {
        const c = siEntry()
        c.modes = ['product']
        c.mode = 'product'
        c.pickValue()
        expect(c.mode).toBe('product')

        c.modes = ['product', 'value']
        c.pickValue()
        c.gross = '119040'
        c.ret = '0'
        c.discount = '2380.80'
        expect(c.sums.net).toBe(116659.2)
    })
})
