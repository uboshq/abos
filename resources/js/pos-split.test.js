// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ বিলের ভাগ — পর্দা ভ্যাট গোনে না, সার্ভারকে জিজ্ঞেস করে; সারির ছাড়ে অফার/কুপনও যায় (অ্যাপোলো তালিকার ১১)

const counter = (features) => {
    document.body.innerHTML = '<form id="pos-billform"></form>'
    const c = pos([], 0, [], true, [], false, { features, urls: { split: '/pos/split' }, texts: {} })
    c.$nextTick = (fn) => fn()

    return c
}

describe('bill split', () => {
    it('sends each line with its whole discount (hand + offer + coupon), so the server sees the same line total', () => {
        const c = counter({ category_split: true })
        c.lines = [{ id: 1, qty: 2, rate: '100', discount: '10' }, { id: 2, qty: 1, rate: '50', discount: '' }]
        c.offerWorth = (l) => (l.id === 1 ? 15 : 0)
        c.couponWorth = () => 0
        expect(c.splitLines()).toEqual([
            { id: 1, qty: 2, rate: '100', discount: '25.00' },
            { id: 2, qty: 1, rate: '50', discount: '0.00' },
        ])
    })

    it('an empty cart drops the split; the getters stay safe with no answer', () => {
        const c = counter({ category_split: true })
        c.split = { groups: [{ name: 'Pharma', amount: '10.00' }], taxable: '0.00', vat: '0.00', exempt: '10.00', vat_on: true }
        expect([c.splitGroups.length, c.splitVat, c.splitExempt]).toEqual([1, true, 10])
        c.lines = []
        c.queueSplit()
        expect([c.split, c.splitGroups, c.splitVat, c.splitExempt]).toEqual([null, [], false, 0])
    })
})
