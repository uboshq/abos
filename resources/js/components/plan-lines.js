/*
 * ⭐ প্যাকেজ আর সদস্যপদের সারি — "+ সারি যোগ করুন", যত খুশি সারি, প্রতিটায় মুছুন (মালিক, CO ২০ ডিসেম্বর ২০২৬:
 *   "৩টা লাইনে প্যাকেজ হবে না, লাইন/সারি অ্যাড করার ব্যবস্থা রাখতে হবে")।
 *
 *   <div x-data="planLines({ rows: …, services: [{id, name, price}], products: […], price: '…', valued: true })">
 *
 * ⓘ সারি = ধরন (সেবা/পণ্য) · কোনটা · সেশন/সংখ্যা · একক দাম (হাতে বদলানো যায়) → মূল্যমান = সংখ্যা × একক দাম;
 *   নিচে মোট মূল্যমান, প্যাকেজের দাম আর ছাড় %। ⓘ মূল্যমান জমা থাকে না — সংখ্যা বদলালেই নতুন করে (CO, ডেমো ২০ ডিসেম্বর ২০২৬:
 *   "Body scrub × 2 দেখায় 3,000, হওয়ার কথা 6,000")। সার্ভারও একই গুণ নিজে করে ([[PlanBuilder::items()]])।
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
                unit: r.unit === undefined || r.unit === null ? '' : String(r.unit),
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
            line.unit = ''
        },

        /* সেবা/পণ্য বাছলে একক দামের ঘরে তার এখনকার দাম — হাতে বদলানো যায় */
        suggest(line) {
            if (!this.valued) return
            const found = this.options(line).find((o) => String(o.id) === String(line.id))
            line.unit = found ? taka(cents(found.price)) : ''
        },

        qtyOf(line) {
            const q = Number.parseInt(line.qty, 10)
            return Number.isFinite(q) && q > 0 ? q : 0
        },

        /* সারির মূল্যমান — সংখ্যা × একক দাম, পয়সায় */
        lineCents(line) {
            return line.id === '' ? 0 : cents(line.unit) * this.qtyOf(line)
        },

        lineValue(line) {
            return line.id === '' ? '—' : taka(this.lineCents(line))
        },

        totalCents() {
            return this.rows.reduce((sum, r) => sum + this.lineCents(r), 0)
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
