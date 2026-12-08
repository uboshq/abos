// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { MAX_ROUNDS, nextAfterTimeout, phaseFor, signinQr } from './signin-qr.js'

/*
 * ⭐ ফোনে QR — কম্পিউটারের পপআপ (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২, ধাপ চ) — [[signin-qr.js]]।
 * ⓘ সার্ভারের নিয়ম (একবারই, ভুল সংখ্যায় বাতিল, কোম্পানির নীতি) PHP-র পরীক্ষায় ([[APhoneLetsTheComputerInByMatchingANumberTest]]);
 * এখানে কেবল পপআপের অবস্থা আর সময়।
 */
describe('অবস্থা', () => {
    it('স্ক্যান, অনুমোদন, বাতিল — সার্ভারের কথাই', () => {
        expect(phaseFor('scanned', 'waiting')).toBe('scanned')
        expect(phaseFor('approved', 'scanned')).toBe('approved')
        expect(phaseFor('denied', 'scanned')).toBe('denied')
        expect(phaseFor('waiting', 'waiting')).toBe('waiting')
    })

    it('মেয়াদ পেরোনো: স্ক্যানের পরে ব্যর্থ, অপেক্ষায় থাকলে গণনাই নতুন QR আনবে', () => {
        expect(phaseFor('expired', 'scanned')).toBe('failed')
        expect(phaseFor('expired', 'waiting')).toBe('waiting')
    })

    it(`${MAX_ROUNDS} বার নিজে নতুন QR, তারপর থামে`, () => {
        expect(nextAfterTimeout(1)).toBe('fresh')
        expect(nextAfterTimeout(MAX_ROUNDS - 1)).toBe('fresh')
        expect(nextAfterTimeout(MAX_ROUNDS)).toBe('tired')
    })
})

describe('পপআপ', () => {
    afterEach(() => {
        vi.useRealTimers()
        vi.unstubAllGlobals()
    })

    /** Alpine ছাড়া — $root, $refs হাতে বসানো */
    function make (answers) {
        const calls = []
        vi.stubGlobal('fetch', vi.fn(async (url, init) => {
            calls.push([init.method, url])
            const next = answers[url].shift()

            return { ok: true, json: async () => next }
        }))

        const qr = signinQr()
        qr.$root = { dataset: { start: '/s', status: '/q', finish: '/f', cancel: '/c' } }
        qr.$refs = { qr: document.createElement('div'), dialog: { showModal () {}, close () { qr.closed() } } }
        qr.$el = { dataset: { template: ':seconds সেকেন্ডে নতুন কোড' } }

        return { qr, calls }
    }

    it('খুললে QR আর গণনা; স্ক্যানের পরে সংখ্যা', async () => {
        vi.useFakeTimers()
        const { qr } = make({
            '/s': [{ svg: '<svg data-x="1"></svg>', seconds: 60 }],
            '/q': [{ state: 'waiting' }, { state: 'scanned', number: 47 }],
        })

        qr.open()
        await vi.waitFor(() => expect(qr.phase).toBe('waiting'))
        expect(qr.$refs.qr.innerHTML).toContain('data-x="1"')
        expect(qr.newIn).toBe('60 সেকেন্ডে নতুন কোড')

        await qr.poll()
        expect(qr.phase).toBe('waiting')
        await qr.poll()
        expect(qr.phase).toBe('scanned')
        expect(qr.number).toBe('47')

        qr.tick()
        expect(qr.left).toBe(60) // ⓘ স্ক্যানের পরে গণনা থামা — মানুষটা ফোনে সংখ্যা খুঁজছেন
        qr.stop()
    })

    it('বন্ধ করলে সার্ভারেও অপেক্ষা মোছে', async () => {
        const { qr, calls } = make({ '/s': [{ svg: '<svg></svg>', seconds: 60 }], '/c': [{ ok: true }] })

        qr.open()
        await vi.waitFor(() => expect(qr.phase).toBe('waiting'))
        qr.close()

        expect(qr.phase).toBe('closed')
        expect(calls).toContainEqual(['POST', '/c'])
        expect(qr.tickTimer).toBeNull()
    })

    it('বাতিল হলে থামে, "নতুন কোড দেখান" আবার শুরু করে', async () => {
        const { qr } = make({
            '/s': [{ svg: '<svg></svg>', seconds: 60 }, { svg: '<svg></svg>', seconds: 60 }],
            '/q': [{ state: 'denied' }],
        })

        qr.open()
        await vi.waitFor(() => expect(qr.phase).toBe('waiting'))
        await qr.poll()
        expect(qr.denied).toBe(true)
        expect(qr.stopped).toBe(true)
        expect(qr.pollTimer).toBeNull()

        qr.again()
        await vi.waitFor(() => expect(qr.phase).toBe('waiting'))
        expect(qr.rounds).toBe(1)
        qr.stop()
    })
})
