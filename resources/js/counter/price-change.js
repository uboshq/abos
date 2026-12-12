/**
 * ⭐ দাম বদল — মালিকের "ওকে" দেওয়া নমুনা `দাম-বদল-নমুনা.html` (12 Dec 2026; [[PriceChangeController::create()]])।
 *
 * - পণ্যের সারি: কেনা দাম, আগের দাম, নতুন দাম (ঘরে সরাসরি লেখা যায়, কমাসহ), বদল, লাভ। হলুদ = বদলাচ্ছে।
 * - একসাথে: বাছাই করা সারিতে বাড়ান/কমান — % বা ৳ — আর গোল করা (৳1, ৳10, শেষে 9)। "আগের দামে ফেরান"।
 * - খসড়া এই কম্পিউটারেই (localStorage) — পাতা বন্ধ হলেও বদলগুলো থাকে; পাঠালে মোছে।
 * ⓘ দাম বসে কেবল অনুমোদনে, সার্ভারে ([[PriceChanges]]); এখানে কেবল চাওয়া লেখা।
 * ⛔ লাইভ চলে @alpinejs/csp-এ — পাতার বাঁধনে কেবল ডাক আর সরল পথ; জোড়া লেখা, তীর-ফাংশন, গ্লোবাল সব এখানে method-এ।
 */

const PAGE = 100

/** "24,999" / "৳ 1,450" → 24999; ফাঁকা বা ভুল → null */
export function readPrice(text) {
    const clean = String(text ?? '').replace(/[,\s৳]/g, '')
    if (!/^\d+(\.\d{1,4})?$/.test(clean)) return null
    const v = Number(clean)
    return v > 0 ? v : null
}

/** গোল করা — '1' পূর্ণ টাকায়, '10' দশে, '9' শেষে 9 (…99), কমপক্ষে 9 */
export function roundPrice(value, mode) {
    if (mode === '10') return Math.round(value / 10) * 10
    if (mode === '9') return Math.max(9, Math.round((value + 1) / 10) * 10 - 1)
    return Math.round(value)
}

/** বাছাই করা সারিতে একসাথে — নতুন দাম, কমপক্ষে ৳1 */
export function shifted(old, { up, pct, by, round }) {
    const d = pct ? (old * by) / 100 : by
    return Math.max(1, roundPrice(old + (up ? d : -d), round))
}

export default function priceChange({ products, max, draftKey, texts }) {
    return {
        rows: products.map((p) => ({
            id: p.id, code: p.code, barcode: p.barcode, name: p.name, category: p.category, brand: p.brand,
            cost: p.cost === null ? null : Number(p.cost), old: Number(p.price), nw: String(Number(p.price)), sel: false,
        })),
        max,
        q: '',
        cat: '',
        brand: '',
        dir: 'up',
        unit: 'pct',
        by: '5',
        round: '10',
        reason: '',
        reasonBad: false,
        limit: PAGE,

        init() {
            this.load()
        },

        // ── খোঁজা আর ছাঁকা ───────────────────────────────────────────────
        get visible() {
            const q = this.q.trim().toLowerCase()
            return this.rows.filter((r) => (!q || r.name.toLowerCase().includes(q) || r.code.toLowerCase().includes(q) || r.barcode.includes(q))
                && (!this.cat || r.category === this.cat) && (!this.brand || r.brand === this.brand))
        },
        get shownRows() {
            return this.visible.slice(0, this.limit)
        },
        get more() {
            return this.visible.length > this.limit
        },
        showMore() {
            this.limit += PAGE
        },
        get categories() {
            return [...new Set(this.rows.map((r) => r.category).filter(Boolean))].sort()
        },
        get brands() {
            return [...new Set(this.rows.map((r) => r.brand).filter(Boolean))].sort()
        },
        shownText() {
            return texts.shown.replace(':shown', this.visible.length).replace(':all', this.rows.length)
        },

        // ── বাছাই ────────────────────────────────────────────────────────
        get pickedCount() {
            return this.rows.filter((r) => r.sel).length
        },
        pickedText() {
            return texts.picked.replace(':n', this.pickedCount)
        },
        toggle(r) {
            r.sel = !r.sel
        },
        get allPicked() {
            const v = this.visible
            return v.length > 0 && v.every((r) => r.sel)
        },
        toggleAll() {
            const on = !this.allPicked
            this.visible.forEach((r) => { r.sel = on })
        },
        setDir(d) {
            this.dir = d
        },
        setUnit(u) {
            this.unit = u
        },
        segClass(on) {
            return on ? 'on' : ''
        },
        dirClass(d) {
            return this.segClass(this.dir === d)
        },
        unitClass(u) {
            return this.segClass(this.unit === u)
        },

        // ── একসাথে বসানো, ফেরানো ─────────────────────────────────────────
        applyPicked() {
            const by = Number(String(this.by).replace(/[,\s৳%]/g, ''))
            if (!Number.isFinite(by) || by <= 0) return
            const opts = { up: this.dir === 'up', pct: this.unit === 'pct', by, round: this.round }
            this.rows.forEach((r) => {
                if (r.sel) r.nw = String(shifted(r.old, opts))
            })
            this.save()
        },
        resetPrices() {
            const any = this.pickedCount > 0
            this.rows.forEach((r) => {
                if (r.sel || !any) r.nw = String(r.old)
            })
            this.save()
        },

        // ── এক সারির হিসাব ───────────────────────────────────────────────
        price(r) {
            return readPrice(r.nw)
        },
        isChanged(r) {
            const p = this.price(r)
            return p !== null && p !== r.old
        },
        isBad(r) {
            return String(r.nw).trim() !== '' && this.price(r) === null
        },
        rowClass(r) {
            return this.isChanged(r) ? 'ch' : ''
        },
        npClass(r) {
            return this.isBad(r) ? 'np num bad' : (this.isChanged(r) ? 'np num ch' : 'np num')
        },
        tk(v) {
            return '৳' + Math.round(v).toLocaleString('en-IN')
        },
        costText(r) {
            return r.cost === null ? '—' : this.tk(r.cost)
        },
        oldText(r) {
            return this.tk(r.old)
        },
        deltaText(r) {
            if (!this.isChanged(r)) return '—'
            const d = this.price(r) - r.old
            const sign = d > 0 ? '+' : '−'
            const pct = r.old ? Math.abs((d / r.old) * 100).toFixed(1) : '0.0'
            return sign + this.tk(Math.abs(d)) + ' · ' + sign + pct + '%'
        },
        deltaClass(r) {
            if (!this.isChanged(r)) return 'dl muted'
            return this.price(r) > r.old ? 'dl up' : 'dl down'
        },
        belowCost(r) {
            const p = this.price(r) ?? r.old
            return r.cost !== null && p < r.cost
        },
        marginText(r) {
            if (r.cost === null || !r.cost) return '—'
            const p = this.price(r) ?? r.old
            return (((p - r.cost) / r.cost) * 100).toFixed(1) + '%' + (this.belowCost(r) ? ' ⚠' : '')
        },
        marginClass(r) {
            return this.belowCost(r) ? 'dl down' : 'dl up'
        },
        initials(r) {
            return r.name.slice(0, 2).toUpperCase()
        },
        avatarStyle(r) {
            let h = 0
            for (const ch of r.brand || r.name) h = (h * 31 + ch.charCodeAt(0)) % 360
            return 'background:hsl(' + h + ' 55% 42%)'
        },

        // ── কাগজের সারাংশ ────────────────────────────────────────────────
        get changed() {
            return this.rows.filter((r) => this.isChanged(r))
        },
        changedText() {
            return texts.nProducts.replace(':n', this.changed.length)
        },
        get upCount() {
            return this.changed.filter((r) => this.price(r) > r.old).length
        },
        get downCount() {
            return this.changed.filter((r) => this.price(r) < r.old).length
        },
        get lossCount() {
            return this.changed.filter((r) => this.belowCost(r)).length
        },
        limitText() {
            return this.changed.length + ' / ' + this.max
        },
        limitStyle() {
            return 'width:' + Math.min(100, (this.changed.length / this.max) * 100) + '%'
        },
        limClass() {
            return this.overLimit ? 'lim over' : 'lim'
        },
        whyClass() {
            return this.reasonBad ? 'rs bad' : 'rs'
        },
        get overLimit() {
            return this.changed.length > this.max
        },
        get cannotSend() {
            return this.changed.length === 0 || this.overLimit || this.rows.some((r) => this.isBad(r))
        },
        field(i, key) {
            return 'lines[' + i + '][' + key + ']'
        },
        sendValue(r) {
            return String(this.price(r))
        },

        // ── খসড়া (এই কম্পিউটারেই) ───────────────────────────────────────
        save() {
            try {
                const changes = {}
                this.rows.forEach((r) => {
                    if (String(r.nw) !== String(r.old)) changes[r.id] = String(r.nw)
                })
                localStorage.setItem(draftKey, JSON.stringify({ v: 1, changes, reason: this.reason }))
            } catch {
                // ⓘ ব্যক্তিগত মোড বা ভরা জায়গা — খসড়া ছাড়াই চলে
            }
        },
        load() {
            try {
                const d = JSON.parse(localStorage.getItem(draftKey) || 'null')
                if (!d || d.v !== 1) return
                this.rows.forEach((r) => {
                    if (d.changes && d.changes[r.id] !== undefined) r.nw = String(d.changes[r.id])
                })
                this.reason = String(d.reason || '')
            } catch {
                // ⓘ ভাঙা খসড়া — ফেলে দিয়ে নতুন শুরু
            }
        },
        reasonInput() {
            this.reasonBad = false
            this.save()
        },
        clearAll() {
            if (!window.confirm(texts.clearConfirm)) return
            this.rows.forEach((r) => {
                r.nw = String(r.old)
                r.sel = false
            })
            this.reason = ''
            this.save()
        },
        submit(event) {
            if (this.reason.trim() === '') {
                event.preventDefault()
                this.reasonBad = true
                this.$refs.why?.focus()
                return
            }
            if (this.cannotSend) {
                event.preventDefault()
                return
            }
            try {
                localStorage.removeItem(draftKey)
            } catch {
                // ⓘ খসড়া মোছা না গেলেও পাঠানো চলে
            }
        },
    }
}
