// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { goesOnChange, watchGoSelects } from './go-select.js'

// ⭐ তালিকা বদলালেই যাওয়া — কেবল data-go চিহ্নের তালিকা, ফর্মসহ, বন্ধ নয়
describe('a select that goes on change', () => {
    it('only a marked, enabled select inside a form goes', () => {
        document.body.innerHTML = '<form><select data-go id="a"><option>1</option></select><select id="b"></select><select data-go disabled id="c"></select></form><select data-go id="d"></select>'
        expect(goesOnChange(document.getElementById('a'))).toBe(true)
        expect(goesOnChange(document.getElementById('b'))).toBe(false)
        expect(goesOnChange(document.getElementById('c'))).toBe(false)
        expect(goesOnChange(document.getElementById('d'))).toBe(false)
        expect(goesOnChange(null)).toBe(false)
    })

    it('changing it submits its own form', () => {
        document.body.innerHTML = '<form id="f"><select data-go id="a"><option value="1">1</option><option value="2">2</option></select></form>'
        let sent = 0
        const form = document.getElementById('f')
        form.requestSubmit = () => { sent++ }
        watchGoSelects(document)
        const sel = document.getElementById('a')
        sel.value = '2'
        sel.dispatchEvent(new Event('change', { bubbles: true }))
        expect(sent).toBe(1)
    })
})
