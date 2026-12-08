// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ANNOUNCE_MS, inboxDecideSwap } from './inbox-decide-swap.js'

/*
 * ⭐ অনুমোদনের সিদ্ধান্তে পুরো পাতা নতুন করে আসে না — কেবল `main#main` বদলায় (মালিক, ৮ ডিসেম্বর ২০২৬)।
 * ⛔ অচেনা উত্তরে (ভুল, অন্য উৎস, HTML নয়) পুরনো পথ: ঠিকানায় যাওয়া।
 */
const PAGE = `
    <header id="bar">বার</header>
    <main id="main">
        <p data-old>পুরনো তালিকা</p>
        <div data-approval-decide-wrap>
            <form method="POST" action="/approval/inbox/7/approve" id="approve">
                <input type="hidden" name="_token" value="t">
                <button type="submit" id="yes">অনুমোদন</button>
            </form>
        </div>
        <form method="POST" action="/elsewhere" id="other"><button type="submit">অন্য</button></form>
    </main>`

const NEXT = `<!doctype html><html><head><title>ইনবক্স (৩)</title></head><body>
    <header>অন্য বার</header>
    <main id="main"><div role="status">অনুমোদন হয়েছে।</div><div data-inbox-list><a href="/x" id="first">প্রথম</a></div></main>
</body></html>`

const answer = ({ status = 200, url = 'http://localhost/approval/inbox?tab=pending', type = 'text/html; charset=UTF-8', body = NEXT } = {}) => ({
    ok: status >= 200 && status < 300,
    status,
    url,
    headers: { get: (name) => (name.toLowerCase() === 'content-type' ? type : null) },
    text: async () => body,
})

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('approval decision swaps the page body, not the page', () => {
    let win
    let after
    let offs = []

    afterEach(() => {
        offs.forEach((off) => off())
        offs = []
    })

    beforeEach(() => {
        document.body.innerHTML = PAGE
        document.title = 'ইনবক্স (৪)'
        after = vi.fn()
        win = {
            fetch: vi.fn(async () => answer()),
            DOMParser: window.DOMParser,
            FormData: window.FormData,
            HTMLFormElement: window.HTMLFormElement,
            location: { href: 'http://localhost/approval/inbox?open=7', origin: 'http://localhost', assign: vi.fn() },
            history: { state: null, replaceState: vi.fn() },
        }
    })

    const submit = (id) => {
        const form = document.getElementById(id)
        const event = new window.Event('submit', { bubbles: true, cancelable: true })
        form.dispatchEvent(event)

        return event
    }

    it('posts the decision and puts only the new main in place', async () => {
        offs.push(inboxDecideSwap(document, win, { after }))
        const event = submit('approve')
        await settle()
        await settle()

        expect(event.defaultPrevented).toBe(true)
        expect(win.fetch).toHaveBeenCalledTimes(1)
        const [url, options] = win.fetch.mock.calls[0]
        expect(url).toContain('/approval/inbox/7/approve')
        expect(options.method).toBe('POST')
        expect(options.body.get('_token')).toBe('t')

        expect(document.getElementById('bar').textContent).toBe('বার')
        expect(document.querySelector('[data-old]')).toBeNull()
        // ⓘ বার্তা প্রথমে খালি, একটু পরে আবার বসে — পর্দা-পাঠক যেন বদল হিসেবে শোনে
        expect(document.querySelector('main#main [role="status"]').textContent).toBe('')
        await new Promise((resolve) => setTimeout(resolve, ANNOUNCE_MS + 20))
        expect(document.querySelector('main#main [role="status"]').textContent).toBe('অনুমোদন হয়েছে।')
        expect(document.title).toBe('ইনবক্স (৩)')
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', 'http://localhost/approval/inbox?tab=pending')
        expect(win.location.assign).not.toHaveBeenCalled()
        expect(after).toHaveBeenCalledTimes(1)
    })

    it('leaves other forms alone', async () => {
        offs.push(inboxDecideSwap(document, win, { after }))
        const event = submit('other')
        await settle()

        expect(event.defaultPrevented).toBe(false)
        expect(win.fetch).not.toHaveBeenCalled()
    })

    it('does nothing when the confirm step already stopped the submit', async () => {
        offs.push(inboxDecideSwap(document, win, { after }))
        document.addEventListener('submit', (event) => event.preventDefault(), { capture: true, once: true })
        submit('approve')
        await settle()

        expect(win.fetch).not.toHaveBeenCalled()
    })

    it('falls back to a normal visit on an error, another origin or a non-HTML answer', async () => {
        for (const odd of [{ status: 500 }, { url: 'http://evil.test/' }, { type: 'application/json' }]) {
            document.body.innerHTML = PAGE
            win.fetch = vi.fn(async () => answer(odd))
            win.location.assign = vi.fn()
            offs.push(inboxDecideSwap(document, win, { after }))
            submit('approve')
            await settle()
            await settle()

            expect(win.location.assign).toHaveBeenCalledTimes(1)
            expect(document.querySelector('[data-old]')).not.toBeNull()
        }
    })
})
