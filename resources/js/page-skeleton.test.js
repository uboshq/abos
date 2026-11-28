/** @vitest-environment happy-dom */
import { describe, expect, it } from 'vitest'
import { opensHere, pageSkeleton } from './page-skeleton.js'

// ⭐ স্কেলেটন লোডিং (মালিক, ২৮ নভেম্বর ২০২৬) — কোন ক্লিকে কাঠামো, কোনটায় নয়
const win = { location: new URL('https://demo.adi.com.bd/sales/invoices?page=2') }
const ev = (over = {}) => ({ defaultPrevented: false, button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, ...over })
const link = (href, attrs = {}) => {
    const a = document.createElement('a')
    a.setAttribute('href', href)
    Object.entries(attrs).forEach(([k, v]) => a.setAttribute(k, v))
    document.body.appendChild(a)
    return a
}

describe('the skeleton shows only for a page change in this tab', () => {
    it('a plain link to another ABOS page: yes', () => {
        expect(opensHere(ev(), link('/customers'), win)).toBe(true)
        expect(opensHere(ev(), link('/sales/invoices?page=3'), win)).toBe(true)
    })

    it('new tab, download, #, other site, mailto, modifier keys, a click someone else handled: no', () => {
        expect(opensHere(ev(), link('/customers', { target: '_blank' }), win)).toBe(false)
        expect(opensHere(ev(), link('/export.csv', { download: '' }), win)).toBe(false)
        expect(opensHere(ev(), link('#top'), win)).toBe(false)
        expect(opensHere(ev(), link('https://example.com/x'), win)).toBe(false)
        expect(opensHere(ev(), link('mailto:a@b.c'), win)).toBe(false)
        expect(opensHere(ev({ ctrlKey: true }), link('/customers'), win)).toBe(false)
        expect(opensHere(ev({ button: 1 }), link('/customers'), win)).toBe(false)
        expect(opensHere(ev({ defaultPrevented: true }), link('/customers'), win)).toBe(false)
        const box = document.createElement('div'); box.setAttribute('data-no-skeleton', ''); document.body.appendChild(box)
        const inside = document.createElement('a'); inside.setAttribute('href', '/customers'); box.appendChild(inside)
        expect(opensHere(ev(), inside, win)).toBe(false)
    })

    it('in an ABOS look a page change shows the frame after 120 ms, and pageshow clears it', async () => {
        document.documentElement.setAttribute('data-ui', 'navy')
        document.body.innerHTML = '<main id="main"><p>page</p></main>'
        const fake = { location: new URL('https://demo.adi.com.bd/sales'), HTMLFormElement: window.HTMLFormElement, setTimeout: (fn, ms) => setTimeout(fn, ms), addEventListener: (t, fn) => window.addEventListener(t, fn) }
        pageSkeleton(document, fake)
        const a = document.createElement('a'); a.setAttribute('href', '/customers'); document.getElementById('main').appendChild(a)
        a.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
        await new Promise((r) => setTimeout(r, 200))
        expect(document.querySelector('#main.is-sk > .abos-sk')).not.toBeNull()
        expect(document.querySelectorAll('.abos-sk-kpi').length).toBe(4)
        expect(document.querySelector('.abos-sk').getAttribute('role')).toBe('status')
        expect(document.querySelector('.abos-sk').getAttribute('aria-label')).toBe('Loading…')
        window.dispatchEvent(new Event('pageshow'))
        expect(document.querySelector('.abos-sk')).toBeNull()
        document.documentElement.removeAttribute('data-ui')
    })

    it('copied looks are left alone: no listener, no frame', () => {
        document.documentElement.setAttribute('data-ui', 'fiori')
        document.body.innerHTML = '<main id="main"><p>x</p></main>'
        pageSkeleton(document, window)
        link('/customers').click()
        expect(document.querySelector('.abos-sk')).toBeNull()
    })
})
