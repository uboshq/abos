// @vitest-environment happy-dom
import { afterEach, expect, it, vi } from 'vitest'
import { createMenu } from './shell.js'

const modules = [{ code: 'hr', label: 'কর্মী', rows: [{ label: 'কর্মচারী', url: '/hr/new' }, { label: 'Leave', url: '/leave/new' }] }]

function menu () {
    const root = document.createElement('div')
    root.dataset.createUrl = '/search?create=1'
    root.innerHTML = '<button><i></i></button><a data-create-name="গ্রাহক"></a><input>'
    return Object.defineProperty(createMenu(), '$root', { value: root })
}

afterEach(() => vi.unstubAllGlobals())

it('asks the server only on the first opening', async () => {
    const fetch = vi.fn(async () => ({ ok: true, json: async () => ({ modules }) }))
    vi.stubGlobal('fetch', fetch)
    const m = menu()
    await m.show()
    m.toggle()
    expect(m.open).toBe(false)
    await m.show()
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(m.modules).toEqual(modules)
})

it('finds by name in the chosen rows and in the rest, and says when nothing matches', async () => {
    vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ modules }) }))
    const m = menu()
    await m.show()
    m.q = 'LEAVE'
    expect([m.shows('Leave'), m.shows('কর্মচারী'), m.moduleShows(modules[0]), m.nothingFound]).toEqual([true, false, true, false])
    m.q = 'গ্রাহক'
    expect([m.moduleShows(modules[0]), m.nothingFound]).toEqual([false, false])
    m.q = 'xyz'
    expect(m.nothingFound).toBe(true)
})

it('says the list did not load and tries again on the next opening', async () => {
    const fetch = vi.fn(async () => ({ ok: false, status: 500 }))
    vi.stubGlobal('fetch', fetch)
    const m = menu()
    await m.show()
    expect([m.failed, m.loaded]).toEqual([true, false])
    await m.show()
    expect(fetch).toHaveBeenCalledTimes(2)
})

it('stays open for a press inside its own button and closes for one outside', () => {
    vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ modules }) }))
    const m = menu()
    m.open = true
    m.closeOutside({ target: m.$root.querySelector('i') })
    expect(m.open).toBe(true)
    m.closeOutside({ target: document.body })
    expect(m.open).toBe(false)
})
