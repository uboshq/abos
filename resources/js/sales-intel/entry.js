/**
 * সেলস ইন্টেলিজেন্সের এন্ট্রি — সেকেন্ডারি (IMS) আর প্রাইমারি (নমুনা v2-এর পর্দা ২ ও ৩, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ── যা করে ────────────────────────────────────────────────────────────
 * - পণ্য ধরে: সারিপ্রতি কার্টন + পিস (গেল, ফেরত, ফ্রি); পিস = কার্টন × কার্টনের মাপ + পিস; টাকা = (গেল − ফেরত) × দর।
 * - মোট টাকায়: গেল, ফেরত, ছাড় — নিট নিজে।
 * - কোন পথ খোলা তা সার্ভার বলে (মালিকের সুইচ); বন্ধ পথে যাওয়া যায় না।
 * ⛔ যোগফল কেবল দেখানোর — সার্ভার আবার হিসাব করে ([[EntryCalculator]])।
 * ⓘ CSP Alpine: হিসাব এখানে মেথডে, Blade-এ কেবল নাম ([[csp-alpine-no-two-statements]])।
 */
import { matchProducts, SHOWN_AT_ONCE } from '../counter/opening-cart.js'

const num = (v) => {
    const n = parseFloat(v)

    return Number.isFinite(n) ? n : 0
}

/** ৪ দশমিকে গোল — float-এর লেজ কাটা */
const r4 = (n) => Math.round(n * 10000) / 10000

/** কার্টন + পিস → পিস */
export function pieces(ctn, pcs, carton) {
    return r4(num(ctn) * (num(carton) || 1) + num(pcs))
}

/** পিস → "9 কা 12 পি" */
export function cartonText(total, carton) {
    const f = num(carton)
    const n = num(total)

    if (f <= 1) {
        return String(n)
    }

    const whole = Math.floor(n / f)

    return whole + ' কা ' + r4(n - whole * f) + ' পি'
}

/**
 * সারির টাকা, ধরন ধরে ([[EntryCalculator]]-এর একই সূত্র):
 *  - সেকেন্ডারি/প্রাইমারি: (গেল − ফেরত) × দর
 *  - ডেলিভারি: (পৌঁছানো − ফেরত) × দর        (নমুনা v3-এর পর্দা ৭)
 *  - ফেরত: পরিমাণ × দর                      (পর্দা ৮)
 */
export function lineAmount(row, kind = 'secondary') {
    const qty = pieces(row.ctn, row.pcs, row.carton)
    const back = pieces(row.rctn, row.rpcs, row.carton)

    if (kind === 'delivery') {
        return r4((pieces(row.ectn, row.epcs, row.carton) - back) * num(row.rate))
    }
    if (kind === 'return') {
        return r4(qty * num(row.rate))
    }

    return r4((qty - back) * num(row.rate))
}

export function money(n) {
    return '৳' + num(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

export default function siEntry() {
    return {
        products: [],
        kind: 'secondary',
        modes: [],
        mode: 'product',
        rows: [],
        term: '',
        gross: '',
        ret: '',
        discount: '',

        init() {
            const data = JSON.parse(this.$el.dataset.siEntry || '{}')
            // ⓘ matchProducts খোঁজে `find`-এ (ছোট হাতের কোড + নাম) — একবারই বানানো
            this.products = (data.products || []).map((p) => ({ ...p, barcode: '', find: (String(p.code) + ' ' + String(p.name)).toLowerCase() }))
            this.kind = data.kind || 'secondary'
            this.modes = data.modes || ['product']
            this.mode = data.mode && this.modes.includes(data.mode) ? data.mode : this.modes[0]
            this.gross = data.gross || ''
            this.ret = data.ret || ''
            this.discount = data.discount || ''
            this.rows = (data.lines || []).map((l) => this.rowFrom(l))
        },

        rowFrom(l) {
            const p = this.products.find((x) => x.id === Number(l.product_id)) || { id: Number(l.product_id), code: '', name: '', carton: 1, rate: l.rate }
            const c = num(p.carton) || 1
            const split = (q) => ({ c: c > 1 ? Math.floor(num(q) / c) : 0, p: c > 1 ? r4(num(q) - Math.floor(num(q) / c) * c) : num(q) })
            const q = split(l.qty)
            const r = split(l.qty_returned)
            const f = split(l.qty_free)
            const e = split(l.qty_reached ?? l.qty)

            return { productId: p.id, code: p.code, name: p.name, carton: c, rate: String(l.rate ?? p.rate), ctn: q.c, pcs: q.p, rctn: r.c, rpcs: r.p, fctn: f.c, fpcs: f.p, ectn: e.c, epcs: e.p, reason: l.reason || '' }
        },
        isDelivery() { return this.kind === 'delivery' },
        isReturn() { return this.kind === 'return' },
        isSale() { return this.kind === 'secondary' || this.kind === 'primary' },

        // ── পথ ───────────────────────────────────────────────
        isMode(m) { return this.mode === m },
        modeOpen(m) { return this.modes.includes(m) },
        modeClosed(m) { return ! this.modes.includes(m) },
        pick(m) { if (this.modes.includes(m)) this.mode = m },
        pickProduct() { this.pick('product') },
        pickValue() { this.pick('value') },
        onProduct() { return this.mode === 'product' },
        onValue() { return this.mode === 'value' },

        // ── পণ্য খোঁজা ────────────────────────────────────────
        get found() {
            return matchProducts(this.products, this.term).slice(0, SHOWN_AT_ONCE)
        },
        hasFound() { return this.term.trim() !== '' && this.found.length > 0 },
        add(p) {
            if (! this.rows.some((r) => r.productId === p.id)) {
                this.rows.push({ productId: p.id, code: p.code, name: p.name, carton: num(p.carton) || 1, rate: String(p.rate), ctn: 0, pcs: 0, rctn: 0, rpcs: 0, fctn: 0, fpcs: 0, ectn: 0, epcs: 0, reason: '' })
            }
            this.term = ''
        },
        addFirst() { if (this.found.length > 0) this.add(this.found[0]) },
        remove(i) { this.rows.splice(i, 1) },

        // ── সারির হিসাব ──────────────────────────────────────
        qtyOf(row) { return pieces(row.ctn, row.pcs, row.carton) },
        returnedOf(row) { return pieces(row.rctn, row.rpcs, row.carton) },
        freeOf(row) { return pieces(row.fctn, row.fpcs, row.carton) },
        soldOf(row) { return r4(this.qtyOf(row) - this.returnedOf(row)) },
        soldText(row) { return this.soldOf(row) + ' পি · ' + cartonText(this.soldOf(row), row.carton) },
        reachedOf(row) { return pieces(row.ectn, row.epcs, row.carton) },
        shortOf(row) { return r4(this.qtyOf(row) - this.reachedOf(row)) },
        shortText(row) { return this.shortOf(row) > 0 ? this.shortOf(row) + ' পি' : '0' },
        amountText(row) { return money(lineAmount(row, this.kind)) },
        rowWrong(row) {
            if (this.kind === 'delivery') return this.reachedOf(row) > this.qtyOf(row) || this.returnedOf(row) > this.reachedOf(row)
            if (this.kind === 'return') return row.reason === ''

            return this.returnedOf(row) > this.qtyOf(row)
        },
        cartonNote(row) { return row.carton > 1 ? 'কার্টনে ' + row.carton : '' },
        lineName(i, field) { return 'lines[' + i + '][' + field + ']' },

        // ── মোট ──────────────────────────────────────────────
        get sums() {
            if (this.mode === 'value') {
                const g = num(this.gross)
                const r = num(this.ret)
                const d = num(this.discount)

                return { gross: g, ret: r, discount: d, net: r4(g - r - d) }
            }
            let g = 0
            let r = 0
            for (const row of this.rows) {
                g += this.qtyOf(row) * num(row.rate)
                if (this.kind === 'delivery') {
                    // ⓘ কম পৌঁছানো আর দোকানে ফেরত — দুটোই বিল থেকে বাদ
                    r += (this.shortOf(row) + this.returnedOf(row)) * num(row.rate)
                } else if (this.kind !== 'return') {
                    r += this.returnedOf(row) * num(row.rate)
                }
            }
            const d = num(this.discount)

            return { gross: r4(g), ret: r4(r), discount: d, net: r4(g - r - d) }
        },
        grossText() { return money(this.sums.gross) },
        returnText() { return money(this.sums.ret) },
        discountText() { return money(this.sums.discount) },
        netText() { return money(this.sums.net) },
        netWrong() { return this.sums.net < 0 || this.rows.some((r) => this.rowWrong(r)) },
        countText() { return this.rows.length + 'টা পণ্য' },
        tabClass(m) { return this.mode === m ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted)' },
        soldClass(row) { return this.rowWrong(row) ? 'text-(--color-danger)' : '' },
        netClass() { return this.netWrong() ? 'text-(--color-danger)' : '' },
        noRows() { return this.mode === 'product' && this.rows.length === 0 },
    }
}
