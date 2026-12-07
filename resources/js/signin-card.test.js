// @vitest-environment happy-dom
import { describe, expect, it, vi } from 'vitest'
import { clock, onlyDigits, signinCodes, signinCountdown, signinDigits, signinNewPassword, signinPassword, strength } from './signin-card.js'

/*
 * ⭐ লগইনের নতুন কার্ডের ছোট কম্পোনেন্ট (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬) — [[signin-card.js]]।
 */
describe('চোখ আর তালা', () => {
    it('চোখ চেপে ধরলে দেখায়, ছাড়লে লুকায়', () => {
        const pw = signinPassword()
        expect(pw.type).toBe('password')
        pw.hold()
        expect(pw.type).toBe('text')
        pw.release()
        expect(pw.type).toBe('password')
    })

    it('তালা খুললে খোলা থাকে, চোখ ছাড়লেও', () => {
        const pw = signinPassword()
        pw.toggle()
        pw.hold()
        pw.release()
        expect(pw.type).toBe('text')
        expect(pw.pressed).toBe('true')
        pw.toggle()
        expect(pw.type).toBe('password')
        expect(pw.pressed).toBe('false')
    })

    it('Caps Lock ধরা পড়ে', () => {
        const pw = signinPassword()
        pw.caps({ getModifierState: (k) => k === 'CapsLock' })
        expect(pw.capsOn).toBe(true)
    })
})

describe('ছয় ঘর', () => {
    it('বাংলা অঙ্ক আর ফাঁকা বাদ দিয়ে ছয়টা ইংরেজি অঙ্ক', () => {
        expect(onlyDigits('৭৩১ ৯-42x')).toBe('731942')

        const box = signinDigits(6)
        const target = { value: '৪৮২৯১৫৭' }
        box.type({ target })
        expect(box.value).toBe('482915')
        expect(target.value).toBe('482915')
        expect(box.digit(0)).toBe('4')
        expect(box.digit(5)).toBe('5')
    })

    it('চলতি ঘরটা কেবল ফোকাসে', () => {
        const box = signinDigits(6)
        box.type({ target: { value: '12' } })
        expect(box.current(2)).toBe(false)
        box.focus()
        expect(box.current(2)).toBe(true)
        box.type({ target: { value: '123456' } })
        expect(box.current(5)).toBe(true)
    })
})

describe('উল্টো-গণনা', () => {
    it('মিনিট:সেকেন্ড', () => {
        expect(clock(872, false)).toBe('14:32')
        expect(clock(-3, false)).toBe('00:00')
        expect(clock(65, true)).toBe('০১:০৫')
    })

    it('প্রতি সেকেন্ডে কমে, শূন্যে থামে; "stay" হলে পাতা নতুন করে খোলে না', () => {
        vi.useFakeTimers()
        const reload = vi.fn()
        vi.stubGlobal('location', { reload })

        const c = signinCountdown(2, 'stay')
        c.init()
        expect(c.running).toBe(true)
        vi.advanceTimersByTime(2000)
        expect(c.left).toBe(0)
        expect(c.running).toBe(false)
        expect(c.waiting).toBe('false')
        expect(reload).not.toHaveBeenCalled()

        vi.useRealTimers()
        vi.unstubAllGlobals()
    })
})

describe('নতুন পাসওয়ার্ডের শক্তি', () => {
    it('চারটা শর্ত গোনে', () => {
        expect(strength('').score).toBe(0)
        expect(strength('abc').score).toBe(0)
        expect(strength('Nexus@2026ab').score).toBe(4)
        expect(strength('nexus2026abcd').parts).toEqual({ length: true, cases: false, digit: true, symbol: false })
    })

    it('মাপক আর মেলানো', () => {
        const form = signinNewPassword()
        form.typeFirst({ target: { value: 'Nexus@2026ab' } })
        expect(form.level).toBe('strong')
        expect(form.bar).toBe('transform: scaleX(1)')
        form.typeSecond({ target: { value: 'Nexus@2026a' } })
        expect(form.matches).toBe(false)
        form.typeSecond({ target: { value: 'Nexus@2026ab' } })
        expect(form.matches).toBe(true)
    })

    it('দ্বিতীয় জমা আটকায়', () => {
        const form = signinNewPassword()
        const first = { preventDefault: vi.fn() }
        const second = { preventDefault: vi.fn() }
        form.send(first)
        form.send(second)
        expect(first.preventDefault).not.toHaveBeenCalled()
        expect(second.preventDefault).toHaveBeenCalledOnce()
        expect(form.busy).toBe(true)
    })

    it('চোখ-তালা এখানেও জীবন্ত — স্প্রেডে getter জমে যেত', () => {
        const form = signinNewPassword()
        expect(form.type).toBe('password')
        form.hold()
        expect(form.type).toBe('text')
        form.release()
        form.toggle()
        expect(form.type).toBe('text')
        expect(form.pressed).toBe('true')
    })
})

describe('ব্যাকআপ কোড', () => {
    function holder () {
        const el = document.createElement('div')
        el.dataset.codes = 'AAAAA-BBBBB\nCCCCC-DDDDD'
        el.dataset.head = 'ABOS — ব্যাকআপ কোড'
        el.dataset.file = 'abos-backup-codes.txt'
        const button = document.createElement('button')
        el.appendChild(button)

        return button
    }

    it('"রেখেছি" টিক না দিলে "শেষ" বন্ধ', () => {
        const box = signinCodes()
        expect(box.locked).toBe(true)
        box.tick({ target: { checked: true } })
        expect(box.locked).toBe(false)
        box.tick({ target: { checked: false } })
        expect(box.locked).toBe(true)
    })

    it('কপির লেখায় মাথা আর সব কোড, একটা লাইনে একটা', async () => {
        const box = signinCodes()
        box.$el = holder()
        const writeText = vi.fn(() => Promise.resolve())
        vi.stubGlobal('navigator', { clipboard: { writeText } })

        box.copy()
        await Promise.resolve()
        await Promise.resolve()

        expect(writeText).toHaveBeenCalledWith('ABOS — ব্যাকআপ কোড\n\nAAAAA-BBBBB\nCCCCC-DDDDD\n')
        expect(box.copied).toBe(true)
        vi.unstubAllGlobals()
    })

    it('কপি না গেলে "কপি হয়েছে" বলে না', async () => {
        const box = signinCodes()
        box.$el = holder()
        vi.stubGlobal('navigator', { clipboard: { writeText: () => Promise.reject(new Error('no')) } })

        box.copy()
        await new Promise((r) => setTimeout(r, 0))

        expect(box.copied).toBe(false)
        vi.unstubAllGlobals()
    })
})
