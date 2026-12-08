// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ALIVE_MS, MARGIN_MS, SHARED_KEY, watchIdle } from './idle-watch.js'

// ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — পাতার দিক (মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৬)
function page (minutes = '15') {
    document.head.innerHTML = `<meta name="abos-idle" content="/idle/alive" data-minutes="${minutes}" data-token="tok">`
}

// ⓘ নিজের ছোট localStorage — Node 26-এ (Mac) happy-dom-এর পাতায় localStorage নেই; পাতার কোড কেবল win.localStorage পড়ে
function memoryStorage () {
    const items = new Map()
    return {
        getItem (k) { return items.has(k) ? items.get(k) : null },
        setItem (k, v) { items.set(k, String(v)) },
        removeItem (k) { items.delete(k) },
        clear () { items.clear() },
    }
}

function fakeWindow (clock) {
    const timers = []
    return {
        reloads: 0,
        timers,
        localStorage: memoryStorage(),
        location: { reload () { this.owner.reloads++ } },
        setTimeout (fn, ms) { timers.push({ fn, at: clock.t + ms }); return timers.length },
        clearTimeout () {},
        setInterval () { return 1 },
        clearInterval () {},
        run () {
            const due = timers.filter((t) => t.at <= clock.t && !t.done)
            due.forEach((t) => { t.done = true; t.fn() })
        },
    }
}

describe('watchIdle', () => {
    let clock
    let win
    let fetcher
    let watch

    beforeEach(() => {
        clock = { t: 1_000_000 }
        win = fakeWindow(clock)
        win.location.owner = win
        fetcher = vi.fn(async () => ({ status: 204 }))
    })

    afterEach(() => {
        watch?.stop()
        watch = null
        document.head.innerHTML = ''
    })

    it('does nothing without the policy meta, or when the policy is 0', () => {
        expect(watchIdle(document, win, fetcher, () => clock.t)).toBeNull()
        page('0')
        expect(watchIdle(document, win, fetcher, () => clock.t)).toBeNull()
    })

    it('tells the server "still here" at most once a minute, with the CSRF token', async () => {
        page()
        watch = watchIdle(document, win, fetcher, () => clock.t)

        clock.t += ALIVE_MS
        watch.activity()
        expect(fetcher).toHaveBeenCalledTimes(1)
        expect(fetcher.mock.calls[0][0]).toBe('/idle/alive')
        expect(fetcher.mock.calls[0][1].method).toBe('POST')
        expect(fetcher.mock.calls[0][1].headers['X-CSRF-TOKEN']).toBe('tok')

        clock.t += 1_000
        watch.activity()
        watch.activity()
        expect(fetcher).toHaveBeenCalledTimes(1)

        // ⓘ শেষ কাজটা হারায় না — মিনিট পুরলে পিছিয়ে রাখা ডাকটা যায়
        clock.t += ALIVE_MS
        win.run()
        expect(fetcher).toHaveBeenCalledTimes(2)
    })

    it('opens the page again once the minutes pass without any work', () => {
        page('15')
        watch = watchIdle(document, win, fetcher, () => clock.t)

        clock.t += 15 * 60_000
        watch.check()
        expect(win.reloads).toBe(0)

        clock.t += MARGIN_MS
        watch.check()
        expect(win.reloads).toBe(1)

        watch.check()
        expect(win.reloads).toBe(1)
    })

    it('work in another tab keeps this one open', () => {
        page('15')
        watch = watchIdle(document, win, fetcher, () => clock.t)

        clock.t += 10 * 60_000
        win.localStorage.setItem(SHARED_KEY, String(clock.t))
        clock.t += 10 * 60_000
        watch.check()
        expect(win.reloads).toBe(0)
    })

    it('a page event counts as work', () => {
        page('15')
        watch = watchIdle(document, win, fetcher, () => clock.t)

        clock.t += 14 * 60_000
        document.dispatchEvent(new Event('keydown'))
        clock.t += 10 * 60_000
        watch.check()
        expect(win.reloads).toBe(0)
    })

    it('a 401 from the server (already signed out) opens the login card', async () => {
        page()
        fetcher = vi.fn(async () => ({ status: 401 }))
        watch = watchIdle(document, win, fetcher, () => clock.t)

        clock.t += ALIVE_MS
        watch.activity()
        await Promise.resolve()
        await Promise.resolve()
        expect(win.reloads).toBe(1)
    })
})
