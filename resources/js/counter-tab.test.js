/** @vitest-environment happy-dom */
import { describe, expect, it } from 'vitest'
import { MAIN_WINDOW, installCounterMode } from './counter-mode.js'

// ⭐ কাউন্টারের ট্যাব পরিষ্কার থাকে (মালিক, ২৮ নভেম্বর ২০২৬: "আলাদা ট্যাবে খুললেও বাড়তি জিনিসগুলো থেকে যাচ্ছে")
const O = 'https://demo.adi.com.bd'

function setup (href) {
    document.body.innerHTML = ''
    const opened = []
    const win = {
        name: '',
        innerWidth: 1920,
        HTMLFormElement: window.HTMLFormElement,
        location: { href, origin: O, pathname: new URL(href).pathname, assign (u) { win.assigned = u } },
        open (url, target) { opened.push([url, target]); return { focus () {} } },
        addEventListener () {},
        localStorage: { setItem () {} },
        opened,
    }
    // ⓘ একটা নতুন document-এ, যাতে আগের পরীক্ষার শোনা-কান না থাকে
    const doc = document.implementation.createHTMLDocument('t')
    installCounterMode(doc, win)

    return { doc, win }
}

function click (doc, href) {
    const a = doc.createElement('a')
    a.setAttribute('href', href)
    doc.body.appendChild(a)
    const ev = new window.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 })
    a.dispatchEvent(ev)

    return ev
}

describe('the counter tab stays a counter tab', () => {
    it('opening a draft keeps counter mode in the same tab', () => {
        const { doc, win } = setup(O + '/sales/direct?counter=1')
        const ev = click(doc, '/sales/direct?draft=12')
        expect(ev.defaultPrevented).toBe(true)
        expect(win.assigned).toBe(O + '/sales/direct?draft=12&counter=1')
        expect(win.opened).toEqual([])
    })

    it('another ABOS page (a ledger) opens in the main tab, not inside the counter', () => {
        const { doc, win } = setup(O + '/purchase/direct?counter=1')
        click(doc, '/suppliers/7/ledger')
        expect(win.opened).toEqual([[O + '/suppliers/7/ledger', MAIN_WINDOW]])
        expect(win.assigned).toBeUndefined()
    })

    it('every form from the counter tab carries counter=1, once', () => {
        const { doc } = setup(O + '/sales/direct?counter=1')
        const form = doc.createElement('form')
        form.setAttribute('method', 'post')
        form.setAttribute('action', '/sales/direct')
        doc.body.appendChild(form)
        form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }))
        form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }))
        const keep = form.querySelectorAll('input[name="counter"]')
        expect(keep.length).toBe(1)
        expect(keep[0].value).toBe('1')
    })

    it('outside a counter tab nothing is added, and the menu link still opens the counter in a new tab', () => {
        const { doc, win } = setup(O + '/dashboard')
        const form = doc.createElement('form')
        form.setAttribute('action', '/sales/direct')
        doc.body.appendChild(form)
        form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }))
        expect(form.querySelector('input[name="counter"]')).toBeNull()

        click(doc, '/sales/direct')
        expect(win.opened).toEqual([[O + '/sales/direct?counter=1', '_blank']])
    })
})
