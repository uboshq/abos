// @vitest-environment happy-dom
import { describe, it, expect } from 'vitest'
import { initClearFixedError } from './clear-fixed-error.js'

describe('a fixed field drops its error', () => {
    it('removes the inline line, the red border and the summary row once a unit is picked', () => {
        document.body.innerHTML = `<form>
            <div data-error-summary><ul><li data-error-for="unit_id">একক দিতেই হবে।</li></ul></div>
            <select id="unit_id" name="unit_id" aria-invalid="true" class="border border-(--color-danger)"><option value="">-</option><option value="7">পিস</option></select>
            <p id="unit_id-error">একক দিতেই হবে।</p></form>`
        initClearFixedError(document)
        const sel = document.getElementById('unit_id')
        sel.value = '7'
        sel.dispatchEvent(new Event('change', { bubbles: true }))
        expect(sel.hasAttribute('aria-invalid')).toBe(false)
        expect(sel.classList.contains('border-(--color-border)')).toBe(true)
        expect(document.getElementById('unit_id-error')).toBeNull()
        expect(document.querySelector('[data-error-summary]').hidden).toBe(true)
    })
    it('keeps the error while the field is still empty', () => {
        document.body.innerHTML = `<form><select id="u" name="u" aria-invalid="true"><option value="">-</option></select><p id="u-error">x</p></form>`
        initClearFixedError(document)
        document.getElementById('u').dispatchEvent(new Event('change', { bubbles: true }))
        expect(document.getElementById('u-error')).not.toBeNull()
    })
})
