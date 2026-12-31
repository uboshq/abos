// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import counterLock from './lock.js'

const answer = (status, body) => ({ ok: status < 400, status, json: async () => body })

function make(options = {}) {
    document.body.innerHTML = '<input type="hidden" name="_token" value="t0k"><div data-pos-sale><input id="scan"></div><div id="lock"><input id="pin"></div>'
    const c = counterLock({ lockUrl: '/lock', unlockUrl: '/unlock', texts: { failed: 'no net' }, ...options })
    c.$root = document.getElementById('lock')
    c.$refs = { pin: document.getElementById('pin') }
    c.$nextTick = (fn) => fn()
    c.init()
    return c
}
const press = (id, init) => {
    const e = new KeyboardEvent('keydown', { bubbles: true, cancelable: true, ...init })
    document.getElementById(id).dispatchEvent(e)
    return e
}

describe('the counter screen lock', () => {
    let c
    beforeEach(() => {
        globalThis.fetch = vi.fn()
    })
    afterEach(() => c?.destroy())

    it('Ctrl+L locks only when the server says so, and makes the counter unreachable', async () => {
        c = make()
        fetch.mockResolvedValue(answer(200, { ok: true }))
        expect(press('scan', { key: 'l', ctrlKey: true }).defaultPrevented).toBe(true)
        await vi.waitFor(() => expect(c.locked).toBe(true))
        expect(document.querySelector('[data-pos-sale]').inert).toBe(true)
        expect(document.activeElement.id).toBe('pin')
        expect(fetch.mock.calls[0][0]).toBe('/lock')
        expect(fetch.mock.calls[0][1]).toMatchObject({ method: 'PUT', headers: { 'X-CSRF-TOKEN': 't0k' } })
    })

    it('never pretends: no network or no PIN leaves the screen open and says why', async () => {
        c = make()
        fetch.mockRejectedValueOnce(new Error('offline'))
        await c.lock()
        expect([c.locked, c.note]).toEqual([false, 'no net'])

        fetch.mockResolvedValueOnce(answer(422, { ok: false, message: 'set a PIN first' }))
        await c.lock()
        expect([c.locked, c.note]).toEqual([false, 'set a PIN first'])
    })

    it('swallows counter keys while locked, but the PIN can be typed', () => {
        c = make({ locked: true })
        const counter = vi.fn()
        window.addEventListener('keydown', counter)
        expect(press('scan', { key: 'F9' }).defaultPrevented).toBe(true)
        expect(press('pin', { key: 'Escape' }).defaultPrevented).toBe(true)
        expect(press('pin', { key: '4' }).defaultPrevented).toBe(false)
        expect(counter).not.toHaveBeenCalled()
        window.removeEventListener('keydown', counter)
    })

    it('a wrong PIN stays locked with the reason; the right one opens the same page', async () => {
        c = make({ locked: true })
        c.pin = '1111'
        fetch.mockResolvedValueOnce(answer(422, { errors: { pin: ['wrong, 4 left'] } }))
        await c.unlock()
        expect([c.locked, c.msg, c.pin]).toEqual([true, 'wrong, 4 left', ''])

        fetch.mockResolvedValueOnce(answer(200, { ok: true }))
        await c.unlock()
        expect(fetch.mock.calls[1][1].method).toBe('DELETE')
        expect(c.locked).toBe(false)
        expect(document.querySelector('[data-pos-sale]').inert).toBe(false)
    })
})
