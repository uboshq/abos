/**
 * ⭐ রিটেইল ক্রয় কাউন্টার — মালিকের ok করা নমুনার পর্দা ২ (১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কেবল পর্দার কাজ: স্ক্যান, সারি, পিসের নম্বর, মোট, খসড়া এই যন্ত্রে রাখা। ⛔ পাকা করার কোনো যুক্তি নেই — ফর্ম যায়
 * সরাসরি ক্রয়ের একই দরজায় (`purchase.direct.store`, আগে সারাংশ `purchase.direct.overview`), আর সেখানে সব নিয়ম আবার দেখা হয়:
 * দর ০ নয়, IMEI-এর শেষ অঙ্ক, আগে থেকে চালু নম্বর, সই, দাম বসানো ([[DirectPurchaseService]], [[PurchaseSerials]])।
 */

/** ⓘ IMEI — ১৫ অঙ্ক, শেষ অঙ্ক Luhn (GSMA TS.06); সার্ভারেও একই ([[Imei::valid]]) — এখানে কেবল আগাম ✓/✗ */
export function imeiOk(value) {
    const v = String(value || '').trim()
    if (!/^\d{15}$/.test(v)) {
        return false
    }
    let sum = 0
    for (let i = 0; i < 15; i++) {
        let d = Number(v[i])
        if (i % 2 === 1) {
            d *= 2
            if (d > 9) {
                d -= 9
            }
        }
        sum += d
    }
    return sum % 10 === 0
}

/** টাকার অঙ্ক — পয়সা পর্যন্ত, ভাসমান ভুল ছাড়াই যোগ করতে পয়সায় গুনে */
const paisa = (v) => Math.round((Number(String(v ?? '').replace(/,/g, '')) || 0) * 100)
const fmt = (p) => (p / 100).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })

export default function purchaseCounter({ catalogue, extras, urls, texts, needsSignature, draftKey, defaults }) {
    const byId = new Map(catalogue.map((p) => [String(p.id), p]))

    return {
        mode: 'auto',
        term: '',
        picks: [],
        miss: '',
        lines: [],
        sel: null,
        nextKey: 1,
        supplierId: defaults.supplierId || '',
        supplierBillNo: '',
        warehouseId: defaults.warehouseId || '',
        unloadMode: 'supplier',
        payMode: 'due',
        paidNow: '',
        methodId: '',
        accountId: '',
        transport: '',
        discount: '',
        busy: false,
        savedAt: '',
        needsSignature: !!needsSignature,

        init() {
            this.restore()
            this.$watch('lines', () => this.save(), { deep: true })
            ;['supplierId', 'supplierBillNo', 'warehouseId', 'payMode', 'paidNow', 'methodId', 'accountId', 'transport', 'discount', 'unloadMode']
                .forEach((k) => this.$watch(k, () => this.save()))
            this.$nextTick(() => this.$refs.scan?.focus())
        },

        /* ── খসড়া — এই যন্ত্রে, এই মানুষের, এই শাখার চাবিতে; পাকা হলে বা বাতিলে মোছে ─────── */
        save() {
            try {
                localStorage.setItem(draftKey, JSON.stringify({
                    lines: this.lines, supplierId: this.supplierId, supplierBillNo: this.supplierBillNo, warehouseId: this.warehouseId,
                    payMode: this.payMode, paidNow: this.paidNow, methodId: this.methodId, accountId: this.accountId,
                    transport: this.transport, discount: this.discount, unloadMode: this.unloadMode,
                }))
                this.savedAt = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
            } catch (e) {
                this.savedAt = ''
            }
        },
        restore() {
            if (defaults.done) {
                localStorage.removeItem(draftKey)
                return
            }
            try {
                const d = JSON.parse(localStorage.getItem(draftKey) || 'null')
                if (d && Array.isArray(d.lines)) {
                    Object.assign(this, d)
                    this.lines = d.lines.filter((l) => byId.has(String(l.id)))
                    this.nextKey = this.lines.reduce((m, l) => Math.max(m, l.key), 0) + 1
                    this.sel = this.lines[0]?.key ?? null
                }
            } catch (e) {
                localStorage.removeItem(draftKey)
            }
        },
        clearAll() {
            if (this.lines.length && !window.confirm(texts.clearConfirm)) {
                return
            }
            this.lines = []
            this.sel = null
            this.paidNow = ''
            this.transport = ''
            this.discount = ''
            this.supplierBillNo = ''
            localStorage.removeItem(draftKey)
            this.$refs.scan?.focus()
        },

        /* ── স্ক্যান ──────────────────────────────────────────────────── */
        get current() {
            return this.lines.find((l) => l.key === this.sel) || null
        },
        setMode(m) {
            this.mode = m
            this.$refs.scan?.focus()
        },
        findExact(code) {
            const c = code.toUpperCase()
            return catalogue.find((p) => {
                const x = extras[String(p.id)] || {}
                return String(x.barcode || '').toUpperCase() === c || String(p.code || '').toUpperCase() === c
            }) || null
        },
        search() {
            const t = this.term.trim().toLowerCase()
            this.miss = ''
            this.picks = t.length < 2 ? [] : catalogue.filter((p) =>
                `${p.name_en} ${p.name_bn} ${p.code} ${(extras[String(p.id)] || {}).barcode || ''}`.toLowerCase().includes(t)).slice(0, 12)
        },
        enter() {
            const code = this.term.trim()
            if (code === '') {
                return
            }
            const line = this.current
            const wantsPiece = this.mode === 'piece'
                || (this.mode === 'auto' && line && line.track && line.pieces.length < Number(line.qty) && !this.findExact(code))
            if (wantsPiece) {
                if (!line || !line.track) {
                    this.miss = texts.pickPhoneFirst
                    return
                }
                this.addPiece(line, code)
                this.term = ''
                return
            }
            const hit = this.findExact(code) || (this.picks.length === 1 ? this.picks[0] : null)
            if (hit) {
                this.add(hit)
                return
            }
            this.miss = texts.notFound.replace(':code', code)
        },
        add(p) {
            const x = extras[String(p.id)] || {}
            const same = this.lines.find((l) => String(l.id) === String(p.id))
            if (same && !same.track) {
                same.qty = String(Number(same.qty) + 1)
                this.sel = same.key
            } else if (!same) {
                const line = {
                    key: this.nextKey++, id: String(p.id), name: p.name, code: p.code, barcode: x.barcode || '', track: !!x.track,
                    kind: x.track ? 'imei' : '', qty: '1', rate: p.last_rate ? String(p.last_rate) : '', sales: p.sales_price ? String(p.sales_price) : '',
                    oldSales: p.sales_price ? String(p.sales_price) : '', mrp: '', unitId: p.unit_id || '', pieces: [],
                }
                this.lines.push(line)
                this.sel = line.key
            } else {
                this.sel = same.key
            }
            this.term = ''
            this.picks = []
            this.miss = ''
            this.$refs.scan?.focus()
        },
        remove(line) {
            this.lines = this.lines.filter((l) => l.key !== line.key)
            if (this.sel === line.key) {
                this.sel = this.lines[0]?.key ?? null
            }
        },
        bump(line, d) {
            const n = Math.max(1, Number(line.qty || 0) + d)
            line.qty = String(n)
        },

        /* ── পিসের নম্বর — Luhn আগাম, তারপর সার্ভারে "আগে থেকে চালু কি না" ───────────── */
        async addPiece(line, raw) {
            const no = String(raw).trim().toUpperCase()
            if (this.lines.some((l) => l.pieces.some((p) => p.no === no))) {
                line.pieces.push({ no, state: 'bad', msg: texts.dupInPaper })
                return
            }
            if (line.kind === 'imei' && !imeiOk(no)) {
                line.pieces.push({ no, state: 'bad', msg: texts.imeiBad })
                return
            }
            const piece = { no, state: 'wait', msg: '' }
            line.pieces.push(piece)
            try {
                const r = await fetch(urls.piece, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf },
                    body: JSON.stringify({ product_id: line.id, no, kind: line.kind || 'serial' }),
                })
                const j = await r.json().catch(() => ({}))
                const p = line.pieces.find((x) => x.no === no && x.state === 'wait')
                if (p) {
                    p.state = r.ok && j.ok ? 'ok' : 'bad'
                    p.msg = r.ok && j.ok ? '' : (j.message || texts.checkFailed)
                }
            } catch (e) {
                const p = line.pieces.find((x) => x.no === no && x.state === 'wait')
                if (p) {
                    p.state = 'bad'
                    p.msg = texts.checkFailed
                }
            }
        },
        dropPiece(line, i) {
            line.pieces.splice(i, 1)
        },
        goodPieces(line) {
            return line.pieces.filter((p) => p.state === 'ok')
        },
        pieceTag(line) {
            if (!line.track) {
                return texts.notNeeded
            }
            const n = this.goodPieces(line).length
            const left = Number(line.qty) - n
            return left > 0 ? texts.piecesLeft.replace(':n', n).replace(':q', line.qty).replace(':left', left) : texts.piecesDone.replace(':n', n).replace(':q', line.qty)
        },
        pieceTone(line) {
            if (!line.track) {
                return ''
            }
            return this.goodPieces(line).length === Number(line.qty) ? 'pc-t-g' : 'pc-t-a'
        },

        /* ── অঙ্ক ─────────────────────────────────────────────────────── */
        lineTotal(line) {
            return Math.round(paisa(line.rate) * Number(line.qty || 0))
        },
        margin(line) {
            const r = paisa(line.rate)
            const s = paisa(line.sales)
            return r > 0 && s > 0 ? Math.round(((s - r) / r) * 1000) / 10 : null
        },
        priceChanged(line) {
            return paisa(line.oldSales) > 0 && paisa(line.sales) !== paisa(line.oldSales)
        },
        get goods() {
            return this.lines.reduce((s, l) => s + this.lineTotal(l), 0)
        },
        get pieces() {
            return this.lines.reduce((s, l) => s + Number(l.qty || 0), 0)
        },
        get payable() {
            return Math.max(0, this.goods - paisa(this.discount))
        },
        get paying() {
            if (this.payMode === 'cash') {
                return this.payable
            }
            return this.payMode === 'part' ? Math.min(paisa(this.paidNow), this.payable) : 0
        },
        get owed() {
            return this.payable - this.paying
        },
        money(p) {
            return '৳' + fmt(p)
        },

        /* ── পাকা করার আগে ─────────────────────────────────────────────── */
        get checks() {
            const out = []
            out.push({ ok: !!this.supplierId && this.supplierBillNo.trim() !== '', text: texts.chkSupplier })
            out.push({ ok: this.lines.length > 0 && this.lines.every((l) => paisa(l.rate) > 0 && paisa(l.sales) > 0), text: texts.chkPrices })
            this.lines.forEach((l, i) => {
                if (l.track) {
                    const left = Number(l.qty) - this.goodPieces(l).length
                    if (left !== 0) {
                        out.push({ ok: false, text: texts.chkPieces.replace(':row', i + 1).replace(':left', Math.abs(left)) })
                    }
                }
            })
            if (this.payMode !== 'due' && this.paying > 0 && (!this.methodId || !this.accountId)) {
                out.push({ ok: false, text: texts.chkMoney })
            }
            const changed = this.lines.filter((l) => this.priceChanged(l)).length
            if (changed > 0) {
                out.push({ ok: null, text: (this.needsSignature ? texts.chkPriceSign : texts.chkPrice).replace(':n', changed) })
            }
            return out
        },
        get ready() {
            return this.checks.every((c) => c.ok !== false) && !this.lines.some((l) => l.pieces.some((p) => p.state === 'wait'))
        },
        go() {
            if (!this.ready || this.busy) {
                return
            }
            this.$refs.go?.click()
        },
    }
}
