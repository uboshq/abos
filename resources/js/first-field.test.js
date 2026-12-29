// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { firstField, focusFirstField, isNewPage } from './first-field.js'

const seen = () => true
const desk = (path = '/customers/create', fine = true) => ({ location: { pathname: path }, matchMedia: () => ({ matches: fine }) })
const page = (html) => { document.body.innerHTML = `<main>${html}</main>` }
const FORM = '<form method="POST"><input type="hidden" name="_token" value="x"><input type="date" name="on"><input name="code" readonly><input name="kind" value="retail"><input id="name" name="name"><input name="mobile"></form>'

describe('নতুন পাতায় কার্সর প্রথম ঘরে', () => {
    beforeEach(() => { document.activeElement?.blur?.(); document.body.innerHTML = '' })

    it('লুকানো, তারিখ, বন্ধ আর ভরা ঘর পেরিয়ে প্রথম খালি ঘরে', () => {
        page(FORM)
        expect(focusFirstField(document, desk(), seen)?.id).toBe('name')
        expect(document.activeElement.id).toBe('name')
    })

    it('পক্ষের খোঁজার বোতাম আগে থাকলে সেখানেই', () => {
        page('<form method="POST"><button type="button" id="party" x-ref="trigger">গ্রাহক</button><input id="amount" name="amount"></form>')
        expect(focusFirstField(document, desk(), seen)?.id).toBe('party')
    })

    it('ছাঁকনির (GET) ফর্ম নয়, লেখার ফর্ম', () => {
        page(`<form method="GET"><input id="q" name="q"></form>${FORM}`)
        expect(focusFirstField(document, desk(), seen)?.id).toBe('name')
    })

    it('ফোনে, অন্য পাতায়, ভুলসহ ফেরা পাতায় আর কাউন্টারে বসে না', () => {
        page(FORM)
        expect(focusFirstField(document, desk('/customers/create', false), seen)).toBe(null)
        expect(focusFirstField(document, desk('/customers'), seen)).toBe(null)
        page(`<div role="alert">নাম লাগবে</div>${FORM}`)
        expect(focusFirstField(document, desk(), seen)).toBe(null)
        page(`<div data-counter-wrap>${FORM}</div>`)
        expect(focusFirstField(document, desk(), seen)).toBe(null)
        // ⓘ খোলস গোটা পাতাটাই মোড়ায় — চিহ্নটা `main`-এর বাইরে
        document.body.innerHTML = `<div data-counter-wrap><main>${FORM}</main></div>`
        expect(focusFirstField(document, desk(), seen)).toBe(null)
    })

    it('মানুষ আগেই কোনো ঘরে থাকলে কাড়ে না', () => {
        page(`${FORM}<input id="mine">`)
        document.getElementById('mine').focus()
        expect(focusFirstField(document, desk(), seen)).toBe(null)
        expect(document.activeElement.id).toBe('mine')
    })

    it('না-দেখা ঘর ধরে না; কিছু না থাকলে চুপ', () => {
        page(FORM)
        expect(firstField(document.querySelector('form'), (el) => el.name === 'mobile')?.name).toBe('mobile')
        expect(firstField(document.querySelector('form'), () => false)).toBe(null)
        expect(isNewPage('/a/create/')).toBe(true)
        expect(isNewPage('/a/created')).toBe(false)
    })
})
