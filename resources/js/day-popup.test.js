// @vitest-environment happy-dom
import { beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { dayPopupKeys } from './day-popup.js'

/*
 * দিন-বন্ধের পপআপ — ইনলাইন স্ক্রিপ্ট থেকে মডিউলে সরানো (r156m, ১২ ডিসেম্বর ২০২৬); কাজ আগের মতোই।
 */

beforeAll(() => {
    dayPopupKeys()
})

beforeEach(() => {
    document.body.innerHTML = '<main id="main"><a href="#" id="under">KPI</a></main>'
        + '<dialog data-day-popup open><section><button id="inside">পরে</button></section></dialog>'
})

const popup = () => document.querySelector('dialog[data-day-popup]')

describe('day popup', () => {
    it('Esc closes it and brings focus from inside back to the page', () => {
        document.getElementById('inside').focus()
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))

        expect(popup().open).toBe(false)
        expect(popup().hidden).toBe(true)
        expect(document.activeElement.id).toBe('main')
    })

    it('an Esc someone else already took leaves it open', () => {
        const esc = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true })
        esc.preventDefault()
        document.dispatchEvent(esc)

        expect(popup().open).toBe(true)
    })

    it('focus landing on something under the card moves the popup away', () => {
        const card = popup().querySelector('section')
        const under = document.getElementById('under')
        card.getBoundingClientRect = () => ({ left: 0, top: 0, right: 300, bottom: 200 })
        under.getBoundingClientRect = () => ({ left: 10, top: 10, right: 60, bottom: 30 })

        under.dispatchEvent(new FocusEvent('focusin', { bubbles: true }))

        expect(popup().open).toBe(false)
    })

    it('focus elsewhere leaves it open', () => {
        const card = popup().querySelector('section')
        const under = document.getElementById('under')
        card.getBoundingClientRect = () => ({ left: 0, top: 0, right: 300, bottom: 200 })
        under.getBoundingClientRect = () => ({ left: 400, top: 400, right: 460, bottom: 430 })

        under.dispatchEvent(new FocusEvent('focusin', { bubbles: true }))

        expect(popup().open).toBe(true)
    })
})
