import { afterEach, describe, expect, it, vi } from 'vitest'
import { DRAWER_KICK, kickDrawer, readWeight, weighOnce } from './pos-devices.js'

// ⭐ কাউন্টারের যন্ত্র — Ctrl+D ড্রয়ার (ESC/POS) আর Alt+W ওজনের মেশিন (Web Serial)।

describe('ওজনের মেশিনের লেখা পড়া', () => {
    it('সাধারণ মেশিনের লাইন থেকে কেজি, ৩ ঘর', () => {
        expect(readWeight('ST,GS,+  1.250kg')).toBe(1.25)
        expect(readWeight('  1.250 kg')).toBe(1.25)
        expect(readWeight('W:001.250')).toBe(1.25)
        expect(readWeight('0.3456')).toBe(0.346)
    })

    it('গ্রাম হলে কেজিতে', () => {
        expect(readWeight('750 g')).toBe(0.75)
    })

    it('দোলায়মান (US), খালি, শূন্য বা অক্ষর — কিছুই নয়', () => {
        expect(readWeight('US,GS,+  1.250kg')).toBeNull()
        expect(readWeight('')).toBeNull()
        expect(readWeight(null)).toBeNull()
        expect(readWeight('0.000 kg')).toBeNull()
        expect(readWeight('abc')).toBeNull()
    })
})

describe('ড্রয়ার খোলার কমান্ড', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('ESC p 0 25 250 — পাঁচ বাইট, বদলানো যায় না', () => {
        expect([...DRAWER_KICK]).toEqual([27, 112, 0, 25, 250])
        expect(Object.isFrozen(DRAWER_KICK)).toBe(true)
    })

    it('প্রিন্টারে ঠিক ওই বাইট যায়, তারপর পোর্ট বন্ধ', async () => {
        const written = []
        const port = {
            open: vi.fn(async () => {}),
            close: vi.fn(async () => {}),
            writable: { getWriter: () => ({ write: async (b) => written.push([...b]), releaseLock: () => {} }) },
        }
        vi.stubGlobal('navigator', { serial: { getPorts: async () => [port], requestPort: async () => port } })

        await kickDrawer(9600)

        expect(port.open).toHaveBeenCalledWith({ baudRate: 9600 })
        expect(written).toEqual([[27, 112, 0, 25, 250]])
        expect(port.close).toHaveBeenCalled()
    })

    it('Web Serial না থাকলে ভুল ছোড়ে — পর্দা হাতে খোলার কথা বলে', async () => {
        vi.stubGlobal('navigator', {})

        await expect(kickDrawer()).rejects.toThrow('no-serial')
    })
})

describe('মেশিন থেকে একবার পড়া', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('দোলায়মান লাইন বাদ দিয়ে প্রথম স্থির ওজন', async () => {
        const chunks = ['US,GS,+  1.1', '00kg\r\nST,GS,+  1.250kg\r\n']
        const enc = new TextEncoder()
        const port = {
            open: async () => {},
            close: vi.fn(async () => {}),
            readable: {
                getReader: () => ({
                    read: async () => (chunks.length ? { value: enc.encode(chunks.shift()), done: false } : { value: undefined, done: true }),
                    cancel: async () => {},
                    releaseLock: () => {},
                }),
            },
        }
        vi.stubGlobal('navigator', { serial: { getPorts: async () => [port] } })

        await expect(weighOnce(9600, 1000)).resolves.toBe(1.25)
        expect(port.close).toHaveBeenCalled()
    })
})
