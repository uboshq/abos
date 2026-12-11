// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { wireDialogs } from './dialog-open.js'

/*
 * ⭐ পপআপ খোলা-বন্ধ — [[dialog-open.js]]। jsdom-এ showModal নেই, তাই open বৈশিষ্ট্য দিয়ে বসানো।
 */
const page = () => {
    document.body.innerHTML = `
        <button type="button" data-opens="d1" id="open">নতুন পণ্য</button>
        <dialog id="d1"><button type="button" data-closes id="close">বাতিল</button></dialog>
        <dialog id="d2" data-open-now></dialog>`
    document.querySelectorAll('dialog').forEach((d) => {
        d.showModal = () => d.setAttribute('open', '')
        d.close = () => d.removeAttribute('open')
    })
}

describe('wireDialogs', () => {
    beforeEach(page)

    it('opens the named dialog and closes it from inside', () => {
        wireDialogs(document)
        document.getElementById('open').click()
        expect(document.getElementById('d1').hasAttribute('open')).toBe(true)
        document.getElementById('close').click()
        expect(document.getElementById('d1').hasAttribute('open')).toBe(false)
    })

    it('opens a dialog the server marked (errors came back) at once', () => {
        wireDialogs(document)
        expect(document.getElementById('d2').hasAttribute('open')).toBe(true)
        expect(document.getElementById('d1').hasAttribute('open')).toBe(false)
    })
})
