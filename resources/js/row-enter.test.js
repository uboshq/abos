// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { initRowEnter } from './row-enter.js'

initRowEnter(document, () => true, (fn) => fn())

const row = (n, product) => `<tr><td><input id="p${n}" value="${product}"></td><td><input id="q${n}" value="1"></td></tr>`
let added

const page = (rows, attr = 'data-row-add') => {
    document.body.innerHTML = `<form><div x-data><table><tbody>${rows}</tbody></table><button type="button" ${attr}>+</button></div></form>`
    added = 0
    document.querySelector('button').addEventListener('click', () => {
        added++
        // ⓘ happy-dom লেখা থেকে একা `<tr>` বানায় না, তাই গোটা টেবিল থেকে তোলা
        const shelf = document.createElement('div')
        shelf.innerHTML = `<table><tbody>${row(9, '')}</tbody></table>`
        document.querySelector('tbody').append(shelf.querySelector('tr'))
    })
}
const enter = (id, more = {}) => {
    const el = document.getElementById(id)
    el.focus()
    const ev = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true, ...more })
    el.dispatchEvent(ev)

    return ev.defaultPrevented
}

describe('সারির ঘরে Enter', () => {
    beforeEach(() => { document.body.innerHTML = '' })

    it('নিচের সারির একই ঘরে যায়, ফর্ম জমা হয় না', () => {
        page(row(1, 'চাল') + row(2, 'ডাল'))
        expect(enter('q1')).toBe(true)
        expect(document.activeElement.id).toBe('q2')
        expect(added).toBe(0)
    })

    it('শেষ সারিতে নতুন সারি, কার্সর তার প্রথম ঘরে', () => {
        page(row(1, 'চাল'))
        enter('q1')
        expect(added).toBe(1)
        expect(document.activeElement.id).toBe('p9')
    })

    it('শেষ সারির পণ্য ফাঁকা থাকলে আর সারি নয়', () => {
        page(row(1, ''))
        expect(enter('q1')).toBe(true)
        expect(added).toBe(0)
        expect(document.activeElement.id).toBe('p1')
    })

    it('Ctrl+Enter আর বোতামহীন টেবিল আগের মতোই', () => {
        page(row(1, 'চাল'))
        expect(enter('q1', { ctrlKey: true })).toBe(false)
        page(row(1, 'চাল'), 'data-other')
        expect(enter('q1')).toBe(false)
        expect(added).toBe(0)
    })
})
