// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { productPricing, productTracking } from './forms.js'

describe('product page — wholesale price and number kind (owner, 19 Dec 2026)', () => {
    it('wholesale markup and margin work off the same cost as the sale price', () => {
        const p = productPricing({ cost: '100', sale: '150', wsale: '120' })
        p.init()
        expect(p.markup).toBe('50.00')
        expect(p.wmarkup).toBe('20.00')
        expect(p.wmargin).toBe('16.67')
        p.wmarkup = '25'
        p.fromWMarkup()
        expect(p.wsale).toBe('125.0000')
        p.wmargin = '50'
        p.fromWMargin()
        expect(p.wsale).toBe('200.0000')
    })

    it('a new product numbers by serial, a mobile category by IMEI, a hand choice stays', () => {
        const t = productTracking({ mobile: [7] })
        t.init()
        expect(t.kind).toBe('serial')
        t.fromCategory('7')
        expect(t.kind).toBe('imei')
        t.fromCategory('3')
        expect(t.kind).toBe('serial')
        t.kind = 'imei'
        t.chose()
        t.fromCategory('3')
        expect(t.kind).toBe('imei')
    })

    it('an old numbered product keeps its kind whatever the category', () => {
        const t = productTracking({ serial: true, kind: 'imei', mobile: [], fixed: true })
        t.init()
        t.fromCategory('3')
        expect(t.kind).toBe('imei')
    })
})
