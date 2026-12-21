// @vitest-environment happy-dom
import { describe, expect, it, vi } from 'vitest'
import { aroundLines, fill, gpsState, wireShopVisit } from './shop-visit.js'

/* ⭐ দোকান যাচাই — অবস্থান, এই নম্বরের লিড, আর কাছের আগের যাচাই ([[ShopVisitController::around()]]) */

const T = { lead: 'lead :lead', near: 'near :m' }

function page (paper = '0') {
    document.body.innerHTML = `
        <form data-shop-visit-form data-around="/crm/shop-visits/around" data-near-m="50" data-gps-warn-m="100" data-paper="${paper}"
              data-t-gps-wait="wait" data-t-gps-ok="ok ±:m" data-t-gps-weak="weak ±:m" data-t-gps-none="none"
              data-t-lead="lead :lead" data-t-near="near :m">
            <input type="hidden" name="lat" data-gps-lat><input type="hidden" name="lng" data-gps-lng><input type="hidden" name="gps_accuracy_m" data-gps-acc>
            <p data-gps-state></p><button type="button" data-gps-take>take</button>
            <input name="phone" data-visit-phone>
            <div class="hidden" data-visit-around></div>
            <div class="hidden" data-near-reason-box><input name="near_reason"></div>
        </form>`
}

function fakeWin ({ coords = null, json = { lead: null, visits: [], near: [] } } = {}) {
    const fetch = vi.fn(async () => ({ ok: true, json: async () => json }))
    const geolocation = {
        getCurrentPosition: vi.fn((ok, fail) => (coords ? ok({ coords }) : fail(new Error('denied')))),
    }

    return { fetch, navigator: { geolocation } }
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('shop visit helpers', () => {
    it('fills placeholders and leaves unknown ones', () => {
        expect(fill('±:m m :x', { m: 12 })).toBe('±12 m :x')
    })

    it('calls a location weak above the warning distance', () => {
        expect(gpsState(30, 100)).toBe('ok')
        expect(gpsState(150, 100)).toBe('weak')
        expect(gpsState(null, 100)).toBe('none')
    })

    it('lists the lead, its visits, then nearby shops', () => {
        const { lines, near } = aroundLines({
            lead: { no: 'LD-7' },
            visits: [{ no: 'DJ-1', when: '01-12-2026', interest: 'Hot' }],
            near: [{ no: 'DJ-2', name: 'Rahim Telecom', when: '02-12-2026', metres: 30 }],
        }, T, 50)
        expect(lines).toEqual(['lead LD-7', '· DJ-1 · 01-12-2026 · Hot', 'near 50', '· DJ-2 · Rahim Telecom · 02-12-2026 · 30 m'])
        expect(near).toBe(true)
    })

    it('says nothing when there is nothing around', () => {
        expect(aroundLines({ lead: null, visits: [], near: [] }, T, 50)).toEqual({ lines: [], near: false })
    })
})

describe('wireShopVisit', () => {
    it('does nothing on other pages', () => {
        document.body.innerHTML = '<form></form>'
        expect(wireShopVisit(document, fakeWin())).toBeNull()
    })

    it('takes the location in the field, then asks what is around', async () => {
        page('0')
        const win = fakeWin({ coords: { latitude: 23.81, longitude: 90.41, accuracy: 18.4 } })
        wireShopVisit(document, win)
        await settle()
        expect(document.querySelector('[data-gps-lat]').value).toBe('23.8100000')
        expect(document.querySelector('[data-gps-acc]').value).toBe('18')
        expect(document.querySelector('[data-gps-state]').textContent).toBe('ok ±18')
        expect(win.fetch).toHaveBeenCalledTimes(1)
        expect(win.fetch.mock.calls[0][0]).toContain('lat=23.8100000')
    })

    it('does not ask for the location by itself on a paper entry', () => {
        page('1')
        const win = fakeWin({ coords: { latitude: 1, longitude: 1, accuracy: 5 } })
        wireShopVisit(document, win)
        expect(win.navigator.geolocation.getCurrentPosition).not.toHaveBeenCalled()
    })

    it('says so when the location is refused', () => {
        page('0')
        wireShopVisit(document, fakeWin())
        expect(document.querySelector('[data-gps-state]').textContent).toBe('none')
    })

    it('opens the reason box and makes it required when a shop nearby was visited', async () => {
        page('1')
        const win = fakeWin({ json: { lead: null, visits: [], near: [{ no: 'DJ-2', name: '<b>x</b>', when: null, metres: 20 }] } })
        wireShopVisit(document, win)
        const phone = document.querySelector('[data-visit-phone]')
        phone.value = '01711000000'
        phone.dispatchEvent(new Event('change'))
        await settle()
        await settle()
        const box = document.querySelector('[data-visit-around]')
        expect(box.classList.contains('hidden')).toBe(false)
        expect(box.innerHTML).not.toContain('<b>')
        expect(box.textContent).toContain('<b>x</b>')
        const reason = document.querySelector('[data-near-reason-box]')
        expect(reason.classList.contains('hidden')).toBe(false)
        expect(reason.querySelector('input').required).toBe(true)
    })
})
