/*
 * Stock by brand — the inventory dashboard's brand book (owner, 20 Dec 2026; [[inventory::dashboard.board-brands]]).
 *
 * The rows are drawn by the server (every brand, richest first); this only orders, filters and switches the treemap's
 * Top-N. Ordering reads the figures as numbers for comparing only — every amount shown is the server's own text.
 * The rules sit in plain functions (orderRows, matches) so brand-book.test.js can check them without a browser.
 */

const NUMERIC = ['items', 'qty', 'value', 'share']

/**
 * @param {Array<{name: string, rank: number, items?: string, qty?: string, value?: string, share?: string}>} rows
 * @param {string} key  name | items | qty | value | share
 * @param {'asc'|'desc'} dir
 */
export function orderRows (rows, key, dir) {
    const sign = dir === 'asc' ? 1 : -1

    return [...rows].sort((a, b) => {
        if (! NUMERIC.includes(key)) {
            return sign * a.name.localeCompare(b.name) || a.rank - b.rank
        }

        const d = (Number.parseFloat(a[key]) || 0) - (Number.parseFloat(b[key]) || 0)

        // equal figures keep the server's order (richest first), whichever way the column is turned
        return d !== 0 ? sign * d : a.rank - b.rank
    })
}

/** A row shows when its name holds the typed words (case and outer spaces ignored). */
export function matches (row, query) {
    const q = String(query ?? '').trim().toLowerCase()

    return q === '' || row.name.includes(q)
}

/** The next sort after a header press: the same column turns round; a new one starts A→Z for names, largest first for figures. */
export function nextSort (current, key) {
    if (current.key === key) {
        return { key, dir: current.dir === 'asc' ? 'desc' : 'asc' }
    }

    return { key, dir: NUMERIC.includes(key) ? 'desc' : 'asc' }
}

export function brandBook () {
    return {
        q: '',
        key: 'value',
        dir: 'desc',
        top: 20,
        rows: [],

        init () {
            const body = this.$refs.body

            if (! body) {
                return
            }

            this.rows = [...body.querySelectorAll('tr[data-brand]')].map((el) => ({
                el,
                name: el.dataset.name ?? '',
                rank: Number(el.dataset.rank),
                items: el.dataset.items,
                qty: el.dataset.qty,
                value: el.dataset.value,
                share: el.dataset.share,
            }))

            const pressed = this.$root.querySelector('[data-top][aria-pressed="true"]')
            this.top = Number(pressed?.dataset.top ?? 20)
        },

        search (event) {
            this.q = event.target.value
            this.paint()
        },

        sortBy (event) {
            const next = nextSort({ key: this.key, dir: this.dir }, event.currentTarget.dataset.sortKey)
            this.key = next.key
            this.dir = next.dir
            this.paint()
        },

        openBox (event) {
            const href = event.currentTarget.dataset.href

            if (href) {
                window.location.assign(href)
            }
        },

        pickTop (event) {
            this.top = Number(event.currentTarget.dataset.top)
            this.paint()
        },

        paint () {
            const body = this.$refs.body
            let shown = 0

            for (const row of orderRows(this.rows, this.key, this.dir)) {
                const on = matches(row, this.q)
                row.el.hidden = ! on
                row.el.classList.toggle('is-other', row.rank >= this.top)
                shown += on ? 1 : 0
                body.appendChild(row.el)
            }

            for (const th of this.$root.querySelectorAll('th[data-sort-col]')) {
                th.setAttribute('aria-sort', th.dataset.sortCol === this.key ? (this.dir === 'asc' ? 'ascending' : 'descending') : 'none')
            }

            for (const tree of this.$root.querySelectorAll('[data-tree-top]')) {
                tree.hidden = Number(tree.dataset.treeTop) !== this.top
            }

            for (const button of this.$root.querySelectorAll('[data-top]')) {
                button.setAttribute('aria-pressed', String(Number(button.dataset.top) === this.top))
            }

            if (this.$refs.none) {
                this.$refs.none.hidden = shown > 0
            }

            if (this.$refs.shown) {
                this.$refs.shown.textContent = this.$refs.shown.dataset.template.replace(':shown', String(shown)).replace(':all', String(this.rows.length))
            }
        },
    }
}
