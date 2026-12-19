/*
 * ⭐ প্যাকেজ আর সদস্যপদের সারি — "+ সারি যোগ করুন", যত খুশি সারি, প্রতিটায় মুছুন (মালিক, CO ২০ ডিসেম্বর ২০২৬:
 *   "৩টা লাইনে প্যাকেজ হবে না, লাইন/সারি অ্যাড করার ব্যবস্থা রাখতে হবে")।
 *
 *   <div x-data="planLines({ rows: …, services: [{id, name, price}], products: […], price: '…', valued: true })">
 *
 * ⓘ সারি = ধরন (সেবা/পণ্য) · কোনটা · সেশন/সংখ্যা · মূল্যমান; নিচে মোট মূল্যমান, প্যাকেজের দাম আর ছাড় %।
 * ⛔ এখানে কেবল দেখানো — আসল অঙ্ক সার্ভারে bcmath-এ ([[PlanBuilder]]); টাকা পয়সায় (পূর্ণসংখ্যা) যোগ, ভাসমান ভগ্নাংশ নয়।
 * ⛔ CSP-Alpine: পর্দায় কেবল সরল ডাক — সব হিসাব এখানে, method-এ।
 */
const cents = (raw) => {
    const n = Number.parseFloat(String(raw ?? '').replace(/,/g, ''))
    return Number.isFinite(n) && n > 0 ? Math.round(n * 100) : 0
}

const taka = (c) => (c / 100).toFixed(2)

export function planLines({ rows = [], services = [], products = [], price = '', valued = true, max = 100 } = {}) {
    return {
        rows: [],
        price: String(price ?? ''),
        valued,
        lastKey: 0,

        init() {
            this.rows = (Array.isArray(rows) ? rows : []).map((r) => this.blank(r))
            if (this.rows.length === 0) this.add()
        },

        blank(r = {}) {
            this.lastKey += 1
            return {
                type: r.type === 'product' ? 'product' : 'service',
                id: r.id === undefined || r.id === null ? '' : String(r.id),
                qty: r.qty === undefined || r.qty === null || r.qty === '' ? '1' : String(r.qty),
                value: r.value === undefined || r.value === null ? '' : String(r.value),
                key: this.lastKey,
            }
        },

        add() {
            if (this.rows.length >= max) return
            this.rows.push(this.blank())
        },

        /* সারির সীমায় পৌঁছেছে — "+ সারি" বন্ধ (সার্ভারও [[PlanBuilder::MAX_ROWS]]-এ থামায়) */
        full() {
            return this.rows.length >= max
        },

        remove(line) {
            this.rows = this.rows.filter((r) => r.key !== line.key)
            if (this.rows.length === 0) this.add()
        },

        field(i, name) {
            return 'items[' + i + '][' + name + ']'
        },

        freeField(i, name) {
            return 'free[' + i + '][' + name + ']'
        },

        rowId(i, name) {
            return 'plan-row-' + i + '-' + name
        },

        serial(i) {
            return i + 1
        },

        options(line) {
            return line.type === 'product' ? products : services
        },

        isProduct(line) {
            return line.type === 'product'
        },

        picked(line, option) {
            return String(option.id) === String(line.id)
        },

        /* ধরন বদলালে আগের বাছাই খালি — সেবার নম্বর পণ্যের নম্বর নয় */
        retype(line) {
            line.id = ''
            line.value = ''
        },

        /* বাছাই বা সংখ্যা বদলালে মূল্যমানের প্রস্তাব — একক দাম × সংখ্যা; হাতে বদলানো যায় */
        suggest(line) {
            if (!this.valued) return
            const found = this.options(line).find((o) => String(o.id) === String(line.id))
            const qty = Number.parseInt(line.qty, 10)
            if (!found || !Number.isFinite(qty) || qty < 1) return
            line.value = taka(cents(found.price) * qty)
        },

        unitPrice(line) {
            const found = this.options(line).find((o) => String(o.id) === String(line.id))
            return found ? taka(cents(found.price)) : '—'
        },

        totalCents() {
            return this.rows.reduce((sum, r) => sum + (r.id === '' ? 0 : cents(r.value)), 0)
        },

        total() {
            return taka(this.totalCents())
        },

        sessions() {
            return this.rows.reduce((sum, r) => {
                const q = Number.parseInt(r.qty, 10)
                return sum + (r.id !== '' && Number.isFinite(q) && q > 0 ? q : 0)
            }, 0)
        },

        filled() {
            return this.rows.filter((r) => r.id !== '').length
        },

        priceShown() {
            return taka(cents(this.price))
        },

        /* গ্রাহকের সাশ্রয় — (মোট মূল্যমান − দাম) ÷ মোট মূল্যমান, এক দশমিকে */
        saving() {
            const total = this.totalCents()
            if (total <= 0) return '—'
            return (((total - cents(this.price)) * 100) / total).toFixed(1) + '%'
        },

        /* দাম মোট মূল্যমানের বেশি — ছাড় নয়, বেশি নেওয়া; সতর্ক করে, আটকায় না */
        overPriced() {
            return this.totalCents() > 0 && cents(this.price) > this.totalCents()
        },
    }
}
