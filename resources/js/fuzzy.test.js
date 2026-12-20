import { describe, expect, it } from 'vitest'
import { closeness, distance, nearest } from './fuzzy.js'

/*
 * ⭐ বানান ভুলেও কাছাকাছি পণ্য (মালিক, ২১ ডিসেম্বর ২০২৬; [[fuzzy.js]])।
 */

const items = [
    { name: 'Biscotime Sweet Toast 16 gm' },
    { name: 'Samsung Galaxy A05s' },
    { name: 'Baseus PicoGo 10000mAh' },
    { name: 'বিস্কুট মিল্ক' },
]

describe('বানান ভুলেও খুঁজে পাওয়া', () => {
    it('দূরত্ব — এক অক্ষর বদল = ১', () => {
        expect(distance('samsung', 'samsang')).toBe(1)
    })

    it('ভুল বানান "samsang galaxi" — Samsung Galaxy আসে', () => {
        expect(nearest(items, 'samsang galaxi', (i) => i.name).map((i) => i.name)).toContain('Samsung Galaxy A05s')
    })

    it('"biscotim" (শেষ অক্ষর বাদ) আর "bascus" — ঠিক পণ্য', () => {
        expect(nearest(items, 'biscotim', (i) => i.name)[0].name).toBe('Biscotime Sweet Toast 16 gm')
        expect(nearest(items, 'bascus pico', (i) => i.name)[0].name).toBe('Baseus PicoGo 10000mAh')
    })

    it('বাংলাতেও — "বিস্কুত"', () => {
        expect(nearest(items, 'বিস্কুত', (i) => i.name)[0].name).toBe('বিস্কুট মিল্ক')
    })

    it('একদম অন্য কিছু — কোনো পরামর্শ নয়; দুই অক্ষরে নয়', () => {
        expect(nearest(items, 'refrigerator', (i) => i.name)).toEqual([])
        expect(nearest(items, 'sa', (i) => i.name)).toEqual([])
        expect(closeness('', 'x')).toBe(0)
    })
})
