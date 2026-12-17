import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ s2 পিস বাছাই — "আগে এটা দিন (:days দিন)" কেবল যখন সত্যিই বিক্রিযোগ্য পিস আছে (CO, ১৮ ডিসেম্বর ২০২৬: পিস না থাকলে "(— দিন)" দেখাত)

const counter = (pieces) => {
    const c = pos([], 0, [], true, [], false, { texts: { pieceFifo: 'আগে এটা দিন (:days দিন)' } })
    c.pieceList = pieces

    return c
}

describe('the oldest piece hint', () => {
    it('says nothing when there are no pieces', () => {
        expect(counter([]).pieceFifoText).toBe('')
    })

    it('says nothing when no piece can be sold yet (all in QC)', () => {
        expect(counter([{ number: 'A1', sellable: false, days: 40 }]).pieceFifoText).toBe('')
    })

    it('names the days of the first sellable piece, not the first in the list', () => {
        const c = counter([{ number: 'Q1', sellable: false, days: 90 }, { number: 'S1', sellable: true, days: 12 }, { number: 'S2', sellable: true, days: 3 }])
        expect(c.pieceFifoText).toBe('আগে এটা দিন (12 দিন)')
    })

    it('shows a dash when the piece has no date', () => {
        expect(counter([{ number: 'S1', sellable: true, days: null }]).pieceFifoText).toBe('আগে এটা দিন (— দিন)')
    })
})
