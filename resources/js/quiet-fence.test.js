// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { quietFence } from './quiet-fence.js'

// ⭐ Chrome-এর Fenced Frame সতর্কতা — getter না ডেকে `fence` = null (৮ ডিসেম্বর ২০২৬)
describe('quietFence', () => {
    const withFenceGetter = () => {
        const reads = { n: 0 }
        const global = {}
        Object.defineProperty(global, 'fence', {
            get () { reads.n++; return null },
            enumerable: true,
            configurable: true,
        })

        return { global, reads }
    }

    it('replaces the getter with the same value, null, without ever calling it', () => {
        const { global, reads } = withFenceGetter()

        expect(quietFence(global)).toBe(true)
        expect(reads.n).toBe(0)
        expect(global.fence).toBe(null)
        expect(reads.n).toBe(0)
        expect(Object.getOwnPropertyDescriptor(global, 'fence').get).toBeUndefined()
        expect(Object.getOwnPropertyNames(global)).toContain('fence')
    })

    it('leaves a browser without the API alone', () => {
        const global = {}

        expect(quietFence(global)).toBe(false)
        expect('fence' in global).toBe(false)
    })

    it('leaves a plain value alone (no getter, nothing to quiet)', () => {
        const global = { fence: 'kept' }

        expect(quietFence(global)).toBe(false)
        expect(global.fence).toBe('kept')
    })

    it('leaves a locked getter alone instead of throwing', () => {
        const global = {}
        Object.defineProperty(global, 'fence', { get: () => null, configurable: false })

        expect(quietFence(global)).toBe(false)
    })

    it('is imported by app.js before Alpine, or Alpine reads the getter first', () => {
        // ⓘ happy-dom-এ import.meta.url ফাইলের ঠিকানা নয় — পথ রিপোর গোড়া থেকে
        const lines = readFileSync(join(process.cwd(), 'resources/js/app.js'), 'utf8')
            .split('\n').filter((l) => /^import\b/.test(l))

        expect(lines[0]).toBe("import './quiet-fence.js'")
        expect(lines.findIndex((l) => l.includes('@alpinejs/csp'))).toBeGreaterThan(0)
    })
})
