// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { copyField } from './copy-field.js'

/*
 * ⭐ আমন্ত্রণের লিংক কপি — সত্যি গেলে তবেই "কপি হয়েছে"; না গেলে লেখাটা বাছাই (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১খ)।
 */
const setUp = () => {
    document.body.innerHTML = `
        <input id="link" value="https://example.test/invite/abc" readonly>
        <button data-copy-from="link">copy</button>`
    const c = copyField()
    c.$el = document.querySelector('button')

    return c
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('copyField', () => {
    afterEach(() => { vi.unstubAllGlobals() })

    it('copies the field and says so only after the copy went through', async () => {
        const writeText = vi.fn(() => Promise.resolve())
        vi.stubGlobal('navigator', { clipboard: { writeText } })
        const c = setUp()

        c.copy()
        expect(c.copied).toBe(false)
        await settle()

        expect(writeText).toHaveBeenCalledWith('https://example.test/invite/abc')
        expect(c.copied).toBe(true)
    })

    it('a refused copy selects the text and never says copied', async () => {
        vi.stubGlobal('navigator', { clipboard: { writeText: () => Promise.reject(new Error('denied')) } })
        const c = setUp()
        const select = vi.spyOn(document.getElementById('link'), 'select')

        c.copy()
        await settle()

        expect(c.copied).toBe(false)
        expect(select).toHaveBeenCalled()
    })

    it('without a clipboard it selects the text', () => {
        vi.stubGlobal('navigator', {})
        const c = setUp()
        const select = vi.spyOn(document.getElementById('link'), 'select')

        c.copy()

        expect(c.copied).toBe(false)
        expect(select).toHaveBeenCalled()
    })

    it('a missing field does nothing', () => {
        const c = setUp()
        c.$el.dataset.copyFrom = 'nope'

        expect(() => c.copy()).not.toThrow()
        expect(c.copied).toBe(false)
    })
})
