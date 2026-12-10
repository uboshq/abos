// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { firstField, pos } from './pos.js'

// ⭐ কাউন্টারের পপআপ খুললে ফোকাস ভেতরে, বন্ধ হলে যেখান থেকে এসেছিল সেখানে (POS gate, demo ১০ ডিসেম্বর ২০২৬:
//   F1/F6/F8/F11/Ctrl+P/Ctrl+X-এ ফোকাস BODY-তে থাকত) — [[pos.js]] panel(), firstField()

const paint = () => new Promise((r) => setTimeout(r, 60))

function counter() {
    document.body.innerHTML = `
        <input id="scan">
        <button id="key">Alt+T</button>
        <div id="m">
            <div role="dialog" aria-modal="true">
                <h2>Pickup</h2>
                <input type="hidden" name="_token">
                <input id="gone" style="display:none">
                <p style="display:none"><input id="hidden-parent"></p>
                <input id="off" disabled>
                <input id="amount">
                <button id="close">Close</button>
            </div>
        </div>
        <div id="other"><button id="o1">x</button></div>`
    const c = pos([], 0, [], true, [], false)
    c.$refs = { search: document.getElementById('scan') }

    return { c, m: document.getElementById('m'), $: (id) => document.getElementById(id) }
}

describe('a counter popup takes the focus and gives it back', () => {
    it('the first field that is shown and enabled, never a hidden or disabled one', () => {
        const { m, $ } = counter()
        expect(firstField(m)).toBe($('amount'))

        $('amount').remove()
        expect(firstField(m)).toBe($('close'))

        $('close').insertAdjacentHTML('beforebegin', '<select id="pick" autofocus></select>')
        expect(firstField(m)).toBe($('pick'))
    })

    it('opening moves the focus inside; closing puts it back on the key that opened it', async () => {
        const { c, m, $ } = counter()
        $('key').focus()

        c.panel(m, true)
        await paint()
        expect(document.activeElement).toBe($('amount'))

        c.panel(m, false)
        await paint()
        expect(document.activeElement).toBe($('key'))
    })

    it('with nothing focused before, closing goes to the scan field', async () => {
        const { c, m, $ } = counter()
        document.activeElement?.blur()

        c.panel(m, true)
        await paint()
        c.panel(m, false)
        await paint()
        expect(document.activeElement).toBe($('scan'))
    })

    it('a field the cashier already focused inside is kept', async () => {
        const { c, m, $ } = counter()
        c.panel(m, true)
        $('close').focus()
        await paint()
        expect(document.activeElement).toBe($('close'))
    })

    it('waits until x-show has really shown the popup before focusing (demo: 300–1500 ms late)', async () => {
        const { c, m, $ } = counter()
        $('key').focus()
        m.style.display = 'none'

        c.panel(m, true)
        await paint()
        expect(document.activeElement).toBe($('key'))

        m.style.display = ''
        await paint()
        expect(document.activeElement).toBe($('amount'))
    })

    it('a popup closed while the next one opens does not pull the focus back out', async () => {
        const { c, m, $ } = counter()
        const next = document.getElementById('other')
        $('key').focus()
        c.panel(m, true)
        await paint()

        c.panel(m, false)
        c.panel(next, true)
        await paint()
        expect(document.activeElement).toBe($('o1'))
    })

    it('closing never steals the focus from somewhere the cashier went, and a popup closed from the start does nothing', async () => {
        const { c, m, $ } = counter()
        $('key').focus()
        c.panel(m, false)
        await paint()
        expect(document.activeElement).toBe($('key'))

        c.panel(m, true)
        await paint()
        $('o1').focus()
        c.panel(m, false)
        await paint()
        expect(document.activeElement).toBe($('o1'))
    })
})
