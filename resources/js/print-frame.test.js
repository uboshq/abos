// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { handPrintToFrame, isPrintLink, listenForPrintLinks } from './print-frame.js'

/*
 * ⭐ ছাপা এই পাতাতেই, নতুন ট্যাব নয় (মালিক, ২১ ডিসেম্বর ২০২৬; [[print-frame.js]])।
 */

const link = (attrs) => {
    document.body.innerHTML = `<a id="x" ${attrs}>print</a>`

    return document.getElementById('x')
}

beforeEach(() => {
    document.body.innerHTML = ''
    window.history.replaceState(null, '', '/sales/invoices/5')
})

describe('কোন লিংক ছাপার', () => {
    it('নতুন ট্যাবে /print ঠিকানা — হ্যাঁ', () => {
        expect(isPrintLink(link('href="/sales/invoices/5/print" target="_blank"'))).toBe(true)
    })

    it('data-*-print চিহ্ন — হ্যাঁ', () => {
        expect(isPrintLink(link('href="/warranty/9" target="_blank" data-warranty-print'))).toBe(true)
    })

    it('একই ট্যাবের লিংক, ডাউনলোড, অন্য সাইট, সাধারণ নতুন ট্যাব — না', () => {
        expect(isPrintLink(link('href="/sales/invoices/5/print"'))).toBe(false)
        expect(isPrintLink(link('href="/sales/invoices/5/print" target="_blank" download'))).toBe(false)
        expect(isPrintLink(link('href="https://other.test/print" target="_blank"'))).toBe(false)
        expect(isPrintLink(link('href="/help/manual" target="_blank"'))).toBe(false)
        expect(isPrintLink(link('href="/sales/invoices/5/printers" target="_blank"'))).toBe(false)
    })
})

describe('ছাপা এই পাতাতেই', () => {
    it('ছাপার লিংকে চাপ — নতুন ট্যাব নয়, আড়ালের ফ্রেম', () => {
        listenForPrintLinks(document)
        const a = link('href="/sales/invoices/5/print" target="_blank"')
        const event = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })
        a.dispatchEvent(event)

        expect(event.defaultPrevented).toBe(true)
        const frame = document.querySelector('iframe[data-print-frame]')
        expect(frame).not.toBeNull()
        expect(frame.getAttribute('src')).toContain('/sales/invoices/5/print')
    })

    it('কাউন্টার ফিরে এলে ছাপার ঠিকানা ফ্রেমে — একবারই', () => {
        document.body.innerHTML = '<div data-print-tab-url="/sales/invoices/7/print"></div>'
        handPrintToFrame(document)
        handPrintToFrame(document)

        expect(document.querySelectorAll('iframe[data-print-frame]').length).toBe(1)
        expect(document.querySelector('[data-print-opened]')).not.toBeNull()
    })

    it('ছাপার ঠিকানা না থাকলে কিছুই নয়', () => {
        document.body.innerHTML = '<div></div>'

        expect(handPrintToFrame(document)).toBeNull()
        expect(document.querySelector('iframe[data-print-frame]')).toBeNull()
    })
})
