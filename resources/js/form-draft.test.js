// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { draftKey, fieldsOf, keepFormDrafts, restore, snapshot, sweep, wantsDraft } from './form-draft.js'

/*
 * ⭐ খসড়া — সেভের পর ৫০০/ডিপ্লয়/নেট গেলে টাইপ করা লেখা হারায় না, আর জমা হয়ে যাওয়া লেখা আবার ফেরে না
 * (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; [[FormDraftController]])।
 */

const HREF = 'https://x.test/accounts/vouchers/create'

function memoryStore () {
    const m = new Map()
    return {
        get length () { return m.size },
        key: (i) => [...m.keys()][i] ?? null,
        getItem: (k) => (m.has(k) ? m.get(k) : null),
        setItem: (k, v) => { m.set(k, String(v)) },
        removeItem: (k) => { m.delete(k) },
        _m: m,
    }
}

function page (inner, { user = '7', errors = false } = {}) {
    document.documentElement.setAttribute('data-draft', JSON.stringify({
        user,
        url: '/form-draft/__T__',
        t: { found: 'found :time', sent: 'sent :time', unsure: 'unsure :time', restore: 'Restore', discard: 'Discard', missing: ':n missing', close: 'x' },
    }))
    document.body.innerHTML = `<main>${inner}${errors ? '<input aria-invalid="true">' : ''}</main>`
    return document.querySelector('main form')
}

const FORM = `<form method="POST" action="/accounts/vouchers">
    <input type="hidden" name="_token" value="csrf"><input type="hidden" name="_once" value="11111111-1111-1111-1111-111111111111">
    <input name="narration" value=""><input name="amount" value="">
    <input type="password" name="pin" value="">
    <select name="kind"><option value="a">a</option><option value="b">b</option></select>
    <input type="checkbox" name="urgent" value="1">
</form>`

describe('which forms keep a draft', () => {
    it('keeps POST forms with at least two fields, never passwords, files or hidden tokens', () => {
        const form = page(FORM)
        expect(wantsDraft(form)).toBe(true)
        expect(fieldsOf(form).map((f) => f.name)).toEqual(['narration', 'amount', 'kind', 'urgent'])
    })

    it('skips GET forms, delete forms, counters and opted-out forms', () => {
        expect(wantsDraft(page('<form method="GET"><input name="a"><input name="b"></form>'))).toBe(false)
        expect(wantsDraft(page('<form method="POST"><input type="hidden" name="_method" value="DELETE"><input name="a"><input name="b"></form>'))).toBe(false)
        expect(wantsDraft(page('<div data-counter-wrap><form method="POST"><input name="a"><input name="b"></form></div>'))).toBe(false)
        expect(wantsDraft(page('<form method="POST" data-no-draft><input name="a"><input name="b"></form>'))).toBe(false)
        expect(wantsDraft(page('<form method="POST"><input name="only"></form>'))).toBe(false)
    })

    it('keys by page and form address', () => {
        expect(draftKey(page(FORM), HREF)).toBe('abos:draft:/accounts/vouchers/create|/accounts/vouchers')
    })
})

describe('snapshot and restore', () => {
    it('brings back text, selects and ticks, and counts fields that are gone', () => {
        const form = page(FORM)
        form.narration.value = 'Rent for December'
        form.amount.value = '25000'
        form.kind.value = 'b'
        form.urgent.checked = true
        const shot = snapshot(form)

        const fresh = page(FORM)
        const heard = vi.fn()
        fresh.addEventListener('abos:draft-restore', heard)
        const missing = restore(fresh, [...shot, { n: 'lines[3][amount]', v: '10' }])

        expect(fresh.narration.value).toBe('Rent for December')
        expect(fresh.amount.value).toBe('25000')
        expect(fresh.kind.value).toBe('b')
        expect(fresh.urgent.checked).toBe(true)
        expect(missing).toBe(1)
        expect(heard).toHaveBeenCalledOnce()
    })

    it('never stores a password', () => {
        const form = page(FORM)
        form.pin.value = '1234'
        expect(JSON.stringify(snapshot(form))).not.toContain('1234')
    })
})

describe('the draft on the page', () => {
    let store
    beforeEach(() => { store = memoryStore() })

    it('saves what is typed, and offers it back after a refresh', async () => {
        vi.useFakeTimers()
        const form = page(FORM)
        keepFormDrafts(document, { store, href: HREF, fetcher: vi.fn() })
        form.narration.value = 'Typed before the network went'
        form.narration.dispatchEvent(new Event('input', { bubbles: true }))
        vi.advanceTimersByTime(500)
        vi.useRealTimers()

        expect(store.getItem(draftKey(form, HREF))).toContain('Typed before the network went')

        page(FORM)
        keepFormDrafts(document, { store, href: HREF, fetcher: vi.fn() })
        const bar = document.querySelector('[data-draft-bar]')
        expect(bar).not.toBeNull()
        expect(bar.textContent).toContain('found')
        bar.querySelector('.is-main').click()
        expect(document.querySelector('main form').narration.value).toBe('Typed before the network went')
    })

    it('drops the draft quietly when the server says it was saved — no second copy', async () => {
        const form = page(FORM)
        const key = draftKey(form, HREF)
        store.setItem(key, JSON.stringify({ at: Date.now(), user: '7', token: '11111111-1111-1111-1111-111111111111', entries: [{ n: 'narration', v: 'x' }] }))
        const fetcher = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ state: 'done', path: '/accounts/vouchers/5' }) })

        keepFormDrafts(document, { store, href: HREF, fetcher })
        await new Promise((r) => setTimeout(r, 0))
        await new Promise((r) => setTimeout(r, 0))

        expect(fetcher).toHaveBeenCalledWith('/form-draft/11111111-1111-1111-1111-111111111111', expect.anything())
        expect(store.getItem(key)).toBeNull()
        expect(document.querySelector('[data-draft-bar]')).toBeNull()
    })

    it('offers it back when the save broke on the server (500 / deploy)', async () => {
        const form = page(FORM)
        const key = draftKey(form, HREF)
        store.setItem(key, JSON.stringify({ at: Date.now(), user: '7', token: '11111111-1111-1111-1111-111111111111', entries: [{ n: 'narration', v: 'x' }] }))
        const fetcher = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ state: 'open' }) })

        keepFormDrafts(document, { store, href: HREF, fetcher })
        await new Promise((r) => setTimeout(r, 0))
        await new Promise((r) => setTimeout(r, 0))

        expect(document.querySelector('[data-draft-bar]').textContent).toContain('sent')
        expect(store.getItem(key)).not.toBeNull()
    })

    it('says nothing when the page came back with errors — the server refilled it', () => {
        const form = page(FORM, { errors: true })
        const key = draftKey(form, HREF)
        store.setItem(key, JSON.stringify({ at: Date.now(), user: '7', token: '11111111-1111-1111-1111-111111111111', entries: [{ n: 'narration', v: 'x' }] }))
        const fetcher = vi.fn()

        keepFormDrafts(document, { store, href: HREF, fetcher })

        expect(fetcher).not.toHaveBeenCalled()
        expect(document.querySelector('[data-draft-bar]')).toBeNull()
        expect(JSON.parse(store.getItem(key)).token).toBeNull()
    })

    it('never shows one user\'s draft to another on the same computer', () => {
        const form = page(FORM, { user: '8' })
        store.setItem(draftKey(form, HREF), JSON.stringify({ at: Date.now(), user: '7', token: null, entries: [{ n: 'narration', v: 'secret' }] }))

        keepFormDrafts(document, { store, href: HREF, fetcher: vi.fn() })

        expect(document.querySelector('[data-draft-bar]')).toBeNull()
    })

    it('a form with no one-time mark says "check the list first"', () => {
        const form = page(FORM.replace('<input type="hidden" name="_once" value="11111111-1111-1111-1111-111111111111">', ''))
        store.setItem(draftKey(form, HREF), JSON.stringify({ at: Date.now(), user: '7', token: '?', entries: [{ n: 'narration', v: 'x' }] }))

        keepFormDrafts(document, { store, href: HREF, fetcher: vi.fn() })

        expect(document.querySelector('[data-draft-bar]').textContent).toContain('unsure')
    })

    it('does nothing unless the shell asks for it', () => {
        document.documentElement.removeAttribute('data-draft')
        expect(keepFormDrafts(document, { store, href: HREF })).toBeNull()
    })

    it('sweeps drafts older than a week', () => {
        store.setItem('abos:draft:/a|/a', JSON.stringify({ at: Date.now() - 8 * 24 * 3600 * 1000 }))
        store.setItem('abos:draft:/b|/b', JSON.stringify({ at: Date.now() }))
        store.setItem('other', 'x')
        expect(sweep(store)).toBe(1)
        expect(store.getItem('abos:draft:/b|/b')).not.toBeNull()
        expect(store.getItem('other')).toBe('x')
    })
})
