// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { posOpen } from './pos-open.js'

// ⭐ কাউন্টার খোলার গোনা — নমুনার হাতে মেলানো উদাহরণ: 1000×2 + 500×4 + 100×5 + 50×4 + 20×5 + 10×10 + খুচরা 100 = ৳5,000
const row = (note) => `<tr><td><input data-pos-note="${note}"></td><td data-pos-line="${note}"></td></tr>`

describe('the counter opening count adds up by hand', () => {
    beforeEach(() => {
        document.body.innerHTML = `<form data-pos-open><table>${[1000, 500, 200, 100, 50, 20, 10, 1].map(row).join('')}</table>
            <span data-pos-counted></span><b data-pos-float></b></form>`
    })

    const type = (note, value) => {
        const input = document.querySelector(`[data-pos-note="${note}"]`)
        input.value = value
        input.dispatchEvent(new window.Event('input', { bubbles: true }))
    }

    it('adds the sample to ৳5,000 and shows each line', () => {
        posOpen(document)
        for (const [note, n] of [[1000, '2'], [500, '4'], [200, '0'], [100, '5'], [50, '4'], [20, '5'], [10, '10'], [1, '100']]) {
            type(note, n)
        }

        expect(document.querySelector('[data-pos-counted]').textContent).toBe('৳5,000')
        expect(document.querySelector('[data-pos-float]').textContent).toBe('৳5,000')
        expect(document.querySelector('[data-pos-line="500"]').textContent).toBe('৳2,000')
        expect(document.querySelector('[data-pos-line="200"]').textContent).toBe('৳0')
    })

    it('keeps only digits — a typed letter or minus never counts', () => {
        posOpen(document)
        type(100, '-3a')

        expect(document.querySelector('[data-pos-note="100"]').value).toBe('3')
        expect(document.querySelector('[data-pos-counted]').textContent).toBe('৳300')
    })

    it('binds once even when called twice', () => {
        posOpen(document)
        posOpen(document)
        type(1000, '1')

        expect(document.querySelector('[data-pos-counted]').textContent).toBe('৳1,000')
    })
})
