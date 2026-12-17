import { describe, expect, it } from 'vitest'
import { readFileSync, readdirSync } from 'node:fs'
import { join, relative } from 'node:path'
import { parseAst } from 'rolldown/parseAst'

/*
 * ⭐ একটা Alpine উপাদানে (অবজেক্টে) একই নাম দুবার থাকলে পরেরটা নীরবে আগেরটাকে মুছে দেয় — কেউ টের পায় না।
 * ⓘ ১৮ ডিসেম্বর ২০২৬: s3-এর setCheck(k, v) আর s4-এর setCheck(key, answer) pos.js-এ একসাথে বসে গিয়েছিল — পুরনো কেনার
 *   ১২টা উত্তর বদলের ঘরে যাচ্ছিল, পর্দা ঠিক দেখাচ্ছিল (CO মেলানোর সময় ধরে)। এই পরীক্ষা resources/js-এর প্রতিটা অবজেক্টে
 *   একই নাম দ্বিতীয়বার খোঁজে (get + set জোড়া চলে)।
 */
const root = join(__dirname, '..', '..')

function files(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const p = join(dir, e.name)
        if (e.isDirectory()) return files(p)
        return /\.js$/.test(e.name) && !/\.test\.js$/.test(e.name) ? [p] : []
    })
}

function twice(path) {
    const src = readFileSync(path, 'utf8')
    const line = (o) => src.slice(0, o).split('\n').length
    const found = []
    const walk = (n) => {
        if (!n || typeof n !== 'object') return
        if (Array.isArray(n)) return n.forEach(walk)
        if (n.type === 'ObjectExpression') {
            const seen = new Map()
            for (const p of n.properties) {
                if (p.type !== 'Property' || p.computed) continue
                const k = p.key.name ?? p.key.value
                const kind = p.kind === 'get' || p.kind === 'set' ? p.kind : 'v'
                const prev = seen.get(k)
                const pair = prev && prev.kinds.size === 1 && ((prev.kinds.has('get') && kind === 'set') || (prev.kinds.has('set') && kind === 'get'))
                if (prev && !pair) found.push(`${relative(root, path)}:${line(p.start)} "${k}" (আগে ${line(prev.start)}-এ)`)
                seen.set(k, { start: p.start, kinds: new Set([...(prev?.kinds ?? []), kind]) })
            }
        }
        for (const v of Object.values(n)) if (v && typeof v === 'object') walk(v)
    }
    walk(parseAst(src, { lang: 'js' }))
    return found
}

describe('একই উপাদানে একই নাম দুবার নয়', () => {
    it('resources/js-এর কোনো অবজেক্টে একটা নাম দুবার নেই', () => {
        expect(files(join(root, 'resources', 'js')).flatMap(twice)).toEqual([])
    })

    it('পাহারাটা নিজে কাজ করে — পুরনো setCheck-এর মতো দুবার ধরে', async () => {
        const { writeFileSync, mkdtempSync, rmSync } = await import('node:fs')
        const { tmpdir } = await import('node:os')
        const dir = mkdtempSync(join(tmpdir(), 'twice-'))
        const p = join(dir, 'x.js')
        writeFileSync(p, 'export const c = { setCheck(k, v) {}, get on() { return 1 }, set on(v) {}, setCheck(key, answer) {} }\n')
        try {
            expect(twice(p)).toHaveLength(1)
        } finally {
            rmSync(dir, { recursive: true, force: true })
        }
    })
})
