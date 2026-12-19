import { describe, expect, it } from 'vitest'
import { matches, nextSort, orderRows } from './brand-book.js'

const rows = [
    { name: 'pran', rank: 0, items: '40', qty: '900', value: '500000.0000', share: '50.00' },
    { name: 'acme', rank: 1, items: '12', qty: '1200', value: '300000.0000', share: '30.00' },
    { name: 'zeta', rank: 2, items: '12', qty: '15', value: '200000.0000', share: '20.00' },
]

describe('orderRows', () => {
    it('orders figures as numbers, not as text', () => {
        expect(orderRows(rows, 'qty', 'desc').map((r) => r.name)).toEqual(['acme', 'pran', 'zeta'])
        expect(orderRows(rows, 'qty', 'asc').map((r) => r.name)).toEqual(['zeta', 'pran', 'acme'])
    })

    it('keeps the server order for equal figures, whichever way', () => {
        expect(orderRows(rows, 'items', 'desc').map((r) => r.name)).toEqual(['pran', 'acme', 'zeta'])
        expect(orderRows(rows, 'items', 'asc').map((r) => r.name)).toEqual(['acme', 'zeta', 'pran'])
    })

    it('orders names alphabetically and leaves the input alone', () => {
        expect(orderRows(rows, 'name', 'asc').map((r) => r.name)).toEqual(['acme', 'pran', 'zeta'])
        expect(rows.map((r) => r.name)).toEqual(['pran', 'acme', 'zeta'])
    })
})

describe('matches', () => {
    it('finds part of a name, ignoring case and outer spaces', () => {
        expect(matches(rows[0], '  PR ')).toBe(true)
        expect(matches(rows[0], 'ac')).toBe(false)
        expect(matches(rows[0], '')).toBe(true)
    })
})

describe('nextSort', () => {
    it('turns the same column round and starts a new one sensibly', () => {
        expect(nextSort({ key: 'value', dir: 'desc' }, 'value')).toEqual({ key: 'value', dir: 'asc' })
        expect(nextSort({ key: 'value', dir: 'desc' }, 'name')).toEqual({ key: 'name', dir: 'asc' })
        expect(nextSort({ key: 'name', dir: 'asc' }, 'qty')).toEqual({ key: 'qty', dir: 'desc' })
    })
})
