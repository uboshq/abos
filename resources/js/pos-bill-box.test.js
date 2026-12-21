// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { pos } from './pos.js'

// ⭐ বিলের হিসাবের বাক্স — মোট = সারি − পয়েন্ট − বান্ডল + খরচ + রাউন্ডিং − বদল − গিফট; রাউন্ডিং পয়সায়

const counter = (rounding = true, features = {}) => {
    document.body.innerHTML = '<form id="pos-billform"></form><select name="customer_id"><option value="5">A</option><option value="6">B</option></select>'
    const c = pos([], 0, [], true, [], rounding, { features, urls: { giftCard: '/pos/gift-card', csrf: 't0k' }, texts: {} })
    c.$nextTick = (fn) => fn()
    c.offerWorth = () => 0
    c.couponWorth = () => 0

    return c
}

const line = (id, qty, rate, discount = '') => ({ id, qty, rate: String(rate), discount })

describe('bill box', () => {
    it('an empty bill does not open the gift card box (nothing to take off)', () => {
        const c = counter(false)
        c.bsOpen('gift')
        expect(c.bsDlg).toBe('')
        c.openTender('gift')
        expect(c.tp.open).toBe(false)
        c.lines = [line(1, 1, '200')]
        c.bsOpen('gift')
        expect(c.bsDlg).toBe('gift')
    })

    it('total follows the formula, every part on its own', () => {
        const c = counter(false)
        c.lines = [line(1, 2, '500'), line(2, 1, '300')]
        expect(c.lineSum).toBe(1300)
        c.pointsInfo = { points: 1000, worth: 100 }
        c.pointsInput = '500'
        c.bundleChoices = [{ id: 9, worth: '40' }]
        c.bundlesChosen = [9]
        c.chargeInput = '60'
        expect(c.pointsTaka).toBe(50)
        expect(c.bundleTaka).toBe(40)
        expect(c.total).toBe(c.lineSum - c.pointsTaka - c.bundleTaka + c.chargeTaka + c.rounding - c.tradeCredit - c.giftCredit)
        expect(c.total).toBe(1270)
    })

    it('rounds in paisa: 50 paisa goes up, 49 goes down', () => {
        const c = counter(true)
        c.lines = [line(1, 1, '100.50')]
        expect(c.roundingValue).toBe(0.5)
        expect(c.total).toBe(101)
        c.lines = [line(1, 1, '100.49')]
        expect(c.roundingValue).toBe(-0.49)
        expect(c.total).toBe(100)
        // float trap: 0.1 + 0.2 kind of sums still land on whole taka
        c.lines = [line(1, 3, '33.35')]
        expect(c.total).toBe(100)
    })

    it('rounding off on the switch adds nothing', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '100.50')]
        expect([c.rounding, c.total]).toEqual([0, 100.5])
    })

    it('a % charge sits on the line total after line discounts', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '1000', '200')]
        c.chargeInput = '5%'
        expect(c.chargeTaka).toBe(40)
    })

    it('a charge written with a comma counts (1,000), and an empty cart takes none', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '5000')]
        c.chargeInput = '1,000'
        expect(c.chargeTaka).toBe(1000)
        c.lines = []
        expect(c.chargeTaka).toBe(0)
    })

    it('OK on an empty bill discount keeps the hand discounts on the lines', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '1000', '50'), line(2, 1, '500', '')]
        c.bsOpen('disc')
        c.bsDiscOk()
        expect(c.lines.map((l) => l.discount)).toEqual(['50', ''])
    })

    it('a bill discount spreads over the lines and clearing it takes it back off', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '1000'), line(2, 1, '500')]
        c.bsOpen('disc')
        c.bsDiscDraft = '150'
        c.bsDiscOk()
        expect(c.lines.map((l) => l.discount)).toEqual(['100.00', '50.00'])
        c.bsOpen('disc')
        c.bsDiscDraft = ''
        c.bsDiscOk()
        expect(c.lines.map((l) => l.discount)).toEqual(['', ''])
    })

    it('points never push the bill below zero after a bundle', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '100')]
        c.bundleChoices = [{ id: 9, worth: '80' }]
        c.bundlesChosen = [9]
        c.pointsInfo = { points: 1000, worth: 1000 }
        c.pointsInput = '1000'
        expect(c.pointsTaka).toBe(20)
        expect(c.total).toBe(0)
    })

    it('a new customer does not inherit the last one\'s points or code', () => {
        const c = counter(false, { points_otp: true })
        const select = document.querySelector('[name=customer_id]')
        select.value = '5'
        c.syncCustomer()
        c.ptsFor = '5'
        c.pointsInput = '300'
        expect(c.ptsOk).toBe(true)
        select.value = '6'
        c.syncCustomer()
        expect([c.pointsInput, c.ptsFor, c.ptsOk]).toEqual(['', '', false])
    })

    it('the first customer sync keeps points brought back with the cart', () => {
        const c = counter(false)
        c.pointsInput = '200'
        document.querySelector('[name=customer_id]').value = '5'
        c.syncCustomer()
        expect(c.pointsInput).toBe('200')
    })

    it('bill due, left and owed', () => {
        const c = counter(false)
        c.lines = [line(1, 1, '1000')]
        c.custDue = 300
        c.paid = '400'
        expect(c.billDue).toBe(1000)
        expect(c.billLeft).toBe(600)
        expect(c.totalOwed).toBe(900)
    })
    it('vat outside the price joins the total, per line in paisa, and the rounding sits on that total', () => {
        const c = counter(true)
        c.lines = [{ ...line(1, 1, '99.99'), vat: 15 }]
        expect(c.vatTaka).toBe(15)
        expect(c.roundingValue).toBe(0.01)
        expect(c.total).toBe(115)
    })

    it('vat is worked on the line after its share of points and bundle', () => {
        const c = counter(false)
        c.lines = [{ ...line(1, 1, '1000'), vat: 10 }, line(2, 1, '1000')]
        c.bundleChoices = [{ id: 9, worth: '200' }]
        c.bundlesChosen = [9]
        // line 1 carries half the bundle: (1000 − 100) × 10% = 90
        expect(c.vatTaka).toBe(90)
        expect(c.total).toBe(1890)
    })

    it('trade and gift pay the bill but do not move the rounding', () => {
        const c = counter(true)
        c.lines = [line(1, 1, '100.30')]
        expect(c.roundingValue).toBe(-0.3)
        c.giftInfo = { ok: true, balance: '50.40' }
        c.giftAmount = '50.40'
        expect(c.roundingValue).toBe(-0.3)
        expect(c.total).toBe(49.6)
    })

    it('the gift lookup posts the code and pin in the body, never in the address', async () => {
        const c = counter(false)
        const calls = []
        globalThis.fetch = async (url, opts) => { calls.push([url, opts]); return { json: async () => ({ ok: true, balance: '10' }) } }
        c.giftCode = '1111-2222-3333-4444'
        c.giftPin = '123456'
        c.lines = [line(1, 1, '500')]
        await c.checkGift()
        expect(calls).toHaveLength(1)
        expect(calls[0][0]).not.toContain('123456')
        expect(calls[0][1].method).toBe('POST')
        expect(JSON.parse(calls[0][1].body)).toEqual({ code: '1111-2222-3333-4444', pin: '123456' })
        expect(calls[0][1].headers['X-CSRF-TOKEN']).toBe('t0k')
        expect(c.giftAmount).toBe('10.00')
    })
    it('the bill box shows a VAT row only when there is VAT outside the price, figures only, nothing to press', () => {
        const blade = readFileSync('app/Modules/Sales/Resources/views/pos/partials/pay-panel.blade.php', 'utf8')
        const row = blade.split('\n').find((l) => l.includes('data-pos-bs-vat'))
        expect(row).toBeTruthy()
        expect(row).toContain('<div class="pos-bs-row is-vat"')
        expect(row).toContain('x-show="vatTaka > 0"')
        expect(row).toContain('x-text="bsSigned(vatTaka)"')
        expect(row).not.toMatch(/@click|<button|is-tap/)

        const c = counter(false)
        c.lines = [line(1, 1, '500')]
        expect(c.vatTaka > 0).toBe(false)
        c.lines = [{ ...line(1, 1, '500'), vat: 15 }]
        expect(c.vatTaka > 0).toBe(true)
        expect(c.bsSigned(c.vatTaka)).toBe('+৳' + '75.00')
    })
})
