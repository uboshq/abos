// @vitest-environment happy-dom
import { describe, expect, it, vi } from 'vitest'
import { mainOf, takesTile, wireOrderTiles } from './order-tiles.js'

/* ⭐ রেস্তোরাঁর পদ যোগ — পাতা পুরো নতুন নয়, কেবল main বদলায় ([[order-tiles.js]]) */

function page () {
    document.body.innerHTML = `
        <main id="main"><p data-lines>0 lines</p>
            <section data-order-tiles>
                <form method="POST" action="/restaurant/orders/5/lines"><input name="product" value="P1"><button type="submit">Tea</button></form>
            </section>
        </main>`
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

function win (res) {
    return {
        fetch: vi.fn(async () => res),
        FormData: window.FormData,
        URL: window.URL,
        location: { href: 'https://x.test/restaurant/orders/5' },
        scrollY: 120,
        scrollTo: vi.fn(),
    }
}

describe('order tiles', () => {
    it('reads main out of a page', () => {
        expect(mainOf('<html><body><main id="main"><b>hi</b></main></body></html>').innerHTML).toBe('<b>hi</b>')
        expect(mainOf('<p>nothing</p>')).toBeNull()
    })

    it('takes only post forms inside the tiles', () => {
        page()
        expect(takesTile(document.querySelector('form'))).toBe(true)
        document.body.insertAdjacentHTML('beforeend', '<form method="POST" id="other"></form>')
        expect(takesTile(document.getElementById('other'))).toBe(false)
    })

    it('does nothing on a page without tiles', () => {
        document.body.innerHTML = '<main id="main"></main>'
        expect(wireOrderTiles(document, win({}))).toBe(false)
    })

    it('adds the dish in the background and swaps main, keeping the scroll', async () => {
        page()
        const w = win({ ok: true, url: 'https://x.test/restaurant/orders/5', text: async () => '<main id="main"><p data-lines>1 line</p></main>' })
        wireOrderTiles(document, w)
        document.querySelector('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
        await settle()
        await settle()
        expect(w.fetch).toHaveBeenCalledTimes(1)
        expect(document.querySelector('[data-lines]').textContent).toBe('1 line')
        expect(w.scrollTo).toHaveBeenCalledWith(0, 120)
    })

    it('falls back to a normal submit when the answer went elsewhere', async () => {
        page()
        const form = document.querySelector('form')
        form.submit = vi.fn()
        const w = win({ ok: true, url: 'https://x.test/login', text: async () => '<main id="main">login</main>' })
        wireOrderTiles(document, w)
        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
        await settle()
        await settle()
        expect(form.submit).toHaveBeenCalled()
        expect(document.querySelector('[data-lines]').textContent).toBe('0 lines')
    })
})
