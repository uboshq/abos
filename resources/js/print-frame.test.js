// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { handPrintToFrame, isPrintLink, isPrintSubmit, listenForPrintLinks } from './print-frame.js'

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
        expect(frame.getAttribute('data-print-src')).toContain('/sales/invoices/5/print')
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

describe('ছাপার মেনুর ফর্ম', () => {
    const form = (attrs, button) => {
        document.body.innerHTML = `<form id="f" ${attrs}>${button}</form>`

        return [document.getElementById('f'), document.querySelector('#f button')]
    }

    it('নতুন ট্যাবের GET /print ফর্ম, A4 বোতাম — ছাপা', () => {
        const [f, b] = form('method="GET" action="/sales/print/invoice/13" target="_blank"', '<button name="paper" value="a4">A4</button>')
        expect(isPrintSubmit(f, b)).toBe(true)
    })

    it('PDF নামানোর বোতাম — না (ফাইল নামে)', () => {
        const [f, b] = form('method="GET" action="/sales/print/invoice/13" target="_blank"', '<button name="download" value="1">Download PDF</button>')
        expect(isPrintSubmit(f, b)).toBe(false)
    })

    it('POST বা একই ট্যাবের ফর্ম — না', () => {
        expect(isPrintSubmit(form('method="POST" action="/sales/print/invoice/13" target="_blank"', '<button>x</button>')[0])).toBe(false)
        expect(isPrintSubmit(form('method="GET" action="/sales/print/invoice/13"', '<button>x</button>')[0])).toBe(false)
    })
})

describe('PDF আগে আনা, তারপর ছাপা', () => {
    it('PDF এলে blob ফ্রেমে বসে; ভুল হলে নতুন ট্যাব', async () => {
        const { printInFrame } = await import('./print-frame.js')
        const opened = []
        const fakeWin = (res) => ({
            fetch: () => res,
            URL: { createObjectURL: () => 'blob:x/1' },
            open: (u) => opened.push(u),
            setTimeout: (fn) => fn(),
        })
        document.body.innerHTML = ''
        const doc = document
        Object.defineProperty(doc, 'defaultView', { value: fakeWin(Promise.resolve({ ok: true, redirected: false, headers: { get: () => 'application/pdf' }, blob: async () => new Blob(['%PDF']) })), configurable: true })
        const frame = printInFrame('/sales/print/invoice/9', doc)
        await new Promise((r) => setTimeout(r, 0))
        await new Promise((r) => setTimeout(r, 0))
        expect(frame.getAttribute('src')).toBe('blob:x/1')

        Object.defineProperty(doc, 'defaultView', { value: fakeWin(Promise.resolve({ ok: false, redirected: false, headers: { get: () => 'text/html' } })), configurable: true })
        printInFrame('/sales/print/invoice/10', doc)
        await new Promise((r) => setTimeout(r, 0))
        await new Promise((r) => setTimeout(r, 0))
        expect(opened).toEqual(['/sales/print/invoice/10'])
        delete doc.defaultView
    })
})
