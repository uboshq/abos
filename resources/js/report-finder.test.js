// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest'
import { filterReports, isModuleReportsLink, matches, reportFinder } from './report-finder.js'

/*
 * ⭐ রিপোর্ট খোঁজা (মালিক, ২৪ ডিসেম্বর ২০২৬) — লেখা মাত্র তালিকা ছোট, ভাগের নাম মিললে গোটা ভাগ, কিছু না মিললে বলে দেয়।
 */
const page = () => {
    document.body.innerHTML = `
        <input data-report-finder>
        <p data-report-none hidden>none</p>
        <section data-map-section="sales.sales"><h2>বিক্রয়</h2><ul>
            <li data-map-item><a href="/m">মাসওয়ারি বিক্রয়</a></li>
            <li data-map-item><a href="/c">চ্যানেল ধরে বিক্রয়</a></li>
        </ul></section>
        <section data-map-section="sales.customers"><h2>গ্রাহক ও আদায়</h2><ul>
            <li data-map-item><a href="/a">বকেয়ার বয়স</a></li>
            <li data-map-item><a href="/money">Money in</a></li>
        </ul></section>`
}

const shownLinks = () => [...document.querySelectorAll('[data-map-section]:not([hidden]) [data-map-item]:not([hidden]) a')]
    .map((a) => a.getAttribute('href'))

describe('report-finder', () => {
    beforeEach(page)

    it('matches by part of the name, and a small spelling slip', () => {
        expect(matches('মাস', 'মাসওয়ারি বিক্রয়')).toBe(true)
        expect(matches('mony', 'Money in')).toBe(true)
        expect(matches('stock', 'Money in')).toBe(false)
        expect(matches('', 'anything')).toBe(true)
    })

    it('narrows the list and hides an empty group', () => {
        expect(filterReports(document, 'বকেয়া')).toBe(1)
        expect(shownLinks()).toEqual(['/a'])
        expect(document.querySelector('[data-map-section="sales.sales"]').hidden).toBe(true)
        expect(document.querySelector('[data-report-none]').hidden).toBe(true)
    })

    it('the small group names inside a module leave while searching and come back', () => {
        const ul = document.querySelector('[data-map-section="sales.sales"] ul')
        ul.insertAdjacentHTML('afterbegin', '<li data-map-group>মাস ধরে</li>')
        filterReports(document, 'চ্যানেল')
        expect(document.querySelector('[data-map-group]').hidden).toBe(true)
        filterReports(document, '')
        expect(document.querySelector('[data-map-group]').hidden).toBe(false)
    })

    it('a group name shows the whole group', () => {
        filterReports(document, 'গ্রাহক')
        expect(shownLinks()).toEqual(['/a', '/money'])
    })

    it('says so when nothing matches, and shows all again when cleared', () => {
        expect(filterReports(document, 'zzzzzz')).toBe(0)
        expect(document.querySelector('[data-report-none]').hidden).toBe(false)
        expect(filterReports(document, '')).toBe(4)
        expect(document.querySelector('[data-report-none]').hidden).toBe(true)
    })

    it('typing filters; Ctrl+Delete clears; Escape does not clear', () => {
        expect(reportFinder(document)).toBe(true)
        const input = document.querySelector('[data-report-finder]')
        input.value = 'চ্যানেল'
        input.dispatchEvent(new Event('input'))
        expect(shownLinks()).toEqual(['/c'])
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
        expect(input.value).toBe('চ্যানেল')
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Delete', ctrlKey: true }))
        expect(input.value).toBe('')
        expect(shownLinks().length).toBe(4)
    })

    it('only a module\'s reports row opens the side panel', () => {
        const link = (href) => { const a = document.createElement('a'); a.setAttribute('href', href); return a }
        const origin = 'https://erp.example'
        expect(isModuleReportsLink(link('/reports?module=sales'), origin)).toBe(true)
        expect(isModuleReportsLink(link('https://erp.example/reports?module=hr'), origin)).toBe(true)
        expect(isModuleReportsLink(link('/reports'), origin)).toBe(false)
        expect(isModuleReportsLink(link('/reports?module=sales&panel=1'), origin)).toBe(false)
        expect(isModuleReportsLink(link('/sales/reports/monthly?module=sales'), origin)).toBe(false)
        expect(isModuleReportsLink(link('https://other.example/reports?module=sales'), origin)).toBe(false)
    })
})
