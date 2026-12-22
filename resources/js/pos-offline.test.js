// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { counts, dropBill, freshKey, queueBill, reachable, readQueue, sendQueue } from './pos-offline.js'

/*
 * ⭐ নেট না থাকলেও কাউন্টার — বিল এই কম্পিউটারে, নেট ফিরলে যায়, একই বিল দুবার নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
 */

function memoryStore () {
    const m = new Map()
    return { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => { m.set(k, String(v)) }, removeItem: (k) => { m.delete(k) } }
}

function billForm (key = 'k-1') {
    document.body.innerHTML = `<form id="pos-billform" method="POST" action="/sales/pos/checkout">
        <input type="hidden" name="_token" value="old-csrf">
        <input type="hidden" name="idempotency_key" value="${key}">
        <input name="lines[0][product_id]" value="5"><input name="lines[0][qty]" value="2"><input name="paid" value="300">
    </form>`
    return document.querySelector('form')
}

describe('keeping a bill when the internet is gone', () => {
    let store
    beforeEach(() => { store = memoryStore() })

    it('keeps every field with the bill key, once', () => {
        const form = billForm()
        const a = queueBill(store, form, { total: 300, lines: 1 })
        const b = queueBill(store, form, { total: 300, lines: 1 })
        expect(a.saved.key).toBe('k-1')
        expect(b.saved.key).toBe('k-1')
        expect(readQueue(store)).toHaveLength(1)
        expect(readQueue(store)[0].entries).toContainEqual(['lines[0][qty]', '2'])
        expect(counts(store)).toEqual({ waiting: 1, failed: 0, sent: 0 })
    })

    it('refuses a bill with photos — they cannot be kept', () => {
        const form = billForm()
        const file = document.createElement('input')
        file.type = 'file'
        file.name = 'rx_photo'
        form.appendChild(file)
        class WithPhoto { entries () { return [['rx_photo', new Blob(['x'])], ['paid', '1']][Symbol.iterator]() } }
        expect(queueBill(store, form, {}, Date.now(), WithPhoto).hasFiles).toBe(true)
        expect(readQueue(store)).toHaveLength(0)
    })

    it('gives the next bill a new key, so it is not taken for the kept one', () => {
        const form = billForm('k-1')
        queueBill(store, form)
        const next = freshKey(form, { randomUUID: () => 'k-2' })
        expect(next).toBe('k-2')
        expect(form.querySelector('[name=idempotency_key]').value).toBe('k-2')
    })

    it('gives the next bill its own _once too, so two kept bills are not one form to the server', () => {
        const form = billForm('k-1')
        const once = document.createElement('input')
        once.type = 'hidden'
        once.name = '_once'
        once.value = 'once-1'
        form.appendChild(once)
        queueBill(store, form)
        let n = 0
        freshKey(form, { randomUUID: () => 'u-' + (++n) })
        expect(form.querySelector('[name=_once]').value).not.toBe('once-1')
        queueBill(store, form)
        const kept = readQueue(store).map((b) => Object.fromEntries(b.entries)._once)
        expect(kept).toHaveLength(2)
        expect(new Set(kept).size).toBe(2)
        expect(kept[0]).toBe('once-1')
    })
})

describe('sending kept bills when the internet is back', () => {
    let store
    beforeEach(() => {
        store = memoryStore()
        queueBill(store, billForm('k-1'), { total: 300 })
        queueBill(store, billForm('k-2'), { total: 500 })
    })

    it('sends each with a fresh csrf; the server took both', async () => {
        const fetcher = vi.fn().mockResolvedValue({ ok: true, status: 200 })
        const res = await sendQueue(store, { fetcher, csrf: 'new-csrf' })
        expect(res).toEqual({ sent: 2, failed: 0, stopped: null })
        const body = fetcher.mock.calls[0][1].body
        expect(body.get('_token')).toBe('new-csrf')
        expect(body.get('idempotency_key')).toBe('k-1')
        expect(counts(store)).toEqual({ waiting: 0, failed: 0, sent: 2 })
    })

    it('a refused bill stays, with the reason, until deleted by hand', async () => {
        const fetcher = vi.fn()
            .mockResolvedValueOnce({ ok: false, status: 422, json: async () => ({ errors: { 'lines.0.serials': ['IMEI already sold'] } }) })
            .mockResolvedValueOnce({ ok: true, status: 200 })
        const res = await sendQueue(store, { fetcher })
        expect(res.failed).toBe(1)
        const failed = readQueue(store).find((b) => b.state === 'failed')
        expect(failed.error).toBe('IMEI already sold')
        dropBill(store, failed.key)
        expect(counts(store).failed).toBe(0)
    })

    it('stops and keeps everything when the session is over or the server is down', async () => {
        expect((await sendQueue(store, { fetcher: vi.fn().mockResolvedValue({ ok: false, status: 419 }) })).stopped).toBe('session')
        expect((await sendQueue(store, { fetcher: vi.fn().mockResolvedValue({ ok: false, status: 500 }) })).stopped).toBe('server')
        expect((await sendQueue(store, { fetcher: vi.fn().mockRejectedValue(new Error('net')) })).stopped).toBe('offline')
        expect(counts(store).waiting).toBe(2)
    })
})

describe('is the internet really there', () => {
    it('believes the browser when it says offline, and asks the server otherwise', async () => {
        expect(await reachable('/alive', { nav: { onLine: false }, fetcher: vi.fn() })).toBe(false)
        expect(await reachable('/alive', { nav: { onLine: true }, fetcher: vi.fn().mockResolvedValue({ status: 200 }) })).toBe(true)
        expect(await reachable('/alive', { nav: { onLine: true }, fetcher: vi.fn().mockRejectedValue(new Error('x')) })).toBe(false)
        expect(await reachable('/alive', { nav: { onLine: true }, fetcher: vi.fn().mockResolvedValue({ status: 502 }) })).toBe(false)
    })
})

describe('keep the counter page for offline', () => {
    it('asks the worker to keep this page with the build files it wears', async () => {
        const { keepPageOffline } = await import('./pos-offline.js')
        document.head.innerHTML = '<link rel="stylesheet" href="/build/assets/app-1.css"><script src="/build/assets/app-1.js"></script><link href="/other.css">'
        const posted = []
        const win = {
            location: { href: 'https://x.test/sales/pos' },
            navigator: { serviceWorker: { register: async () => ({}), ready: Promise.resolve({ active: { postMessage: (m) => posted.push(m) } }) } },
        }
        expect(await keepPageOffline(win, document)).toBe(true)
        expect(posted).toEqual([{ type: 'abos-keep-page', url: 'https://x.test/sales/pos', assets: ['/build/assets/app-1.css', '/build/assets/app-1.js'] }])
    })

    it('stays quiet where there is no worker', async () => {
        const { keepPageOffline } = await import('./pos-offline.js')
        expect(await keepPageOffline({ navigator: {} }, document)).toBe(false)
    })
})

describe('provisional slip for a bill kept offline', () => {
    it('writes the lines, the total and a provisional mark, never raw html', async () => {
        const { offlineSlipHtml } = await import('./pos-offline.js')
        const html = offlineSlipHtml({
            company: 'Rahim <Telecom>', lines: [{ name: 'Phone <b>X</b>', qty: 1, total: 15000 }, { name: 'Case', qty: 2, total: 400.5 }],
            total: 15400.5, key: 'abcd-1234-5678-9999', at: new Date(2026, 11, 21, 18, 0), t: { provisional: 'PROVISIONAL', ref: 'Ref', total: 'Total', note: 'Bill number comes when online' }, nonce: 'n0nce',
        })
        expect(html).toContain('PROVISIONAL')
        expect(html).toContain('15400.50')
        expect(html).toContain('678-9999')
        expect(html).toContain('nonce="n0nce"')
        expect(html).not.toContain('<b>X</b>')
        expect(html).toContain('Rahim &lt;Telecom&gt;')
    })
})
