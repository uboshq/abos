import { describe, expect, it } from 'vitest'
import { closesOnScroll } from './row-menu-scroll.js'

// ⓘ সারির ⋮ মেনু — ফোনে খুলেই বন্ধ হত (MRG, ২০ ডিসেম্বর ২০২৬): মেনু দেখা দেওয়ার মুহূর্তে পাতার নড়াচড়াহীন scroll ইভেন্ট
describe('row menu and scrolling', () => {
    it('stays open on a page scroll event that did not move the page', () => {
        expect(closesOnScroll({ target: 'page', inMenu: false, openedAt: 13, now: 13 })).toBe(false)
        expect(closesOnScroll({ target: 'page', inMenu: false, openedAt: 13, now: 15 })).toBe(false)
    })

    it('closes when the page really scrolled — the fixed menu would float away from its row', () => {
        expect(closesOnScroll({ target: 'page', inMenu: false, openedAt: 13, now: 60 })).toBe(true)
        expect(closesOnScroll({ target: 'page', inMenu: false, openedAt: 300, now: 0 })).toBe(true)
    })

    it('closes when a table scroller moves, but not when the long menu scrolls inside itself', () => {
        expect(closesOnScroll({ target: 'element', inMenu: false, openedAt: 0, now: 0 })).toBe(true)
        expect(closesOnScroll({ target: 'element', inMenu: true, openedAt: 0, now: 0 })).toBe(false)
    })
})
