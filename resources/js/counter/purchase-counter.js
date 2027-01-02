/**
 * ⭐ রিটেইল ক্রয় কাউন্টার v2 — মালিকের "ওকে" দেওয়া নমুনা পর্দা 2, 2খ, 2গ (12 Dec 2026)।
 *
 * ⓘ সারি মডেলপ্রতি একটা; নিচে রঙের ফিতা (প্রতিটা রং নিজেই একটা পণ্য — [[ProductVariants]])। বিলে যায় রং-প্রতি একটা সাধারণ লাইন,
 *   আর প্রতিটা IMEI/সিরিয়াল যে রঙে বসানো, সেই রঙের লাইনেই যায় — পপআপে রং বদলালে লাইনও বদলায়।
 * ⛔ নিশ্চিত করার কোনো যুক্তি এখানে নেই — ফর্ম যায় সরাসরি ক্রয়ের একই দরজায় (`purchase.direct.store`, আগে সারাংশ
 *   `purchase.direct.overview`), আর সেখানে সব নিয়ম আবার দেখা হয় ([[DirectPurchaseService]], [[PurchaseSerials]])।
 */

/** ⓘ IMEI — 15 অঙ্ক, শেষ অঙ্ক Luhn (GSMA TS.06); সার্ভারেও একই ([[Imei::valid]]) — এখানে কেবল আগাম ✓/✗ */
import { branchStamp } from '../branch-stamp.js'
import { nearest } from '../fuzzy.js'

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

/**
 * ⭐ সাপ্লায়ারের ফাইল (CSV), পেস্ট করা তালিকা বা কার্টনের QR — এক লাইনে একটা পিস: "IMEI1[, IMEI2][, রং]"।
 * ⓘ কমা, সেমিকোলন, ট্যাব বা ফাঁকা দিয়ে ভাগ; 6+ অঙ্কের প্রথমটা নম্বর, দ্বিতীয়টা দ্বিতীয় নম্বর, অঙ্ক ছাড়া লেখাটা রং।
 *   QR-এ সব এক লাইনে এলেও (শুধু নম্বর, ফাঁকা দিয়ে) প্রতিটা নম্বর আলাদা পিস। মাথার সারি ("IMEI", "Colour") বাদ।
 */
export function parsePieces(text) {
    const out = []
    const rows = String(text || '').split(/\r?\n/).map((r) => r.trim()).filter(Boolean)
    for (const row of rows) {
        const parts = row.split(/[,;\t|]+/).map((p) => p.trim().replace(/^"|"$/g, '')).filter(Boolean)
        const nums = parts.filter((p) => /^[0-9A-Za-z-]{6,}$/.test(p) && /\d{6,}/.test(p))
        const words = parts.filter((p) => !nums.includes(p) && !/\d{6,}/.test(p))
        // ⓘ একটা লাইনে শুধু নম্বর, ফাঁকা দিয়ে অনেকগুলো (কার্টনের QR) — প্রতিটা আলাদা পিস
        const loose = parts.length === 1 ? parts[0].split(/\s+/).filter((p) => /^\d{6,}$/.test(p)) : []
        if (loose.length > 1) {
            loose.forEach((no) => out.push({ no, no2: '', colour: '' }))
            continue
        }
        if (nums.length === 0) {
            continue
        }
        out.push({ no: nums[0].toUpperCase(), no2: (nums[1] || '').toUpperCase(), colour: words.join(' ') })
    }
    return out
}

/** পাতায় পাতায় — 2000 পিস হলেও পর্দায় একবারে [[size]]টা */
export function pageOf(rows, page, size = 50) {
    const pages = Math.max(1, Math.ceil(rows.length / size))
    const p = Math.min(Math.max(1, page), pages)
    return { rows: rows.slice((p - 1) * size, p * size), page: p, pages }
}

/** টাকার অঙ্ক — পয়সা পর্যন্ত, ভাসমান ভুল ছাড়াই যোগ করতে পয়সায় গুনে */
const paisa = (v) => Math.round((Number(String(v ?? '').replace(/,/g, '')) || 0) * 100)
const fmt = (p) => (p / 100).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
const qtyOf = (v) => Math.max(0, Math.floor(Number(String(v ?? '').replace(/,/g, '')) || 0))

export default function purchaseCounter({ catalogue, extras, packs, urls, texts, needsSignature, draftKey, defaults, canEdit }) {
    const byId = new Map(catalogue.map((p) => [String(p.id), p]))
    const ex = (id) => extras[String(id)] || {}
    let freshAt = Number(urls.loadedAt || 0)
    let freshening = false

    return {
        mode: 'auto',
        term: '',
        picks: [],
        // ⭐ কিছু না মিললে বানান-ভুলের কাছাকাছি (মালিক, ২১ ডিসেম্বর ২০২৬; [[fuzzy.js]])
        near: [],
        miss: '',
        lines: [],
        sel: null,
        nextKey: 1,
        supplierId: defaults.supplierId || '',

        /* ⓘ সরবরাহকারীর ফোন · জায়গা — ব্লেডে `.filter(Boolean)` CSP-Alpine পড়তে পারে না (বৈশ্বিক নাম), তাই এখানে */
        supplierLine(info) {
            const row = (info || {})[this.supplierId] || {}

            return [row.phone, row.place].filter(part => !!part).join(' · ')
        },
        supplierBillNo: '',
        supplierChallanNo: '',
        trxDate: defaults.today || '',
        receivedOn: '',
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
        canEdit: !!canEdit,
        menuFor: null,
        // ⓘ IMEI পপআপ (পর্দা 2খ)
        im: null,
        // ⓘ ছবির পপআপ (পর্দা 2গ)
        gal: null,
        // ⓘ "+ রং" ছোট ফর্ম
        cf: null,

        init() {
            // ⭐ ট্যাবে ফিরলেই নতুন পণ্য — অন্য ট্যাবে বানানো পণ্য রিফ্রেশ ছাড়া
            window.addEventListener('focus', () => this.freshen())
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.freshen() })
            this.restore()
            this.$watch('lines', () => this.save(), { deep: true })
            ;['supplierId', 'supplierBillNo', 'supplierChallanNo', 'trxDate', 'receivedOn', 'warehouseId', 'payMode', 'paidNow', 'methodId', 'accountId', 'transport', 'discount', 'unloadMode']
                .forEach((k) => this.$watch(k, () => this.save()))
            this.$nextTick(() => this.$refs.scan?.focus())
        },

        /* ── খসড়া — এই যন্ত্রে, এই মানুষের, এই শাখার চাবিতে; নিশ্চিত হলে বা বাতিলে মোছে ─────── */
        save() {
            try {
                localStorage.setItem(draftKey, JSON.stringify({
                    v: 2, lines: this.lines, supplierId: this.supplierId, supplierBillNo: this.supplierBillNo, supplierChallanNo: this.supplierChallanNo, trxDate: this.trxDate,
                    receivedOn: this.receivedOn, warehouseId: this.warehouseId, payMode: this.payMode, paidNow: this.paidNow,
                    methodId: this.methodId, accountId: this.accountId, transport: this.transport, discount: this.discount, unloadMode: this.unloadMode,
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
                // ⓘ পুরনো খসড়া (v1, রং ছাড়া) আর পড়া হয় না — ভুল রঙে মাল ওঠার চেয়ে নতুন করে স্ক্যান ভালো
                if (d && d.v === 2 && Array.isArray(d.lines)) {
                    delete d.v
                    Object.assign(this, d)
                    this.lines = d.lines.filter((l) => byId.has(String(l.modelId)) && Array.isArray(l.colours)
                        && l.colours.every((c) => byId.has(String(c.id))))
                    this.nextKey = this.lines.reduce((m, l) => Math.max(m, l.key), 0) + 1
                    this.sel = this.lines[0]?.key ?? null
                } else if (d) {
                    localStorage.removeItem(draftKey)
                }
            } catch (e) {
                localStorage.removeItem(draftKey)
            }
        },
        clearAll() {
            if (this.im || this.gal || this.cf) {
                this.im = null
                this.gal = null
                this.cf = null
                return
            }
            if (this.lines.length && !window.confirm(texts.clearConfirm)) {
                return
            }
            this.lines = []
            this.sel = null
            this.paidNow = ''
            this.transport = ''
            this.discount = ''
            this.supplierBillNo = ''
            this.supplierChallanNo = ''
            this.receivedOn = ''
            localStorage.removeItem(draftKey)
            this.$refs.scan?.focus()
        },

        /* ── মডেল আর রং ─────────────────────────────────────────────────── */
        get current() {
            return this.lines.find((l) => l.key === this.sel) || null
        },
        modelOf(p) {
            const of = ex(p.id).of
            return of && byId.has(String(of)) ? byId.get(String(of)) : p
        },
        coloursOfModel(modelId) {
            return catalogue.filter((p) => String(ex(p.id).of || '') === String(modelId))
        },
        hasColours(modelId) {
            return this.coloursOfModel(modelId).length > 0
        },
        colour(line, id) {
            return line.colours.find((c) => String(c.id) === String(id)) || null
        },
        ensureColour(line, p) {
            let c = this.colour(line, p.id)
            if (!c) {
                const x = ex(p.id)
                c = { id: String(p.id), label: x.label || '', swatch: x.swatch || '', qty: '0' }
                line.colours.push(c)
            }
            return c
        },
        qty(line) {
            return line.colours.reduce((s, c) => s + qtyOf(c.qty), 0)
        },
        photos(line) {
            return [line.modelId, ...line.colours.map((c) => c.id)]
                .filter((id, i, a) => a.indexOf(id) === i)
                .reduce((s, id) => s + (ex(id).photos || 0), 0)
        },

        /* ── স্ক্যান: বাক্সের EAN-13 = পণ্য + রং, কার্টনের GTIN-14 = কয় পিস, IMEI = একটা পিস ─────── */
        setMode(m) {
            this.mode = m
            this.$refs.scan?.focus()
        },
        findExact(code) {
            const c = code.toUpperCase()
            return catalogue.find((p) => String(ex(p.id).barcode || '').toUpperCase() === c || String(p.code || '').toUpperCase() === c) || null
        },
        search() {
            const t = this.term.trim().toLowerCase()
            this.miss = ''
            this.picks = t.length < 2 ? [] : catalogue.filter((p) =>
                `${p.name_en} ${p.name_bn} ${p.code} ${ex(p.id).barcode || ''}`.toLowerCase().includes(t)).slice(0, 12)
            this.near = t.length >= 3 && this.picks.length === 0 ? nearest(catalogue, t, (p) => `${p.name_en} ${p.name_bn || ''} ${p.code}`) : []
            // ⓘ কিছু মিলল না — হয়তো অন্য ট্যাবে এইমাত্র বানানো; একবার নতুনগুলো এনে আবার খোঁজা
            if (t.length >= 2 && this.picks.length === 0) {
                this.freshen().then((added) => { if (added > 0 && this.term.trim().toLowerCase() === t) this.search() })
            }
        },
        /**
         * ⭐ পাতা খোলার পরে বানানো/বদলানো পণ্য তালিকায় জোড়া — ট্যাবে ফিরলে, আর খোঁজায় কিছু না মিললে (মালিক, ২১ ডিসেম্বর ২০২৬)
         * @returns {Promise<number>} কয়টা এল
         */
        async freshen() {
            if (! urls.fresh || freshening || typeof fetch !== 'function') return 0
            freshening = true
            try {
                const r = await fetch(urls.fresh + (urls.fresh.includes('?') ? '&' : '?') + 'since=' + encodeURIComponent(String(freshAt)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                if (! r.ok) return 0
                const data = await r.json()
                for (const p of data.catalogue || []) {
                    const at = catalogue.findIndex((x) => String(x.id) === String(p.id))
                    if (at >= 0) catalogue.splice(at, 1, p)
                    else catalogue.push(p)
                    byId.set(String(p.id), p)
                }
                Object.assign(extras, data.extras || {})
                if (data.now) freshAt = Number(data.now)
                return (data.catalogue || []).length
            } catch (e) {
                return 0
            } finally {
                freshening = false
            }
        },
        enter() {
            const code = this.term.trim()
            if (code === '') {
                return
            }
            const pack = packs[code] || null
            const line = this.current
            const known = pack || this.findExact(code)
            const wantsPiece = this.mode === 'piece'
                || (this.mode === 'auto' && !known && line && line.track && this.goodOrWaiting(line).length < this.qty(line))
            if (wantsPiece) {
                if (!line || !line.track) {
                    this.miss = texts.pickPhoneFirst
                    return
                }
                this.addPiece(line, code)
                this.term = ''
                return
            }
            if (pack && byId.has(String(pack.product_id))) {
                this.add(byId.get(String(pack.product_id)), qtyOf(pack.factor) || 1, code)
                return
            }
            const hit = known || (this.picks.length === 1 ? this.picks[0] : null)
            if (hit) {
                this.add(hit)
                return
            }
            this.miss = texts.notFound.replace(':code', code)
        },
        add(p, n = 1, carton = '') {
            const model = this.modelOf(p)
            let line = this.lines.find((l) => String(l.modelId) === String(model.id))
            if (!line) {
                const x = ex(model.id)
                line = {
                    key: this.nextKey++, modelId: String(model.id), name: model.name, code: model.code, track: !!x.track,
                    kind: x.track ? (x.kind === 'serial' ? 'serial' : 'imei') : '', rate: model.last_rate ? String(model.last_rate) : '', sales: model.sales_price ? String(model.sales_price) : '',
                    oldSales: model.sales_price ? String(model.sales_price) : '', mrp: '', unitId: model.unit_id || '',
                    // ⭐ the wholesale price beside the sale price (owner, 20 Dec 2026) - starts from the product's own
                    wsale: Number(model.wholesale_price) > 0 ? String(Number(model.wholesale_price)) : '',
                    colours: [], pieces: [], active: '', cartons: {},
                }
                this.lines.push(line)
            }
            this.sel = line.key
            this.term = ''
            this.picks = []
            this.miss = ''
            // ⓘ মডেলের রং আছে, অথচ মডেল নিজে স্ক্যান — কোন রং, বলে দিতে হবে (মডেলের নিজের স্টক থাকলে "রং লেখা নেই"-ও চলে)
            if (String(p.id) === String(model.id) && this.hasColours(model.id)) {
                this.miss = texts.pickColour
                this.$refs.scan?.focus()
                return
            }
            const c = this.ensureColour(line, p)
            c.qty = String(qtyOf(c.qty) + n)
            line.active = c.id
            if (carton) {
                line.cartons[carton] = (line.cartons[carton] || 0) + 1
            }
            this.$refs.scan?.focus()
        },
        bump(line, c, d) {
            c.qty = String(Math.max(0, qtyOf(c.qty) + d))
            line.active = c.id
        },
        remove(line) {
            this.lines = this.lines.filter((l) => l.key !== line.key)
            if (this.sel === line.key) {
                this.sel = this.lines[0]?.key ?? null
            }
            this.menuFor = null
        },

        /* ── "+ রং" — নতুন রং নিজেই নতুন পণ্য ([[ProductVariantController::addColour]]) ─────── */
        openColourForm(line) {
            this.menuFor = null
            this.cf = { key: line.key, label: '', swatch: '#5b5bd6', busy: false, err: '' }
            this.$nextTick(() => this.$refs.cfLabel?.focus())
        },
        async saveColour() {
            const line = this.lines.find((l) => l.key === this.cf?.key)
            if (!line || this.cf.busy) {
                return
            }
            this.cf.busy = true
            this.cf.err = ''
            try {
                const r = await fetch(urls.colourStore.replace('__ID__', line.modelId), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf },
                    body: JSON.stringify({ _branch: branchStamp(), label: this.cf.label, swatch: this.cf.swatch }),
                })
                const j = await r.json().catch(() => ({}))
                if (!r.ok) {
                    this.cf.err = (j.errors && Object.values(j.errors).flat()[0]) || j.message || texts.checkFailed
                    return
                }
                const model = byId.get(String(line.modelId))
                const p = { id: j.colour.id, name: j.colour.name, name_en: j.colour.name, name_bn: j.colour.name, code: j.colour.code,
                    unit_id: model?.unit_id, sales_price: model?.sales_price, wholesale_price: model?.wholesale_price, last_rate: model?.last_rate }
                catalogue.push(p)
                byId.set(String(p.id), p)
                extras[String(p.id)] = { barcode: '', track: !!j.colour.track_serial, of: Number(line.modelId), label: j.colour.label, swatch: j.colour.swatch, photos: 0 }
                const c = this.ensureColour(line, p)
                line.active = c.id
                this.cf = null
            } catch (e) {
                this.cf.err = texts.checkFailed
            } finally {
                if (this.cf) {
                    this.cf.busy = false
                }
            }
        },

        /* ── পিসের নম্বর — Luhn আগাম, তারপর সার্ভারে "আগে থেকে চালু কি না" (রং-পণ্য ধরেই) ───────────── */
        goodPieces(line, colourId = null) {
            return line.pieces.filter((p) => p.state === 'ok' && (colourId === null || String(p.colourId) === String(colourId)))
        },
        goodOrWaiting(line) {
            return line.pieces.filter((p) => p.state !== 'bad')
        },
        pickColourFor(line, wanted = '') {
            if (wanted) {
                const w = wanted.trim().toLowerCase()
                // ⓘ ফাইলের "রং" ঘর — মডেলের রংগুলোর নামের সাথে মিলিয়ে (ছোট-বড় হাতের তফাত বাদ)
                const hit = this.coloursOfModel(line.modelId).find((p) => String(ex(p.id).label || '').toLowerCase() === w)
                if (hit) {
                    return this.ensureColour(line, hit)
                }
            }
            const active = this.colour(line, line.active)
            if (active && this.goodOrWaiting(line).filter((p) => String(p.colourId) === String(active.id)).length < qtyOf(active.qty)) {
                return active
            }
            return line.colours.find((c) => this.goodOrWaiting(line).filter((p) => String(p.colourId) === String(c.id)).length < qtyOf(c.qty))
                || active || line.colours[0] || null
        },
        async addPiece(line, raw, raw2 = '', colourWord = '') {
            const no = String(raw).trim().toUpperCase()
            const colour = this.pickColourFor(line, colourWord)
            if (!colour) {
                this.miss = texts.pickColour
                return
            }
            // ⓘ সিরিয়াল-পণ্যে দ্বিতীয় নম্বর (IMEI-২) নেওয়া হয় না — সার্ভারও ফেলে দেয় ([[PurchaseSerials::forLine()]])
            const base = { no, no2: line.kind === 'serial' ? '' : String(raw2 || '').trim().toUpperCase(), colourId: colour.id }
            if (this.lines.some((l) => l.pieces.some((p) => p.no === no && p.state !== 'bad'))) {
                line.pieces.push({ ...base, state: 'bad', msg: texts.dupInPaper })
                return
            }
            if (line.kind === 'imei' && !imeiOk(no)) {
                line.pieces.push({ ...base, state: 'bad', msg: texts.imeiBad })
                return
            }
            // ⓘ নম্বর ধরা পণ্যে পিস = সংখ্যা: রঙের সংখ্যার চেয়ে বেশি পিস এলে রঙের সংখ্যাও বাড়ে
            if (this.goodOrWaiting(line).filter((p) => String(p.colourId) === String(colour.id)).length >= qtyOf(colour.qty)) {
                colour.qty = String(qtyOf(colour.qty) + 1)
            }
            line.pieces.push({ ...base, state: 'wait', msg: '' })
            await this.check(line, no)
        },
        async check(line, no) {
            const p = line.pieces.find((x) => x.no === no && x.state === 'wait')
            if (!p) {
                return
            }
            try {
                // ⓘ কেবল পড়া — GET (রুটও GET)
                const q = new URLSearchParams({ product_id: String(p.colourId), no, kind: line.kind || 'serial' })
                if (p.no2) {
                    q.set('no2', p.no2)
                }
                const r = await fetch(urls.piece + '?' + q.toString(), { headers: { Accept: 'application/json' } })
                const j = await r.json().catch(() => ({}))
                p.state = r.ok && j.ok ? 'ok' : 'bad'
                p.msg = r.ok && j.ok ? '' : (j.message || texts.checkFailed)
            } catch (e) {
                p.state = 'bad'
                p.msg = texts.checkFailed
            }
        },
        /** ⭐ পিসের রং বদল — পিসটা নতুন রঙের লাইনে যায়, আর দুই রঙের সংখ্যাও সাথে সাথে (মোট একই থাকে) */
        setPieceColour(line, piece, colourId) {
            if (String(piece.colourId) === String(colourId)) {
                return
            }
            const from = this.colour(line, piece.colourId)
            const to = this.colour(line, colourId)
            if (!to) {
                return
            }
            if (from && qtyOf(from.qty) > 0) {
                from.qty = String(qtyOf(from.qty) - 1)
            }
            to.qty = String(qtyOf(to.qty) + 1)
            piece.colourId = to.id
        },
        dropPiece(line, piece) {
            line.pieces = line.pieces.filter((p) => p !== piece)
        },
        pieceTag(line) {
            if (!line.track) {
                return texts.notNeeded
            }
            const n = this.goodPieces(line).length
            const q = this.qty(line)
            const left = q - n
            return left > 0 ? texts.piecesLeft.replace(':n', n).replace(':q', q).replace(':left', left) : texts.piecesDone.replace(':n', n).replace(':q', q)
        },
        colourTag(line, c) {
            if (!line.track) {
                return texts.notNeededShort
            }
            return texts.colourPieces.replace(':n', this.goodPieces(line, c.id).length).replace(':q', qtyOf(c.qty))
        },
        colourDone(line, c) {
            return line.track && qtyOf(c.qty) > 0 && this.goodPieces(line, c.id).length === qtyOf(c.qty)
        },
        /*
         * ⛔ পর্দার বাঁধনের সাহায্যকারী — লাইভ চলে @alpinejs/csp-এ, তার পার্সারে `…${}`, `=>`, `?.`, `;`-জোড়া কাজ নেই,
         *   আর Number/String/Math/Object/window-এর মতো গ্লোবাল ছোঁয়া নিষেধ (বাঁধনটা চুপচাপ ভাঙে)। তাই সবই এখানে method।
         */
        field(i, key) {
            return 'lines[' + i + '][' + key + ']'
        },

        serialField(i, j, key) {
            return 'lines[' + i + '][serials][' + j + '][' + key + ']'
        },

        swatchStyle(c) {
            return c.swatch ? 'background:' + c.swatch : 'background:var(--color-surface-muted)'
        },

        shareStyle(line, c) {
            return 'width:' + this.colourShare(line, c) + '%'
        },

        cfId(line) {
            return 'pc-cf-' + line.key
        },

        sameId(a, b) {
            return String(a) === String(b)
        },

        hasCartons(line) {
            return Object.keys(line.cartons || {}).length > 0
        },

        oldSalesMoney(line) {
            return this.money(Math.round(Number(line.oldSales) * 100))
        },

        hasTransport() {
            return Number(this.transport) > 0
        },

        openNew(url) {
            window.open(url, '_blank', 'noopener')
        },

        goTo(url) {
            window.location.assign(url)
        },

        openPiecesByKey(key) {
            const line = this.lines.find((x) => x.key === key)
            if (line) this.openPieces(line)
        },

        focusImScan() {
            this.$refs.imScan?.focus()
        },

        pickImColour(c) {
            const id = String(c.id)
            this.im.colour = this.im.colour === id ? '' : id
            this.im.page = 1
            if (this.imLine) this.imLine.active = c.id
        },

        imFilter(filter) {
            this.im.filter = filter
            this.im.page = 1
        },

        imPrev() {
            this.im.page = Math.max(1, this.im.page - 1)
        },

        galColours() {
            const line = this.galLine
            return line ? line.colours.filter((x) => String(x.id) !== String(line.modelId)) : []
        },

        colourShare(line, c) {
            const q = qtyOf(c.qty)
            return q > 0 ? Math.min(100, Math.round((this.goodPieces(line, c.id).length / q) * 100)) : 0
        },

        /* ── IMEI পপআপ (পর্দা 2খ) ──────────────────────────────────────────── */
        openPieces(line, colourId = '') {
            this.sel = line.key
            this.menuFor = null
            this.im = { key: line.key, filter: 'all', colour: colourId ? String(colourId) : '', q: '', page: 1, picked: [], scan: '', paste: '', showPaste: false, note: '' }
            this.$nextTick(() => this.$refs.imScan?.focus())
        },
        get imLine() {
            return this.im ? this.lines.find((l) => l.key === this.im.key) || null : null
        },
        imRows(filter = this.im?.filter, search = this.im?.q ?? '') {
            const line = this.imLine
            if (!line) {
                return []
            }
            const rows = line.pieces.map((p) => ({ p, state: p.state }))
            // ⓘ খালি ঘর — সংখ্যার যতটা পিস এখনো আসেনি, রং ধরে
            line.colours.forEach((c) => {
                const have = this.goodOrWaiting(line).filter((p) => String(p.colourId) === String(c.id)).length
                for (let i = have; i < qtyOf(c.qty); i++) {
                    rows.push({ p: null, colourId: c.id, state: 'left' })
                }
            })
            const q = String(search).trim().toUpperCase()
            return rows.filter((r) => {
                const cid = r.p ? r.p.colourId : r.colourId
                if (this.im.colour && String(cid) !== this.im.colour) {
                    return false
                }
                if (q && !(r.p && (r.p.no.includes(q) || (r.p.no2 || '').includes(q)))) {
                    return false
                }
                if (filter === 'ok') {
                    return r.state === 'ok'
                }
                if (filter === 'left') {
                    return r.state === 'left' || r.state === 'wait'
                }
                if (filter === 'bad') {
                    return r.state === 'bad'
                }
                return true
            })
        },
        imCount(filter) {
            return this.imRows(filter, '').length
        },
        imPage() {
            return pageOf(this.imRows(), this.im.page)
        },
        imScan() {
            const line = this.imLine
            const text = this.im.scan.trim()
            if (!line || text === '') {
                return
            }
            this.im.scan = ''
            // ⓘ বাক্সের বারকোড — সেই রং সক্রিয়, পরের IMEI সেই রঙে
            const box = this.findExact(text)
            if (box && String(this.modelOf(box).id) === String(line.modelId)) {
                line.active = this.ensureColour(line, box).id
                this.im.note = texts.colourNow.replace(':colour', ex(box.id).label || box.name)
                return
            }
            const many = parsePieces(text)
            if (many.length > 1) {
                this.bulk(line, many)
                return
            }
            this.addPiece(line, text)
        },
        bulk(line, rows) {
            rows.forEach((r) => this.addPiece(line, r.no, r.no2, r.colour))
            this.im.note = texts.bulkAdded.replace(':n', rows.length)
        },
        pasteIn() {
            const line = this.imLine
            const rows = parsePieces(this.im.paste)
            if (line && rows.length) {
                this.bulk(line, rows)
            }
            this.im.paste = ''
            this.im.showPaste = false
        },
        async fileIn(ev) {
            const line = this.imLine
            const f = ev.target.files?.[0]
            ev.target.value = ''
            if (!line || !f) {
                return
            }
            if (/\.xlsx$/i.test(f.name)) {
                await this.excelIn(line, f)
                return
            }
            if (!/\.(csv|txt)$/i.test(f.name)) {
                this.im.note = texts.csvOnly
                return
            }
            this.bulk(line, parsePieces(await f.text()))
        },
        /** ⭐ সাপ্লায়ারের Excel সরাসরি — সার্ভার প্রথম শিট পড়ে পিস ফেরায় ([[SupplierPieceFile]]), বসানো CSV-র একই পথে */
        async excelIn(line, f) {
            const body = new FormData()
            body.append('file', f)
            body.append('product_id', line.modelId)
            this.im.note = texts.fileReading
            try {
                const r = await fetch(urls.piecesFile, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf }, body })
                const j = await r.json().catch(() => ({}))
                if (!r.ok) {
                    this.im.note = (j.errors && j.errors.file && j.errors.file[0]) || j.message || texts.checkFailed
                    return
                }
                this.bulk(line, j.pieces || [])
                this.im.note = j.note || this.im.note
            } catch (e) {
                this.im.note = texts.checkFailed
            }
        },
        togglePick(p) {
            const i = this.im.picked.indexOf(p)
            if (i >= 0) {
                this.im.picked.splice(i, 1)
            } else {
                this.im.picked.push(p)
            }
        },
        colourPicked(colourId) {
            const line = this.imLine
            if (!line) {
                return
            }
            this.im.picked.forEach((p) => this.setPieceColour(line, p, colourId))
            this.im.picked = []
        },

        /* ── ছবির পপআপ (পর্দা 2গ) — রং ধরে ট্যাব, ছবি আসে চাপলে ─────────────────── */
        async openPhotos(line, productId = '') {
            this.sel = line.key
            this.menuFor = null
            const tab = String(productId || line.active || line.colours[0]?.id || line.modelId)
            this.gal = { key: line.key, tab, photos: [], main: null, max: 8, busy: false, err: '', big: null }
            await this.loadPhotos()
        },
        get galLine() {
            return this.gal ? this.lines.find((l) => l.key === this.gal.key) || null : null
        },
        async loadPhotos() {
            if (!this.gal) {
                return
            }
            this.gal.busy = true
            this.gal.err = ''
            try {
                const r = await fetch(urls.photos.replace('__ID__', this.gal.tab), { headers: { Accept: 'application/json' } })
                const j = await r.json()
                this.gal.photos = j.photos || []
                this.gal.main = j.main
                this.gal.max = j.max || 8
                ex(this.gal.tab).photos = this.gal.photos.length
            } catch (e) {
                this.gal.err = texts.checkFailed
            } finally {
                this.gal.busy = false
            }
        },
        async galTab(id) {
            this.gal.tab = String(id)
            await this.loadPhotos()
        },
        async photoAdd(ev) {
            const files = [...(ev.target.files || ev.dataTransfer?.files || [])]
            if (ev.target.value !== undefined) {
                ev.target.value = ''
            }
            for (const f of files) {
                const fd = new FormData()
                fd.append('image', f)
                fd.append('_branch', branchStamp())
                this.gal.busy = true
                const r = await fetch(urls.photoStore.replace('__ID__', this.gal.tab), {
                    method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf }, body: fd,
                }).catch(() => null)
                if (!r || !r.ok) {
                    const j = r ? await r.json().catch(() => ({})) : {}
                    this.gal.err = (j.errors && Object.values(j.errors).flat()[0]) || j.message || texts.checkFailed
                    break
                }
            }
            await this.loadPhotos()
        },
        async photoMain(a) {
            await fetch(urls.photoMain.replace('__ID__', this.gal.tab).replace('__A__', a.id), {
                method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf },
            })
            await this.loadPhotos()
        },
        async photoRemove(a) {
            if (!window.confirm(texts.photoRemoveConfirm)) {
                return
            }
            await fetch(urls.photoRemove.replace('__ID__', this.gal.tab).replace('__A__', a.id), {
                method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf },
            })
            await this.loadPhotos()
        },

        /* ── বিলের লাইন — রং-প্রতি একটা, পিস রং ধরে ────────────────────────── */
        get postLines() {
            const out = []
            this.lines.forEach((l) => l.colours.filter((c) => qtyOf(c.qty) > 0).forEach((c) => {
                out.push({ k: `${l.key}-${c.id}`, l, c, pieces: this.goodPieces(l, c.id) })
            }))
            return out
        },

        /* ── অঙ্ক ─────────────────────────────────────────────────────── */
        lineTotal(line) {
            return Math.round(paisa(line.rate) * this.qty(line))
        },
        margin(line) {
            const r = paisa(line.rate)
            const s = paisa(line.sales)
            return r > 0 && s > 0 ? Math.round(((s - r) / r) * 1000) / 10 : null
        },
        /** the wholesale price's markup on the rate - the same reading as the sale price's (owner, 20 Dec 2026) */
        wmargin(line) {
            const r = paisa(line.rate)
            const w = paisa(line.wsale)
            return r > 0 && w > 0 ? Math.round(((w - r) / r) * 1000) / 10 : null
        },
        wmarginText(line) {
            const m = this.wmargin(line)
            return m === null ? '' : texts.wholesaleShort + ' ' + m + '%'
        },
        priceChanged(line) {
            return paisa(line.oldSales) > 0 && paisa(line.sales) !== paisa(line.oldSales)
        },
        get goods() {
            return this.lines.reduce((s, l) => s + this.lineTotal(l), 0)
        },
        get pieces() {
            return this.lines.reduce((s, l) => s + this.qty(l), 0)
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

        /* ── নিশ্চিত করার আগে ─────────────────────────────────────────────── */
        get checks() {
            const out = []
            out.push({ ok: !!this.supplierId && this.supplierBillNo.trim() !== '', text: texts.chkSupplier })
            out.push({ ok: this.lines.length > 0 && this.lines.every((l) => paisa(l.rate) > 0 && paisa(l.sales) > 0), text: texts.chkPrices })
            this.lines.forEach((l, i) => {
                if (this.qty(l) === 0) {
                    out.push({ ok: false, text: texts.chkColour.replace(':row', i + 1), key: l.key })
                }
                if (l.track) {
                    const left = this.qty(l) - this.goodPieces(l).length
                    if (left !== 0) {
                        out.push({ ok: false, text: texts.chkPieces.replace(':row', i + 1).replace(':left', Math.abs(left)), key: l.key, pieces: true })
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
