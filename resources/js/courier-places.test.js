// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { initCourierPlaces, placesUrl } from './courier-places.js'

const answers = {
    city: [{ id: 1, name: 'Dhaka' }, { id: 2, name: 'Mymensingh' }],
    zone: [{ id: 20, name: 'Sadar' }],
    area: [{ id: 300, name: 'Ganginarpar' }],
}
const get = vi.fn(async (url) => ({ ok: true, json: async () => ({ places: answers[new URL(url, 'http://x').searchParams.get('level')] ?? [] }) }))
const settle = () => new Promise((r) => setTimeout(r, 0))
const pick = async (level, value) => {
    const s = document.querySelector(`[data-places-level="${level}"]`)
    s.value = value
    s.dispatchEvent(new Event('change'))
    await settle()
}

beforeEach(() => {
    get.mockClear()
    document.body.innerHTML = `<form><select name="courier"><option value="">-</option><option value="pathao">P</option><option value="redx">R</option><option value="steadfast">S</option></select>
        <div data-courier-places="/couriers/__courier__/places" data-pick="pick" data-loading="wait" data-none="none"><button type="button" data-places-open></button><div data-places-body></div></div>
        <input name="city_ref"><input name="zone_ref"><input name="area_ref"></form>`
    initCourierPlaces(document, get)
})
const open = async (courier) => {
    document.querySelector('[name=courier]').value = courier
    document.querySelector('[data-places-open]').click()
    await settle()
}
const val = (n) => document.querySelector(`[name=${n}]`).value

describe('courier places', () => {
    it('writes the numbers of the chosen city, zone and area', async () => {
        await open('pathao')
        await pick('city', '2')
        await pick('zone', '20')
        await pick('area', '300')
        expect([val('city_ref'), val('zone_ref'), val('area_ref')]).toEqual(['2', '20', '300'])
        expect(get.mock.calls.map((c) => c[0])).toEqual(['/couriers/pathao/places?level=city', '/couriers/pathao/places?level=zone&parent=2', '/couriers/pathao/places?level=area&parent=20'])
    })

    it('forgets the zone and area when the city changes', async () => {
        await open('pathao')
        await pick('city', '2')
        await pick('zone', '20')
        await pick('city', '1')
        expect([val('city_ref'), val('zone_ref'), val('area_ref')]).toEqual(['1', '', ''])
        expect(document.querySelector('[data-places-level=area]')).toBeNull()
    })

    it('asks RedX for areas only, and Steadfast for nothing', async () => {
        await open('redx')
        expect(document.querySelectorAll('[data-places-level]')).toHaveLength(1)
        get.mockClear()
        await open('steadfast')
        expect(get).not.toHaveBeenCalled()
        expect(document.querySelector('[data-places-body]').textContent).toBe('none')
    })

    it('says so when the courier does not answer, and the fields stay as they were', async () => {
        document.querySelector('[name=city_ref]').value = '9'
        get.mockRejectedValueOnce(new Error('down'))
        await open('pathao')
        expect(document.querySelector('[data-places-body]').textContent).toBe('none')
        expect(val('city_ref')).toBe('9')
    })

    it('builds the address', () => expect(placesUrl('/c/__courier__/p', 'redx', 'area', null)).toBe('/c/redx/p?level=area'))
})
