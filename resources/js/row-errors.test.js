// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { sameValue, showRowErrors } from './row-errors.js'

const seen = () => true
const row = (i, qty) => `<tr><td><input name="lines[${i}][qty]" value="${qty}" aria-describedby="hint"></td></tr>`
const page = (list, rows) => {
    document.body.innerHTML = '<div hidden data-row-errors></div><form method="POST"><table><tbody>' + rows + '</tbody></table></form>'
    document.querySelector('[data-row-errors]').setAttribute('data-row-errors', JSON.stringify(list))
}
const bad = (i, was, text = 'পরিমাণ শূন্যের বেশি হতে হবে') => ({ name: `lines[${i}][qty]`, was, text })
const field = (i) => document.getElementsByName(`lines[${i}][qty]`)[0]
const notes = () => document.querySelectorAll('[data-row-error-note]').length

describe('সারির ভুল সারির পাশে', () => {
    beforeEach(() => { document.body.innerHTML = '' })

    it('লেখাটা ঠিক সেই সারির ঘরের নিচে, পাশের সারিতে নয়', () => {
        page([bad(1, '0')], row(0, '5') + row(1, '0'))
        expect(showRowErrors(document, seen)).toEqual([field(1)])
        expect(field(1).closest('td').textContent).toContain('শূন্যের বেশি')
        expect(field(1).getAttribute('aria-invalid')).toBe('true')
        expect(field(1).getAttribute('aria-describedby')).toBe('hint row-error-0')
        expect(field(0).getAttribute('aria-invalid')).toBe(null)
    })

    it('ঘরে পাঠানো লেখাটা না থাকলে কাউকে দোষ দেয় না', () => {
        page([bad(0, '0')], row(0, '7'))
        expect(showRowErrors(document, seen)).toEqual([])
        expect(notes()).toBe(0)
    })

    it('ঘর বদলালে লেখা সরে, আগের বর্ণনা থাকে', () => {
        page([bad(0, '0')], row(0, '0'))
        showRowErrors(document, seen)
        field(0).value = '4'
        field(0).dispatchEvent(new Event('input', { bubbles: true }))
        expect(notes()).toBe(0)
        expect(field(0).getAttribute('aria-invalid')).toBe(null)
        expect(field(0).getAttribute('aria-describedby')).toBe('hint')
    })

    it('কোনো সারি মুছলে সব দাগ সরে — নইলে দাগ অন্য মালের গায়ে থাকত', async () => {
        page([bad(0, '0')], row(0, '0') + row(1, '3'))
        showRowErrors(document, seen)
        expect(notes()).toBe(1)
        document.querySelectorAll('tr')[1].remove()
        await new Promise((r) => setTimeout(r, 5))
        expect(notes()).toBe(0)
    })

    it('লেখা HTML হয়ে বসে না; ভাঙা তালিকায় চুপ', () => {
        page([bad(0, '0', '<b>x</b>')], row(0, '0'))
        showRowErrors(document, seen)
        expect(document.querySelector('b')).toBe(null)
        document.body.innerHTML = '<div data-row-errors="{"></div>'
        expect(showRowErrors(document, seen)).toEqual([])
        document.body.innerHTML = ''
        expect(showRowErrors(document, seen)).toEqual([])
    })

    it('5 আর 5.0000 একই, খালি আর 0 এক নয়', () => {
        expect(sameValue('5', '5.0000')).toBe(true)
        expect(sameValue('', '0')).toBe(false)
        expect(sameValue(null, '')).toBe(true)
    })
})
