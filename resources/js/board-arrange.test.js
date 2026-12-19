// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { arrangeBoards, BOARD_ORDERS, focusScrollingBoxes, OWN_LOOKS } from './board-arrange.js'

/* ⭐ ড্যাশবোর্ডের প্রথম পর্দায় গ্রাফ, বাকি নিচে, কেউ হারায় না (মালিক, ২০ নভেম্বর ২০২৬, নমুনা 5gynumii "ok") */
const ORDERS = {
    'data-x-board': { first: 1, rows: [['x-chart-a', 'x-chart-b'], ['x-list'], ['x-problems']] },
}

function board (ui) {
    document.documentElement.dataset.ui = ui
    document.body.innerHTML = `
        <main><div data-sections>
            <div data-x-board><section data-x-problems>Problems</section><section data-x-list>List</section></div>
            <div><section data-x-chart-b>Chart B</section><section data-x-new>Brand new box</section><section data-x-chart-a>Chart A</section></div>
        </div></main>`
}

const order = () => [...document.querySelectorAll('[data-board-row] > section')].map(s => s.textContent)

describe('arrangeBoards', () => {
    it('puts the chart row first, the rest below and the problem centre last', () => {
        board('rose')
        const res = arrangeBoards(document, { 'data-x-board': ORDERS['data-x-board'] })

        expect(order()).toEqual(['Chart A', 'Chart B', 'List', 'Brand new box', 'Problems'])
        expect(document.querySelector('[data-board-row="1"]').hasAttribute('data-board-first')).toBe(true)
        expect(res.placed).toBe(res.boxes)
    })

    it('never loses a box: one the order does not name sits just before the last row', () => {
        board('rose')
        arrangeBoards(document, ORDERS)

        expect(document.querySelectorAll('section').length).toBe(5)
        expect(document.querySelector('[data-board-row="rest"]').textContent).toContain('Brand new box')
    })

    it('runs once, in every own look, and leaves the copied looks as they were', () => {
        for (const ui of OWN_LOOKS) {
            board(ui)
            expect(arrangeBoards(document, ORDERS)).not.toBeNull()
            expect(arrangeBoards(document, ORDERS)).toBeNull()
        }

        for (const ui of ['dynamic', 'tiles', 'apps', 'redwood']) {
            board(ui)
            expect(arrangeBoards(document, ORDERS)).toBeNull()
            expect(document.querySelector('[data-board-row]')).toBeNull()
        }
    })
})

/* ⭐ ৭ ডিসেম্বর ২০২৬ (নমুনা dashboards-8-charts): প্রথম পর্দায় বারোটা — তিন সারি, সারিতে চারটা সমান কার্ড */
describe('finance board', () => {
    const keys = ['fin-receivable', 'fin-payable', 'fin-ratios', 'fin-cycle', 'fin-loans', 'fin-fund-trend', 'fin-calendar',
        'fin-margins', 'fin-banks', 'fin-owners', 'fund', 'fund-news', 'fin-forecast', 'fin-cash-flow', 'fin-wc', 'fin-budget',
        'fin-cheques', 'fin-fdr', 'fin-health', 'fin-flows']

    function finance () {
        document.documentElement.dataset.ui = 'rose'
        document.body.innerHTML = '<main><div><div data-fin-board-position>'
            + keys.map(k => `<section data-${k}>${k}</section>`).join('') + '</div></div></main>'
    }

    it('opens on three rows of four equal cards, and loses no box', () => {
        finance()
        const res = arrangeBoards(document, BOARD_ORDERS)
        const first = [...document.querySelectorAll('[data-board-first]')]

        expect(first).toHaveLength(3)
        for (const row of first) {
            expect(row.children).toHaveLength(4)
            expect(row.style.gridTemplateColumns).toBe('repeat(4, minmax(0, 1fr))')
            expect(row.hasAttribute('data-board-equal')).toBe(true)
        }
        expect(first.map(r => [...r.children].map(s => s.textContent))).toEqual([
            ['fin-receivable', 'fin-payable', 'fin-ratios', 'fin-cycle'],
            ['fin-fund-trend', 'fin-health', 'fin-margins', 'fin-banks'],
            ['fin-forecast', 'fin-cash-flow', 'fin-wc', 'fin-owners'],
        ])
        expect(res.placed).toBe(keys.length)
        expect(document.querySelectorAll('[data-board-row] > section')).toHaveLength(keys.length)
        expect(document.querySelector('[data-board-row="rest"]')).toBeNull()
    })

    it('rows below the first screen keep their own heights', () => {
        finance()
        arrangeBoards(document, BOARD_ORDERS)

        expect(document.querySelectorAll('[data-board-equal]')).toHaveLength(3)
    })
})

/* ⭐ মজুদ আর বিক্রয় — প্রথম পর্দায় তিন সারি, সারিতে চারটা সমান কার্ড; সমস্যা কেন্দ্র সবার শেষে, কোনো বক্স হারায় না (মালিক, ৭ ডিসেম্বর ২০২৬) */
describe.each([
    ['data-inv-board-trend', 'inv-problems', [['inv-trend', 'inv-wh', 'inv-cover', 'inv-roll'], ['inv-category', 'inv-ageing', 'inv-daily-flow', 'inv-health'], ['inv-abc', 'inv-grn', 'inv-count', 'inv-otif']], 'inv-brand-book'],
    ['data-sales-board-profit', 'sales-problems', [['sales-ladder', 'sales-target', 'sales-path', 'sales-branches'], ['sales-brands', 'sales-pareto', 'sales-pvm', 'sales-o2c'], ['sales-channels', 'sales-retention', 'sales-cei', 'sales-returns']], 'sales-problems'],
])('%s', (mark, problems, firstRows, last) => {
    const keys = BOARD_ORDERS[mark].rows.flatMap(r => (Array.isArray(r) ? r : r.keys))

    function page () {
        document.documentElement.dataset.ui = 'rose'
        // ⓘ সার্ভারের ক্রমের মতো — সমস্যা কেন্দ্র প্রথমে আঁকা
        const order = [problems, ...keys.filter(k => k !== problems)]
        document.body.innerHTML = `<main><div><div ${mark}>`
            + order.map(k => `<section data-${k}>${k}</section>`).join('') + '</div></div></main>'
    }

    it('opens on three rows of four equal cards, the problem centre at the end (inventory: its brand book below it), no box lost', () => {
        page()
        const res = arrangeBoards(document, BOARD_ORDERS)
        const first = [...document.querySelectorAll('[data-board-first]')]

        expect(first).toHaveLength(3)
        for (const row of first) {
            expect(row.children).toHaveLength(4)
            expect(row.style.gridTemplateColumns).toBe('repeat(4, minmax(0, 1fr))')
            expect(row.hasAttribute('data-board-equal')).toBe(true)
        }
        expect(first.map(r => [...r.children].map(s => s.textContent))).toEqual(firstRows)
        expect(document.querySelectorAll('[data-board-equal]')).toHaveLength(3)

        const placed = [...document.querySelectorAll('[data-board-row] > section')].map(s => s.textContent)
        expect(placed).toHaveLength(keys.length)
        // the inventory board ends on its brand book (owner, 20 Dec 2026), the problem centre right above it
        expect(placed.at(-1)).toBe(last)
        expect(placed.at(last === problems ? -1 : -2)).toBe(problems)
        expect(res.placed).toBe(keys.length)
    })
})

/* ⭐ ভেতরে সরা বক্স কিবোর্ডে ধরা দেয়, না সরলে বাড়তি Tab-থামা নয় (axe scrollable-region-focusable, ৮ ডিসেম্বর ২০২৬) */
describe('focusScrollingBoxes', () => {
    const size = (el, scroll, client, wide = 0) => {
        Object.defineProperty(el, 'scrollHeight', { configurable: true, value: scroll })
        Object.defineProperty(el, 'clientHeight', { configurable: true, value: client })
        Object.defineProperty(el, 'scrollWidth', { configurable: true, value: 300 + wide })
        Object.defineProperty(el, 'clientWidth', { configurable: true, value: 300 })
    }

    it('gives Tab to a box that spills, takes it back when it no longer spills, and leaves its own tabindex alone', () => {
        document.body.innerHTML = '<main><div data-board-equal><section id="long"></section><section id="short"></section>'
            + '<section id="own" tabindex="-1"></section></div><div data-board-row="rest"><section id="below"></section></div></main>'
        const [long, short, own, below] = ['long', 'short', 'own', 'below'].map(id => document.getElementById(id))
        size(long, 900, 418); size(short, 300, 418); size(own, 900, 418); size(below, 900, 418)

        focusScrollingBoxes(document)
        expect(long.getAttribute('tabindex')).toBe('0')
        expect(short.hasAttribute('tabindex')).toBe(false)
        expect(own.getAttribute('tabindex')).toBe('-1')
        expect(below.hasAttribute('tabindex')).toBe(false)

        size(long, 400, 418)
        focusScrollingBoxes(document)
        expect(long.hasAttribute('tabindex')).toBe(false)
        expect(long.hasAttribute('data-board-scroll')).toBe(false)

        // ⓘ পাশে উপচে পড়লেও (চওড়া সারণি)
        size(short, 300, 418, 120)
        focusScrollingBoxes(document)
        expect(short.getAttribute('tabindex')).toBe('0')

        // ⓘ এক পিক্সেল পাশে উপচালেও — axe তাকে স্ক্রলের ঘর ধরে (demo ৮ ডিসেম্বর, data-inv-health 172 > 171)
        size(long, 300, 418, 1)
        focusScrollingBoxes(document)
        expect(long.getAttribute('tabindex')).toBe('0')
    })

    it('also gives Tab to a wide list marked data-board-scroll-x when it spills sideways on a phone, and only then', () => {
        document.body.innerHTML = '<main><div data-board-row="rest"><section id="wide" data-board-scroll-x></section>'
            + '<section id="plain"></section></div></main>'
        const [wide, plain] = ['wide', 'plain'].map(id => document.getElementById(id))
        size(wide, 300, 300, 287); size(plain, 300, 300, 287)

        focusScrollingBoxes(document)
        expect(wide.getAttribute('tabindex')).toBe('0')
        expect(plain.hasAttribute('tabindex')).toBe(false)

        size(wide, 300, 300, 0)
        focusScrollingBoxes(document)
        expect(wide.hasAttribute('tabindex')).toBe(false)
    })

    it('gives Tab to a list table that scrolls sideways on a narrow screen (axe, demo 8 Dec: backup 1440, notification 768)', () => {
        document.body.innerHTML = '<main><div class="table-responsive" id="list" data-list-part="table"><table></table></div></main>'
        const list = document.getElementById('list')
        size(list, 300, 300, 40)
        focusScrollingBoxes(document)
        expect(list.getAttribute('tabindex')).toBe('0')

        size(list, 300, 300, 0)
        focusScrollingBoxes(document)
        expect(list.hasAttribute('tabindex')).toBe(false)
    })
})
