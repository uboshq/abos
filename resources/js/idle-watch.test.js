// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ALIVE_MS, MARGIN_MS, SHARED_KEY, WARN_MS, watchIdle } from './idle-watch.js'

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
        document.body.innerHTML = ''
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

    // ⭐ ৬০ সেকেন্ড আগের সতর্কতা (মালিক, ৮ ডিসেম্বর ২০২৬)
    describe('the warning before sign-out', () => {
        function warning () {
            document.body.innerHTML = `
                <button id="outside">x</button>
                <dialog id="abos-idle-warn" role="alertdialog">
                    <p data-idle-lead data-template="আপনি :seconds সেকেন্ড পরে বেরিয়ে যাবেন।"></p>
                    <p data-idle-spoken aria-live="assertive"></p>
                    <form method="POST" action="/logout" data-idle-leave>
                        <button type="button" data-idle-stay>থাকছি</button>
                        <button type="button" data-idle-leave-button>এখনই বেরোই</button>
                    </form>
                </dialog>`
            return document.getElementById('abos-idle-warn')
        }
        const lead = () => document.querySelector('[data-idle-lead]').textContent
        const spoken = () => document.querySelector('[data-idle-spoken]').textContent

        it('opens 60 seconds before and counts down, speaking only at the steps', () => {
            page('15')
            const dialog = warning()
            watch = watchIdle(document, win, fetcher, () => clock.t)

            clock.t += 15 * 60_000 - WARN_MS - 1_000
            watch.check()
            expect(dialog.open).toBe(false)

            clock.t += 1_000
            watch.check()
            expect(dialog.open).toBe(true)
            expect(lead()).toBe('আপনি 60 সেকেন্ড পরে বেরিয়ে যাবেন।')
            expect(spoken()).toBe(lead())

            clock.t += 20_000
            watch.check()
            expect(lead()).toBe('আপনি 40 সেকেন্ড পরে বেরিয়ে যাবেন।')
            expect(spoken()).toBe('আপনি 60 সেকেন্ড পরে বেরিয়ে যাবেন।')

            clock.t += 10_000
            watch.check()
            expect(spoken()).toBe('আপনি 30 সেকেন্ড পরে বেরিয়ে যাবেন।')

            clock.t += 30_000 + MARGIN_MS
            watch.check()
            expect(win.reloads).toBe(1)
            expect(dialog.open).toBe(false)
        })

        it('"stay" tells the server at once and closes', () => {
            page('15')
            const dialog = warning()
            watch = watchIdle(document, win, fetcher, () => clock.t)

            clock.t += 15 * 60_000 - 30_000
            watch.check()
            expect(dialog.open).toBe(true)

            document.querySelector('[data-idle-stay]').click()
            expect(dialog.open).toBe(false)
            expect(fetcher).toHaveBeenCalledTimes(1)
            expect(fetcher.mock.calls[0][0]).toBe('/idle/alive')

            clock.t += 10 * 60_000
            watch.check()
            expect(dialog.open).toBe(false)
            expect(win.reloads).toBe(0)
        })

        it('"sign out now" sends the sign-out form', () => {
            page('15')
            warning()
            const form = document.querySelector('form[data-idle-leave]')
            form.submit = vi.fn()
            watch = watchIdle(document, win, fetcher, () => clock.t)

            clock.t += 15 * 60_000 - 30_000
            watch.check()
            document.querySelector('[data-idle-leave-button]').click()
            expect(form.submit).toHaveBeenCalledTimes(1)
        })

        it('a press inside the warning is not work, a press outside is', () => {
            page('15')
            const dialog = warning()
            watch = watchIdle(document, win, fetcher, () => clock.t)

            clock.t += 15 * 60_000 - 30_000
            watch.check()
            dialog.querySelector('p').dispatchEvent(new Event('pointerdown', { bubbles: true }))
            expect(dialog.open).toBe(true)

            document.getElementById('outside').dispatchEvent(new Event('pointerdown', { bubbles: true }))
            expect(dialog.open).toBe(false)
        })

        it('work in another tab closes the warning here', () => {
            page('15')
            const dialog = warning()
            watch = watchIdle(document, win, fetcher, () => clock.t)

            clock.t += 15 * 60_000 - 30_000
            watch.check()
            expect(dialog.open).toBe(true)

            win.localStorage.setItem(SHARED_KEY, String(clock.t))
            clock.t += 1_000
            watch.check()
            expect(dialog.open).toBe(false)
            expect(win.reloads).toBe(0)
        })
    })
})
