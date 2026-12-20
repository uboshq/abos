/*
 * লেবেল ছাপার পাতা — খোঁজা, গ্রুপ ধরে বাছা, "শুধু বাছাগুলো", আর কয়টা লেবেল (মালিক, MRG, ২০ ডিসেম্বর ২০২৬)।
 *
 * ── কেন অঙ্কটা এখানে, Blade-এর ভিতরে নয় ─────────────────────────────
 * পাতাটা CSP-র Alpine-এ চলে: x-data-তে নিজের লেখা ফাংশন চলে না। আর খোঁজা/গোনার নিয়মগুলোর পরীক্ষা চাই —
 * খুঁজলে বাছাই হারালে, বা লুকানো সারি গোনায় বাদ পড়লে, ভুল সংখ্যার রোল ছাপা হত। ⓘ placement.js-এর একই কারণ।
 *
 * ── সারিগুলো কোথায় ───────────────────────────────────────────────────
 * সারি সার্ভারে আঁকা (`data-label-row`, খোঁজার লেখা `data-find`, গ্রুপ `data-category`/`data-brand`), বাছা আর কয়টা
 * ফর্মের নিজের ঘরে — তাই খুঁজে লুকানো সারিও ফর্মের সাথে যায়, বাছাই হারায় না।
 */

/** ব্র্যান্ড/শ্রেণির নাম খোঁজায় মেলে কি না — ফাঁকা খোঁজা সব; বড়-ছোট হাতের অক্ষর একই */
export function groupMatches(name, query) {
    const q = String(query ?? '').trim().toLowerCase()

    return q === '' || String(name ?? '').toLowerCase().includes(q)
}

/** খোঁজার লেখা ছোট হাতের, ফাঁকা ছাঁটা; প্রতিটা শব্দ সারির লেখায় থাকতে হবে (ক্রম যা-ই হোক) */
export function matches(haystack, query) {
    const words = String(query ?? '').toLowerCase().trim().split(/\s+/).filter((w) => w !== '')
    const text = String(haystack ?? '').toLowerCase()

    return words.every((w) => text.includes(w))
}

/** সারি দেখা যাবে কি না — খোঁজায় মেলে, আর "শুধু বাছাগুলো" চালু থাকলে বাছা */
export function visible(row, query, onlyChosen) {
    return matches(row.find, query) && (! onlyChosen || row.checked)
}

/**
 * বাছা পণ্য আর মোট লেবেল — লুকানো সারিও গোনায় (খুঁজলে বাছাই হারায় না, ছাপাতেও যায়)।
 * `mode` 'stock' = প্রতিটার নিজের ঘর (মজুদের সমান), 'fixed' = সবার এক সংখ্যা।
 */
export function tally(rows, mode, copies) {
    const each = Math.max(0, Math.floor(Number(copies) || 0))
    let products = 0
    let labels = 0
    for (const row of rows) {
        if (! row.checked) {
            continue
        }
        products++
        // ⓘ 'piece' — IMEI/সিরিয়াল ট্যাব: প্রতিটা বাছা পিসে একটা স্টিকার, কয় কপি নেই
        labels += mode === 'piece' ? 1 : mode === 'stock' ? Math.max(0, Math.floor(Number(row.qty) || 0)) : each
    }

    return { products, labels }
}

/** গ্রুপের চিপ: গ্রুপের সব সারি বাছা থাকলে চাপলে সব বাদ, নইলে সব বাছা */
export function groupTarget(rows, kind, value) {
    const members = rows.filter((r) => String(r[kind] ?? '') === String(value))

    return members.length > 0 && members.every((r) => r.checked) ? false : true
}

/** ":n টা পণ্য, :m টা লেবেল বাছা" — অঙ্ক ইংরেজিতে (ঘরের নিয়ম) */
export function summaryText(template, products, labels) {
    return String(template ?? '').replace(':n', String(products)).replace(':m', String(labels))
}

/**
 * ⛔ বাছা সারিগুলো এক লেখায় — "id" বা "id:qty", কমা দিয়ে (সার্ভার এক অনুরোধে ১,০০০ ঘর নেয়; প্রতি সারিতে দুই ঘর গেলে ~৫০০ পণ্যের পরে
 *   লেবেল চুপচাপ বাদ পড়ত)। `withQty` — মজুদের সমান হলে প্রতিটার নিজের সংখ্যা।
 */
export function packRows(rows, withQty) {
    return rows
        .filter((r) => r.checked)
        .map((r) => (withQty ? `${r.id}:${Math.max(0, Math.floor(Number(r.qty) || 0))}` : String(r.id)))
        .join(',')
}

/** PDF এনে আড়ালের ফ্রেমে ছাপা — ছাপার ডায়ালগ এই পাতাতেই; PDF না এলে ভুল ছোঁড়ে */
export async function printInPage(action, data) {
    const res = await fetch(action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/pdf' } })
    const type = res.headers.get('content-type') || ''
    if (! res.ok || ! type.includes('pdf')) {
        throw new Error('not a pdf')
    }
    const url = URL.createObjectURL(await res.blob())
    let frame = document.querySelector('iframe[data-label-print-frame]')
    if (! frame) {
        frame = document.createElement('iframe')
        frame.setAttribute('data-label-print-frame', '')
        frame.setAttribute('aria-hidden', 'true')
        frame.tabIndex = -1
        Object.assign(frame.style, { position: 'fixed', right: '0', bottom: '0', width: '1px', height: '1px', border: '0', opacity: '0', pointerEvents: 'none' })
        document.body.appendChild(frame)
    }
    frame.onload = () => {
        try {
            frame.contentWindow.focus()
            frame.contentWindow.print()
        } catch (e) {
            window.open(url, '_blank')
        }
        setTimeout(() => URL.revokeObjectURL(url), 60000)
    }
    frame.src = url
}

export function labelPicker() {
    return {
        q: '',
        onlyChosen: false,
        mode: 'stock',
        copies: 1,
        showShop: true,
        showName: true,
        showColour: true,
        showPrice: false,
        products: 0,
        labels: 0,
        // ⓘ নিচে সাঁটা পটির শর্ত `chosen > 0` — ঘরের পাহারা ([[TheSaveButtonWasOffTheScreenTest]]) এই নামটাই খোঁজে
        chosen: 0,
        sticker: true,
        // ⓘ কোডের ধরন — নমুনায় বারকোড না QR ("কোডের ধরন" ঘর)
        qr: false,
        sampleName: '',
        sampleCode: '',
        samplePrice: '',

        init() {
            const root = this.$root
            this.mode = ['fixed', 'piece'].includes(root.dataset.mode) ? root.dataset.mode : 'stock'
            this.showPrice = root.dataset.price === '1'
            this.paperChanged()
            this.codeChanged()
            this.modeChanged()
        },

        /** সার্ভারের আঁকা সারি → ছোট বস্তু (প্রতিবার DOM থেকে, তাই কোনো সারির হিসাব আলাদা পড়ে থাকে না) */
        rows() {
            return Array.from(this.$root.querySelectorAll('[data-label-row]')).map((el) => {
                // ⓘ পণ্যের ঘর (products[]) বা পিসের ঘর (pieces[]) — দুটোই `data-label-box`
                const box = el.querySelector('input[data-label-box]')
                const qty = el.querySelector('input[data-label-qty]')

                return { el, box, qty, find: el.dataset.find, category: el.dataset.category, brand: el.dataset.brand,
                    checked: Boolean(box?.checked), qtyValue: qty ? qty.value : '0', name: el.dataset.name, code: el.dataset.code, price: el.dataset.price }
            })
        },

        get summary() {
            return summaryText(this.$root.dataset.summary, this.products, this.labels)
        },

        get nothing() {
            return this.products === 0
        },

        get some() {
            return this.products > 0
        },

        get sheet() {
            return ! this.sticker
        },

        /** "লেবেলে: n" — দোকান, নাম, রং, দাম যতগুলো চালু, আর দাগ (সবসময়); অঙ্ক ইংরেজিতে (ঘরের নিয়ম) */
        get fieldsSummary() {
            const n = [this.showShop, this.showName, this.showColour, this.showPrice].filter(Boolean).length + 1
            const box = this.$root.querySelector('[data-label-fields]')

            return summaryText(box?.dataset.count ?? ':n', n, 0)
        },

        get barcodeSticker() {
            return this.sticker && ! this.qr
        },

        get qrSticker() {
            return this.sticker && this.qr
        },

        codeChanged() {
            const select = this.$root.querySelector('select[name="code"]')
            this.qr = Boolean(select) && select.value === 'qr'
        },

        refresh() {
            const rows = this.rows()
            let shown = 0
            for (const r of rows) {
                const see = visible({ find: r.find, checked: r.checked }, this.q, this.onlyChosen)
                r.el.hidden = ! see
                shown += see ? 1 : 0
            }
            const t = tally(rows.map((r) => ({ checked: r.checked, qty: r.qtyValue })), this.mode, this.copies)
            this.products = t.products
            this.labels = t.labels
            this.chosen = t.products
            const first = rows.find((r) => r.checked) ?? rows[0]
            this.sampleName = first?.name ?? ''
            this.sampleCode = first?.code ?? ''
            this.samplePrice = first?.price ?? ''
            const empty = this.$root.querySelector('[data-label-none]')
            if (empty) {
                empty.hidden = shown > 0
            }
            // ⓘ গ্রুপের চিপ চাপা কি না — সব সদস্য বাছা থাকলে
            for (const chip of this.$root.querySelectorAll('[data-label-group]')) {
                const kind = chip.dataset.kind
                const members = rows.filter((r) => String(r[kind] ?? '') === String(chip.dataset.value))
                chip.setAttribute('aria-pressed', members.length > 0 && members.every((r) => r.checked) ? 'true' : 'false')
            }
        },

        /** "সব বাছুন" / "সব বাদ" — যা এখন দেখা যাচ্ছে (খোঁজার ভেতরে); লুকানোগুলোর বাছাই যেমন ছিল */
        selectAll() {
            this.setVisible(true)
        },

        selectNone() {
            this.setVisible(false)
        },

        /** ছাপার পরে — খোঁজায় লুকানো সারিও, সব বাছাই খালি */
        clearAll() {
            for (const r of this.rows()) {
                if (r.box) {
                    r.box.checked = false
                }
            }
            this.refresh()
        },

        setVisible(on) {
            for (const r of this.rows()) {
                if (! r.el.hidden && r.box) {
                    r.box.checked = on
                }
            }
            this.refresh()
        },

        toggleOnly() {
            this.onlyChosen = ! this.onlyChosen
            this.refresh()
        },

        toggleGroup(event) {
            const chip = event.currentTarget
            const rows = this.rows()
            const kind = chip.dataset.kind
            const on = groupTarget(rows.map((r) => ({ [kind]: r[kind], checked: r.checked })), kind, chip.dataset.value)
            for (const r of rows) {
                if (String(r[kind] ?? '') === String(chip.dataset.value) && r.box) {
                    r.box.checked = on
                }
            }
            this.refresh()
        },

        /** মজুদের সমান হলে প্রতিটার ঘর চলে, নির্দিষ্ট হলে ঘরগুলো বন্ধ (ফর্মে যায় না — সার্ভার তখন `copies` নেয়) */
        modeChanged() {
            for (const input of this.$root.querySelectorAll('input[data-label-qty]')) {
                input.disabled = this.mode !== 'stock'
            }
            this.refresh()
        },

        /** শ্রেণি/ব্র্যান্ডের ভাঁজ-করা মেনু (<details>) — বাইরে চাপলে বা Esc-এ বন্ধ; চিপ চাপলে খোলা থাকে (কয়েকটা বাছা যায়) */
        /** ব্র্যান্ড/শ্রেণির মেনুর খোঁজা — নামে মিললে দেখায়, নইলে লুকায় */
        filterGroups(event) {
            const box = event.currentTarget
            const panel = box.closest('[data-label-groups]')
            for (const chip of panel ? panel.querySelectorAll('[data-label-group]') : []) {
                chip.hidden = ! groupMatches(chip.dataset.find ?? '', box.value)
            }
        },

        closeMenu() {
            if (this.$el && this.$el.open) {
                this.$el.open = false
            }
        },

        /**
         * জমার আগে: বাছাই এক ঘরে, সারির ঘরগুলো এই একবার বন্ধ (ফর্মে যায় না), তারপর আবার খোলা।
         * ⭐ ছাপা এই পাতাতেই — PDF আড়ালের ফ্রেমে, ছাপার ডায়ালগ সরাসরি; নতুন ট্যাব নেই, বন্ধ করার কিছু নেই (মালিক, ২০ ডিসেম্বর ২০২৬)।
         * ⓘ PDF না এলে (ভুলের বার্তা) আগের মতো নতুন ট্যাবে জমা — বার্তাটা দেখা যায়।
         */
        pack(event) {
            const rows = this.rows()
            const field = this.$root.querySelector('input[data-label-pack]')
            if (! field) {
                return
            }
            const withQty = this.mode === 'stock'
            field.value = packRows(rows.map((r) => ({ id: r.box?.value, checked: r.checked, qty: r.qtyValue })), withQty)
            const off = []
            for (const r of rows) {
                for (const input of [r.box, r.qty]) {
                    if (input && ! input.disabled) {
                        input.disabled = true
                        off.push(input)
                    }
                }
            }
            const form = this.$root
            const restore = () => {
                for (const input of off) {
                    input.disabled = false
                }
                field.value = ''
            }

            if (event && typeof window.fetch === 'function' && typeof URL.createObjectURL === 'function') {
                event.preventDefault()
                const data = new FormData(form)
                const packed = field.value
                restore()
                // ⭐ ছাপায় গেলে বাছাই খালি — রেখে দিলে পরের ছাপায় একই লেবেল আবার যেত (মালিক, ২০ ডিসেম্বর ২০২৬)
                printInPage(form.action, data).then(() => this.clearAll()).catch(() => {
                    // ⓘ PDF আসেনি — আগের পথে, নতুন ট্যাবে (ভুলের বার্তা সেখানে দেখা যায়)
                    field.value = packed
                    for (const input of off) {
                        input.disabled = true
                    }
                    HTMLFormElement.prototype.submit.call(form)
                    setTimeout(restore, 0)
                })

                return
            }

            setTimeout(restore, 0)
        },

        paperChanged() {
            const select = this.$root.querySelector('select[name="paper"]')
            this.sticker = ! select || String(select.value).startsWith('label-')
        },
    }
}
