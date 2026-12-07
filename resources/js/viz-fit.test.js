import { describe, expect, it } from 'vitest'
import { VIZ_MAX, VIZ_MIN, vizHeight } from './viz-fit.js'

/*
 * ⭐ নমুনার হিসাব (dashboards-8-charts-7-dec): ১৯২০×১০৮০-এ চার কলাম তিন সারি, খাড়া ১০৮০×১৯২০-এ দুই কলাম ছয় সারি — সব এক পর্দায়।
 */
describe('vizHeight', () => {
    it('fits three rows of four on a 1080 screen', () => {
        const h = vizHeight({ top: 110, viewport: 1080, cols: 4, cards: 12 })
        expect(h).toBe(Math.floor((1080 - 110 - 14 - 2 * 14) / 3))
        expect(110 + 3 * h + 2 * 14).toBeLessThanOrEqual(1080)
    })

    it('fits six rows of two on a portrait 1920 screen', () => {
        const h = vizHeight({ top: 110, viewport: 1920, cols: 2, cards: 12 })
        expect(110 + 6 * h + 5 * 14).toBeLessThanOrEqual(1920)
    })

    it('leaves room for a bar pinned to the bottom', () => {
        const free = vizHeight({ top: 110, viewport: 1080, cols: 4, cards: 12 })
        const barred = vizHeight({ top: 110, viewport: 1080, reserve: 36, cols: 4, cards: 12 })
        expect(barred).toBeLessThan(free)
    })

    it('never squeezes below the floor or grows past the ceiling', () => {
        expect(vizHeight({ top: 110, viewport: 600, cols: 4, cards: 12 })).toBe(VIZ_MIN)
        expect(vizHeight({ top: 110, viewport: 3000, cols: 4, cards: 12 })).toBe(VIZ_MAX)
    })

    it('does nothing on a one-column phone', () => {
        expect(vizHeight({ top: 110, viewport: 800, cols: 1, cards: 12 })).toBeNull()
    })

    it('counts only the rows the board has when it holds fewer than twelve', () => {
        const eight = vizHeight({ top: 110, viewport: 1080, cols: 4, cards: 8 })
        expect(eight).toBe(Math.min(VIZ_MAX, Math.floor((1080 - 110 - 14 - 14) / 2)))
    })
})
