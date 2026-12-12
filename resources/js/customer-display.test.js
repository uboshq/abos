// @vitest-environment happy-dom
import { describe, it, expect, vi, afterEach } from 'vitest'
import { onlyShown, money, customerDisplay, wireCustomerDisplayPush } from './customer-display.js'

/*
 * ⭐ ক্রেতার দিকের ডিসপ্লে (মালিক, ১২ ডিসেম্বর ২০২৬, নমুনা "ওকে") — পাশের লোকের চোখের সামনে কেবল জানা ঘর,
 * "পরিশোধ শেষ" কিছুক্ষণ পর "কেউ নেই"-তে ফেরে, আর কাউন্টারের `abos:cart` ডিসপ্লেতে যায়।
 */
describe('customer display', () => {
    afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks() })

    it('drops every field it does not know — cost, profit, stock, old dues never reach the screen', () => {
        const state = onlyShown({
            phase: 'sale',
            cost_total: '21000',
            customer_due: '5000',
            lines: [{ name: 'Redmi', qty: '1', amount: '27500', unit_price: '27500', cost: '21000', profit: '6500', stock: '7' }],
            totals: { payable: '27500', profit: '6500' },
        })

        expect(state.cost_total).toBeUndefined()
        expect(state.customer_due).toBeUndefined()
        expect(Object.keys(state.lines[0]).sort()).toEqual(['amount', 'name', 'qty', 'unit_price'])
        expect(state.totals.profit).toBeUndefined()
        expect(state.totals.payable).toBe('27500')
    })

    it('an unknown phase is idle, and junk is idle', () => {
        expect(onlyShown({ phase: 'hack' }).phase).toBe('idle')
        expect(onlyShown(null).phase).toBe('idle')
    })

    it('writes taka with thousands and keeps paisa only when there is some', () => {
        expect(money('27500')).toBe('27,500')
        expect(money('1250.5')).toBe('1,250.50')
        expect(money('abc')).toBe('0')
    })

    it('a paid screen goes back to idle after the shop\'s seconds and does not come back for the same bill', () => {
        vi.useFakeTimers()
        const display = customerDisplay({ paidSeconds: 15 })
        display.show({ phase: 'paid', bill_no: 'POS-1', totals: { payable: '100' } })
        expect(display.isPaid()).toBe(true)

        vi.advanceTimersByTime(15000)
        expect(display.isIdle()).toBe(true)

        // ⓘ রিলে এখনো একই বিল ফেরত দেয় — পর্দা আবার "পরিশোধ শেষ"-এ আটকায় না
        display.show({ phase: 'paid', bill_no: 'POS-1', totals: { payable: '100' } })
        expect(display.isIdle()).toBe(true)

        display.show({ phase: 'sale', bill_no: 'POS-2', lines: [], totals: {} })
        expect(display.isSale()).toBe(true)
    })

    it('a QR picture is taken only as an svg data address', () => {
        const display = customerDisplay({})
        display.show({ phase: 'sale', qr_src: 'javascript:alert(1)', totals: {} })
        expect(display.hasQr()).toBe(false)
        display.show({ phase: 'sale', qr_src: 'data:image/svg+xml;base64,PHN2Zy8+', totals: {} })
        expect(display.qrSrc()).toBe('data:image/svg+xml;base64,PHN2Zy8+')
    })

    it('the counter page sends abos:cart to the relay, cleaned, at most once per 400 ms', () => {
        vi.useFakeTimers()
        document.head.innerHTML = '<meta name="pos-display-push" content="/pos-counter/display/state"><meta name="csrf-token" content="t">'
        const fetch = vi.fn(() => Promise.resolve({ ok: true }))
        const win = { BroadcastChannel: undefined, fetch, setTimeout, addEventListener: (name, fn) => { win.handler = fn } }

        const wired = wireCustomerDisplayPush(win, document)
        expect(wired).not.toBeNull()

        win.handler({ detail: { phase: 'sale', lines: [{ name: 'A', amount: '10', cost: '7' }], totals: { payable: '10' } } })
        win.handler({ detail: { phase: 'sale', lines: [{ name: 'B', amount: '20', cost: '9' }], totals: { payable: '20' } } })
        expect(fetch).not.toHaveBeenCalled()

        vi.advanceTimersByTime(400)
        expect(fetch).toHaveBeenCalledTimes(1)
        const [url, options] = fetch.mock.calls[0]
        expect(url).toBe('/pos-counter/display/state')
        expect(options.headers['X-CSRF-TOKEN']).toBe('t')
        const body = JSON.parse(options.body)
        expect(body.lines[0].name).toBe('B')
        expect(body.lines[0].cost).toBeUndefined()
    })

    it('pages without the counter meta do nothing', () => {
        document.head.innerHTML = ''
        expect(wireCustomerDisplayPush({ addEventListener: vi.fn() }, document)).toBeNull()
    })
})
