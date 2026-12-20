/*
 * মডিউলের ফর্মগুলোর ছোট যুক্তি — খাত, ভাউচার, জমা, মাল, রান্নাঘর।
 *
 * ⓘ সবগুলো আগে ব্লেডের `x-data="{ … }"`-এ লেখা ছিল। ১৯ সেপ্টেম্বর ২০২৬-এ
 * এখানে এসেছে (নিরীক্ষার ধাপ ৩.১), কারণ CSP-Alpine অ্যাট্রিবিউটের ভিতরে
 * পদ্ধতি, `?.`, `=>`, `Math` — কিছুই পড়তে পারে না। বিস্তার [[shell.js]]-এ।
 *
 * ⚠️ যুক্তি বদলায়নি — হুবহু সরানো। কেবল `$refs`/`$el`-এর আগে `this.` বসেছে,
 * কারণ ব্লেডে ওগুলো Alpine-এর `with`-এর ভিতরে ছিল আর এখানে সাধারণ JS।
 */

import { taka } from './money.js'
import { formUrl, PART_HEADER, PART_VALUE, placeParts } from '../list-swap.js'


/*
 * খাতের ফর্ম — বাবা বাছলে পরের কোড আর ধরন (নগদ/ব্যাংক/MFS) আসে।
 * ⓘ ডাকটা ব্যর্থ হলে চুপ: ঘরটা খালি রাখলে সার্ভার নিজেই নম্বর বসায়।
 */
export function coaForm ({ parent = '', isGroup = false, isNew = false, kind = '', url }) {
    return {
        busy: false,
        parent,
        isGroup,
        isNew,
        kind,
        suggested: '',

        init () {
            this.preview()
        },

        async preview () {
            const wantsCode = this.isNew
            const address = new URL(url, window.location.origin)
            address.searchParams.set('parent', this.parent)
            address.searchParams.set('group', this.isGroup ? '1' : '0')

            try {
                const response = await fetch(address, { headers: { Accept: 'application/json' } })

                if (! response.ok) {
                    this.suggested = ''

                    return
                }

                const body = await response.json()
                this.suggested = wantsCode ? (body.code ?? '') : ''
                this.kind = body.money_kind ?? ''
            } catch {
                this.suggested = ''
            }
        },

        guard (event) {
            if (this.busy) {
                event.preventDefault()
            } else {
                this.busy = true
            }
        },
    }
}

/*
 * বাতিলের কারণ — বাধ্যতামূলক, কারণ কারণ ছাড়া বাতিল হওয়া কাগজ পরে কেউ
 * ব্যাখ্যা করতে পারে না। ⓘ না লিখলে জমাটাই থামে।
 */
export function reasonPrompt ({ question, empty = null }) {
    return {
        /*
         * ⛔ "বাতিল চাপা" আর "ফাঁকা কারণ" আলাদা — ২৭ সেপ্টেম্বর ২০২৬, লাইভে ধরা।
         *
         * ⓘ `prompt()` বাতিল চাপলে `null` দেয় — মানুষ মত বদলেছেন, চুপ থাকাই
         * ঠিক। ফাঁকা রেখে ঠিক চাপলে দেয় `''` — মানুষ বাতিল করতেই চান, তাই
         * কেন আটকাল সেটা বলতে হবে। ⚠️ আগে দুইটাই চুপচাপ থামত, আর শুধু স্পেস
         * লেখা কারণ "আছে" ধরে জমা যেত, তারপর সার্ভার ফেরাত।
         */
        ask (event) {
            const reason = prompt(question)

            if (reason === null) {
                event.preventDefault()

                return
            }

            if (reason.trim() === '') {
                event.preventDefault()
                alert(empty || question)

                return
            }

            this.$refs.reason.value = reason.trim()
        },
    }
}

/*
 * সহজ ভাউচারের বাক্স — খাত, পক্ষ, টাকার শ্রেণি, আর পক্ষের বকেয়া।
 */
export function simpleVoucherBox (config) {
    return {
        from: config.from ?? '',
        credit: config.credit ?? [],
        partyType: config.partyType ?? '',
        partyId: config.partyId ?? '',
        parties: config.parties ?? [],
        cats: config.cats ?? [],
        catId: config.catId ?? '',
        subId: config.subId ?? '',
        dueUrl: config.dueUrl,
        due: null,
        dueBusy: false,

        get onCredit () {
            return this.credit.includes(Number(this.from))
        },

        get partyOptions () {
            return this.parties.filter(p => p.type === this.partyType)
        },

        get parentCats () {
            return this.cats.filter(c => c.parent_id === null)
        },

        get subCats () {
            return this.cats.filter(c => String(c.parent_id) === String(this.catId))
        },

        /*
         * ⭐ চিহ্নটাই বাক্যটা বদলে দেয় — ডেবিট − ক্রেডিট ধনাত্মক মানে তিনি
         * আমাদের দেবেন। ⚠️ কেবল সংখ্যা দেখালে সরবরাহকারীর ঘরে "−৫,০০০"
         * বসত আর কেউ ভাবতেন হিসাবে গোলমাল।
         */
        get dueText () {
            const n = Number(this.due)
            const shown = taka(Math.abs(n))

            return shown + ' — ' + (n < 0 ? config.weOweThem : config.theyOweUs)
        },

        /* ধরন বদলালে মানুষটাও — নাহলে ভুল পক্ষের খতিয়ানে টাকা বসত */
        resetParty () {
            this.partyId = ''
            this.due = null
        },

        loadDue () {
            this.due = null

            if (! this.partyType || ! this.partyId) {
                return
            }

            this.dueBusy = true

            fetch(this.dueUrl + '?party_type=' + encodeURIComponent(this.partyType)
                    + '&party_id=' + encodeURIComponent(this.partyId),
            { headers: { Accept: 'application/json' } })
                .then(r => r.ok ? r.json() : null)
                .then(d => { this.due = (d && d.known) ? d.amount : null })
                .catch(() => { this.due = null })
                .finally(() => { this.dueBusy = false })
        },

        /* শ্রেণি বাছলে খাত নিজে বসে — আসল নিয়মটা সার্ভারে, এটা সুবিধা */
        pickCategory () {
            this.subId = ''
            this.applyAccount(this.catId)
        },

        pickSub () {
            this.applyAccount(this.subId || this.catId)
        },

        applyAccount (id) {
            const row = this.cats.find(c => String(c.id) === String(id))

            if (row && row.account_id) {
                this.from = String(row.account_id)
            }
        },

        init () {
            this.loadDue()
        },
    }
}

/* নতুন জমা — ধরনের আকৃতি অনুযায়ী ঘর; ব্যক্তিগত ধরনে মালিকই ধারক */
export function depositOpener ({ kinds = {}, kindId = '', heldBy = '' }) {
    return {
        kinds,
        kindId,
        heldBy,

        get shape () {
            return this.kinds[this.kindId]?.shape ?? null
        },

        get personalOnly () {
            return this.kinds[this.kindId]?.personal ?? false
        },

        init () {
            this.$watch('personalOnly', (only) => {
                if (only) {
                    this.heldBy = 'owner'
                }
            })

            if (this.personalOnly) {
                this.heldBy = 'owner'
            }
        },
    }
}

/*
 * ⭐ বোতামটা ঘরগুলো বয়ে নেয় — টাকা, বিবরণ, মানুষ — রসিদের ঠিকানায়।
 * ⓘ [[VoucherController::prefill()]] একটা সাদা তালিকা রাখে; এখানে বেশি
 * পাঠালে কিছু ঘর চুপচাপ হারাত।
 */
export function handoffLink () {
    return {
        carry () {
            const form = this.$el.closest('form')

            if (! form) {
                return
            }

            const url = new URL(this.$el.href, window.location.origin)
            const pick = {
                amount: ['amount'],
                narration: ['narration', 'reason'],
                party_id: ['person_id'],
            }

            for (const [key, names] of Object.entries(pick)) {
                for (const name of names) {
                    const box = form.querySelector('[name=' + name + ']')

                    if (box && box.value) {
                        url.searchParams.set(key, box.value)
                        break
                    }
                }
            }

            // ⓘ পক্ষের ধরন বসে কেবল যখন সত্যিই একজন বাছা হয়েছে
            if (url.searchParams.has('party_id')) {
                url.searchParams.set('party_type', 'person')
            }

            this.$el.href = url.toString()
        },
    }
}

/*
 * ⛔ এখানে আরেকটা `taka` ছিল, আর সে বিল্ডটাই ভাঙছিল — ২১ সেপ্টেম্বর ২০২৬।
 *
 * ⓘ কমার নিয়ম এক জায়গায় আনার সময় উপরে `money.js` থেকে `taka`
 * আমদানি করা হয়েছে, কিন্তু এই স্থানীয় সংজ্ঞাটা রয়ে গিয়েছিল —
 * "It can not be redeclared here"।
 *
 * ⚠️ ধরা পড়েছে কেবল `npm run build`-এ। কোনো PHP পরীক্ষা, কোনো JS
 * পরীক্ষা এটা ধরেনি (vitest প্রতিটা মডিউল আলাদা পড়ে, একসাথে বাঁধে
 * না)। ⓘ অর্থাৎ ৮৯/৮৯ সবুজ থাকা অবস্থাতেও **লাইভের জন্য কোনো
 * বান্ডিলই তৈরি হত না**।
 *
 * ⭐ ভাগ-করা `taka` বরং কড়া: সে `maximumFractionDigits`-ও বাঁধে, তাই
 * ১২৩৪.৫৬৭৮ আর তিন দশমিকে ছাপা হয় না।
 */

/*
 * নগদ গোনা — দশটা নোট, আর লেখা অঙ্কের সাথে মিলছে কি না।
 * ⓘ না মিললে কথাটা স্পষ্ট করে; রঙ একা যথেষ্ট নয়।
 */
export function noteTally ({ matches = '', differs = '' } = {}) {
    return {
        n: { 1000: 0, 500: 0, 200: 0, 100: 0, 50: 0, 20: 0, 10: 0, 5: 0, 2: 0, 1: 0 },
        written: 0,

        get counted () {
            return Object.entries(this.n)
                .reduce((t, [note, count]) => t + (Number(note) * (Number(count) || 0)), 0)
        },

        get verdict () {
            if (this.counted === this.written) {
                return matches
            }

            return differs
                .replace('__C__', '৳ ' + taka(this.counted))
                .replace('__W__', '৳ ' + taka(this.written))
                .replace('__G__', '৳ ' + taka(Math.abs(this.written - this.counted)))
        },

        money (v) {
            return taka(v)
        },

        readWritten () {
            const box = this.$root.closest('form')?.querySelector('[name=amount]')
            this.written = Number(box?.value || 0)
        },

        init () {
            this.readWritten()
        },
    }
}

/*
 * দাম — ক্রয়, বিক্রয়, মার্কআপ, মার্জিন। সূত্রটা সার্ভারের
 * [[App\Modules\Inventory\Support\Margin]]-এর যমজ; যে ঘরটা শেষ লেখা
 * হলো সেটাই ধ্রুব, বাকিগুলো কেবল আঁকা।
 */
export function productPricing ({ cost = '', sale = '', wsale = '' } = {}) {
    const n = (v) => {
        v = (v ?? '').toString().trim()

        return v !== '' && ! isNaN(v) ? parseFloat(v) : null
    }

    return {
        cost,
        sale,
        markup: '',
        margin: '',
        // ⭐ পাইকারি দর — বিক্রয়মূল্যের হুবহু যমজ, একই ক্রয়মূল্যের উপরে (মালিক, ১৯ ডিসেম্বর ২০২৬)
        wsale,
        wmarkup: '',
        wmargin: '',

        init () {
            this.fromPrices()
        },

        fromPrices () {
            const c = n(this.cost)
            const s = n(this.sale)
            this.markup = (c !== null && c > 0 && s !== null) ? ((s - c) / c * 100).toFixed(2) : ''
            this.margin = (s !== null && s > 0 && c !== null) ? ((s - c) / s * 100).toFixed(2) : ''
            this.fromWPrices()
        },

        fromWPrices () {
            const c = n(this.cost)
            const w = n(this.wsale)
            this.wmarkup = (c !== null && c > 0 && w !== null) ? ((w - c) / c * 100).toFixed(2) : ''
            this.wmargin = (w !== null && w > 0 && c !== null) ? ((w - c) / w * 100).toFixed(2) : ''
        },

        fromWMarkup () {
            const c = n(this.cost)
            const m = n(this.wmarkup)

            if (c === null || c <= 0 || m === null || m <= -100) return

            this.wsale = (c * (100 + m) / 100).toFixed(4)
            const w = n(this.wsale)
            this.wmargin = (w !== null && w > 0) ? ((w - c) / w * 100).toFixed(2) : ''
        },

        fromWMargin () {
            const c = n(this.cost)
            const m = n(this.wmargin)

            if (c === null || c <= 0 || m === null || m >= 100) return

            this.wsale = (c * 100 / (100 - m)).toFixed(4)
            const w = n(this.wsale)
            this.wmarkup = (w !== null && w > 0) ? ((w - c) / c * 100).toFixed(2) : ''
        },

        fromMarkup () {
            const c = n(this.cost)
            const m = n(this.markup)

            if (c === null || c <= 0 || m === null || m <= -100) return

            this.sale = (c * (100 + m) / 100).toFixed(4)
            const s = n(this.sale)
            this.margin = (s !== null && s > 0) ? ((s - c) / s * 100).toFixed(2) : ''
        },

        fromMargin () {
            const c = n(this.cost)
            const m = n(this.margin)

            if (c === null || c <= 0 || m === null || m >= 100) return

            this.sale = (c * 100 / (100 - m)).toFixed(4)
            const s = n(this.sale)
            this.markup = (s !== null && s > 0) ? ((s - c) / c * 100).toFixed(2) : ''
        },
    }
}

/*
 * ⭐ "বারকোড বানান" — দোকানের নিজের EAN-13 সার্ভার থেকে এনে ঘরে বসায় (মালিক, ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ ঘরে আগে থেকে কিছু থাকলে বদলায় না — গায়ের আসল বারকোড মুছে যাওয়ার ভয়।
 */
export function barcodeMaker ({ url = '' } = {}) {
    return {
        busy: false,

        async make () {
            const box = this.$root.querySelector('input[name="barcode"]')
            if (! box || box.value.trim() !== '' || this.busy) return
            this.busy = true
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                if (res.ok) {
                    const data = await res.json()
                    box.value = data.barcode || ''
                    box.dispatchEvent(new Event('input', { bubbles: true }))
                }
            } finally {
                this.busy = false
            }
        },
    }
}

/*
 * ⭐ পণ্য কীভাবে ধরা হবে — পিসের নম্বর, লট, পরিদর্শন, সেবা (মালিক, ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ নম্বরের ধরন নিজে থেকে "সিরিয়াল"; শ্রেণি মোবাইল হলে IMEI। হাতে বাছলে আর নিজে বদলায় না।
 */
export function productTracking ({ serial = false, kind = '', mobile = [], fixed = false } = {}) {
    const ids = (mobile || []).map(String)

    return {
        serial,
        kind,
        touched: fixed,

        init () {
            const pick = document.querySelector('select[name="category_id"]')

            if (pick) {
                if (! this.kind) this.fromCategory(pick.value)
                pick.addEventListener('change', () => this.fromCategory(pick.value))
            }

            if (! this.kind) this.kind = 'serial'
        },

        fromCategory (id) {
            if (this.touched) return
            this.kind = ids.includes(String(id)) ? 'imei' : 'serial'
        },

        chose () {
            this.touched = true
        },
    }
}

/* প্রারম্ভিক মজুদ — দর লেখার সময়েই মোট মূল্য, যাতে ৫০ আর ৫০০ গুলিয়ে না যায় */
export function openingValue () {
    return {
        qty: '',
        rate: '',

        get value () {
            const v = (parseFloat(this.qty) || 0) * (parseFloat(this.rate) || 0)

            return v ? taka(v) : '—'
        },
    }
}

/* সারির তালিকা — যোগ, বাদ, আর কখনো একেবারে খালি নয় */
export function lineRows ({ rows = [], blank = {} } = {}) {
    return {
        rows,

        add () {
            this.rows.push({ ...blank })
        },

        remove (i) {
            this.rows.splice(i, 1)

            if (this.rows.length === 0) {
                this.add()
            }
        },

        init () {
            if (this.rows.length === 0) {
                this.add()
            }
        },
    }
}

/*
 * নাম থেকে কোড — ইংরেজি অক্ষর ও অঙ্ক রেখে গোড়ার তিনটা। সার্ভারের
 * [[CodeFromName]] একই নিয়ম মানে। ⓘ কেউ কোডের ঘরে হাত দিলে আর নড়ে না।
 */
export function codeFromName ({ touched = false } = {}) {
    return {
        touched,

        suggest (name) {
            if (this.touched) return

            const letters = (name || '').replace(/[^A-Za-z0-9]+/g, '')
            this.$refs.code.value = letters.slice(0, 3).toUpperCase()
        },
    }
}

/*
 * রান্নাঘরের মজুদ — বিশ সেকেন্ডে একবার মিলিয়ে দেখা।
 * ⓘ নেট গেলে পুরনো সংখ্যা চুপচাপ রাখা হয় না — উপরে লেখা হয় যে মিলছে না।
 */
export function kitchenBoard ({ at = '', url, every = 20000 }) {
    return {
        at,
        busy: false,
        stale: false,

        init () {
            setInterval(() => this.pull(), every)
        },

        async pull () {
            if (this.busy) {
                return
            }

            this.busy = true

            try {
                const r = await fetch(url, { headers: { Accept: 'application/json' } })

                if (! r.ok) {
                    throw new Error(r.status)
                }

                const d = await r.json()
                this.at = d.at
                this.stale = false

                d.dishes.forEach(dish => {
                    const cell = document.querySelector(`[data-portions='${dish.id}']`)
                    if (cell) { cell.textContent = dish.portions }

                    const row = document.querySelector(`[data-dish='${dish.id}']`)
                    if (row) { row.classList.toggle('is-out', dish.portions === 0) }
                })
            } catch {
                this.stale = true
            } finally {
                this.busy = false
            }
        },
    }
}

/* রান্নাঘরের টিকিট — সংখ্যা বদলালে গোটা পাতা, কারণ reload সৎ */
export function kitchenTickets ({ at = '', url, count = 0, every = 10000 }) {
    return {
        at,
        stale: false,

        init () {
            setInterval(() => this.pull(), every)
        },

        async pull () {
            try {
                const r = await fetch(url, { headers: { Accept: 'application/json' } })

                if (! r.ok) {
                    throw new Error(r.status)
                }

                const d = await r.json()
                this.at = d.at
                this.stale = false

                if (d.tickets.length !== count) {
                    window.location.reload()
                }
            } catch {
                this.stale = true
            }
        },
    }
}

/*
 * নিয়ন্ত্রণ-প্যানেলের সুইচ — কোনটা চালু, আর কয়টা বদল জমেছে।
 * ⓘ বদলগুলো জমে, সেভ হয় একসাথে — "ভ্যাট চালু" আর "ভ্যাটের হার" দলবেঁধে।
 */
export function switchBoard ({ on = {} } = {}) {
    return {
        on,
        changed: {},

        get count () {
            return Object.keys(this.changed).length
        },

        /*
         * ⭐ মডিউল বন্ধ করার আগে নিশ্চিত — সিস্টেম পর্দার নকশা §১, ১০ অক্টোবর ২০২৬: *"বন্ধ করার আগে প্রভাব বলা আর নিশ্চিত
         * করা"*।
         *
         * ⓘ কেবল যে মডিউল চালু ছিল আর এখন টিক তোলা (`data-module-label` সারি, `data-was="1"`) — অন্য কোনো বদলে প্রশ্ন নেই।
         * বার্তা ফর্মের `data-confirm-off`-এ, `:modules` জায়গায় নামগুলো। "না" বললে কিছুই জমা পড়ে না।
         */
        confirmOff (event) {
            const form = event.target
            const off = Array.from(form.querySelectorAll('input[type=checkbox][data-module-label]'))
                .filter((box) => box.dataset.was === '1' && ! box.checked)
                .map((box) => box.dataset.moduleLabel)

            if (off.length === 0) return true

            const ask = (form.dataset.confirmOff || ':modules').replace(':modules', off.join(', '))

            if (! window.confirm(ask)) {
                event.preventDefault()

                return false
            }

            return true
        },

        touch (el) {
            const now = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value

            if (now === el.dataset.was) {
                delete this.changed[el.name]
            } else {
                this.changed[el.name] = true
            }
        },

        /*
         * ⭐ "সব বাছাই" — একটা টিকে গোটা ছকটা।
         *
         * ⚠️ কাজটা এখানে, ব্লেডে নয়: আমাদের Alpine হলো `@alpinejs/csp`,
         * আর ওখানে ইনলাইন এক্সপ্রেশন চলে না — কেবল মেথডের নাম।
         *
         * ⛔ কেবল `box.checked` বসালে হত না। ⓘ তিনটা জিনিস একসাথে
         * নড়তে হয়: DOM-এর টিক, `on` (ব্যাজগুলো ওটা দেখে), আর
         * `changed` (নিচের পটির গুনতি)। ⚠️ একটা বাদ পড়লে পর্দা আর
         * সার্ভার দুই কথা বলত।
         *
         * ⓘ `data-key` ছাড়া ঘরগুলো ছোঁয়া হয় না, তাই একই কম্পোনেন্ট
         * ব্যবহার করা অন্য পর্দাগুলোর আচরণ অবিকল আগের মতো থাকে।
         */
        setAll (el) {
            const form = el.form ?? el.closest('form')

            if (! form) return

            for (const box of form.querySelectorAll('input[type=checkbox][data-key]')) {
                // ⛔ ধরা সারি (যেমন যে মডিউলটা পর্দাটাই ধরে আছে) নড়ে না।
                if (box.disabled) continue

                box.checked = el.checked
                this.on[box.dataset.key] = el.checked
                this.touch(box)
            }
        },

        /*
         * "সব বাছাই" ঘরটা সুইচগুলোর কথা বলে — সব চালু হলে টিক, সব বন্ধ হলে খালি, মিশ্র হলে মাঝের দাগ (তখন চাপলে সব চালু)।
         * ⓘ মিশ্র সারির সুইচ চালু দেখালেও "সবগুলোয় চালু" (`all_on.`) টিক না থাকলে সেটা মিশ্রই।
         */
        followAll (el) {
            const form = el.form ?? el.closest('form')
            const all = form?.querySelector('[data-module-all] input')

            if (! all) return

            const open = [...form.querySelectorAll('input[type=checkbox][data-key]')].filter(box => ! box.disabled)
            const extra = box => box.dataset.key.startsWith('all_on.')
            const switches = open.filter(box => ! extra(box))
            const some = switches.some(box => box.checked) || open.some(box => extra(box) && box.checked)
            const whole = switches.length > 0 && open.every(box => box.checked)

            all.checked = whole
            all.indeterminate = some && ! whole
        },
    }
}

/*
 * খরচের ভাউচার — কাকে, কত কর্তন, আর কোন চালানের মালে ভাগ।
 *
 * ⛔ টিক দিয়ে ভাগ না বসালে ট্যাগটা নীরবে হারাত (১৮ সেপ্টেম্বর ২০২৬) —
 * তাই টিক দিলেই অঙ্কটা অনুপাতে বসে, আর ঘরগুলো খোলা থাকে।
 */
export function expenseFields (config) {
    return {
        head: config.head ?? '',
        payeeType: config.payeeType ?? '',
        payeesByType: config.payeesByType ?? {},
        /*
         * ⛔ সংখ্যা হিসেবে শুরু — পাতা এগুলো লেখা হিসেবে পাঠায় ('0'), আর `(ait + vds)` তখন জোড়া লাগাত ('00'), গুণ নয়; তার উপর
         * `.toFixed(2)` → "Value is not a function", উৎসে কর্তনের সারাংশ কখনো আঁকা হত না (২২ অক্টোবর ২০২৬)। ⓘ কারণটা CSP নয় —
         * a5 মেপেছে, CSP-র Alpine `(a * b).toFixed(2)` ঠিকই আঁকে; ভুলটা লেখার যোগে।
         */
        gross: Number(config.gross ?? 0) || 0,
        ait: Number(config.ait ?? 0) || 0,
        vds: Number(config.vds ?? 0) || 0,
        tagged: config.tagged ?? 0,
        bills: config.bills ?? [],
        basis: config.basis ?? 'qty',
        amount: config.amount ?? 0,
        picked: config.picked ?? [],
        ...(config.texts ?? {}),

        get payeeList () {
            return this.payeesByType[this.payeeType] ?? []
        },

        /*
         * কাটা — উৎসে কর আর উৎসে ভ্যাট একসাথে, সংখ্যায়।
         * ⛔ পাতা দুটো টাকা লেখা হিসেবে পাঠায় ('0', ভাসমান সংখ্যা নয়), আর মুছে ফেলা ঘরও লেখা ('')। তাই `ait + vds`
         * জুড়ে '00' হত, `.toFixed` থাকত না, আর খরচের ভাউচার খুলতেই "Value is not a function", সারাংশের লাইন ফাঁকা
         * (bd9447f88, ১৯ সেপ্টেম্বর থেকে; a6, ২৪ অক্টোবর ২০২৬)।
         */
        get deducted () {
            return (Number(this.ait) || 0) + (Number(this.vds) || 0)
        },

        /* হাতে যাবে — বিলের মোট থেকে কর্তন বাদ */
        get net () {
            return Math.max(0, this.gross - this.ait - this.vds)
        },

        /* ⓘ লেখাগুলো এখানে, পর্দার প্রকাশে নয় — যোগ একটাই জায়গায়, [[deducted]] */
        get deductedText () {
            return this.deducted.toFixed(2)
        },

        get netText () {
            return this.net.toFixed(2)
        },

        /* একটাও চালান বাছা হয়নি মানে পরোক্ষ খরচ — মালিকের নিয়ম */
        get isDirect () {
            return this.tagged > 0
        },

        setAmount (amount) {
            this.amount = amount
            this.spread()
        },

        toggle (i, on) {
            this.picked = on
                ? [...this.picked, i]
                : this.picked.filter(x => x !== i)

            this.tagged = this.picked.length
            this.spread()
        },

        /*
         * ⚠️ হাতে লেখা ভাগ মুছে যায় না — কেবল খালি ঘরগুলো ভরে। শেষ সারিটা
         * বিয়োগ করে বসে, যাতে পয়সার গোলে যোগফল না সরে।
         */
        spread () {
            const total = Number(this.amount) || 0

            if (total <= 0 || this.picked.length === 0) return

            let left = total
            const empty = []

            this.picked.forEach(i => {
                const box = this.$refs['share' + i]
                if (! box) return

                const typed = parseFloat(box.value)

                if (Number.isFinite(typed) && typed > 0) {
                    left -= typed
                } else {
                    empty.push(i)
                }
            })

            if (empty.length === 0 || left <= 0) return

            const weightOf = i => {
                const bill = this.bills[i] || {}
                const w = this.basis === 'value' ? bill.value : bill.qty

                return Number(w) || 0
            }

            let sum = empty.reduce((t, i) => t + weightOf(i), 0)

            // ⓘ অনুপাতের ভিত্তি না থাকলে সমান ভাগ — শূন্যে ভাগের চেয়ে সৎ
            const equal = sum <= 0

            if (equal) sum = empty.length

            let placed = 0

            empty.forEach((i, n) => {
                const w = equal ? 1 : weightOf(i)
                const share = n === empty.length - 1
                    ? left - placed
                    : Math.round((left * w / sum) * 100) / 100

                placed += share
                this.$refs['share' + i].value = share.toFixed(2)
            })
        },
    }
}

/*
 * ব্যাংকের সুবিধার ফর্ম — ধরন, শাখা, আর কিস্তির দুই দিকের অঙ্ক।
 * ২০ সেপ্টেম্বর ২০২৬, মালিকের নির্দেশে।
 *
 * ── ⭐ কিস্তি দুই দিকেই ──────────────────────────────────────────────
 * মালিকের কথা: *"markup marjin sales price er moto"*। অর্থাৎ সীমা, হার
 * ও কিস্তির সংখ্যা দিলে কিস্তির অঙ্ক বসে; আর ব্যাংকের কাগজে অন্য অঙ্ক
 * লেখা থাকলে সেটা টাইপ করলে **হার** নতুন করে বসে।
 *
 * ⛔ কোনো দিকই মানুষের টাইপ করা ঘর চুপচাপ মুছে দেয় না: যে ঘরে হাত পড়ে
 * সেটাই সত্যি, আর অন্যটা তার থেকে হিসাব হয়। ⚠️ ব্যাংকের কাগজই শেষ কথা;
 * আমাদের অঙ্ক কেবল সাহায্য।
 *
 * ── ⓘ সরল সুদ, EMI নয় ───────────────────────────────────────────────
 * মোট শোধ = আসল + আসল × হার × বছর, আর কিস্তি = মোট ÷ সংখ্যা। বাংলাদেশে
 * মেয়াদি ঋণের কাগজে এভাবেই লেখা থাকে (flat)। ⚠️ EMI ধরলে আমাদের সংখ্যা
 * ব্যাংকের কাগজের সাথে মিলত না, আর মানুষ ভাবতেন কোনোটা ভুল।
 *
 * ── ⭐ ব্যাংক বাছলে শাখা ─────────────────────────────────────────────
 * ⓘ শাখার নামগুলো পাতার সাথেই আসে (`branches`), তাই কোনো fetch নেই।
 * ⛔ ঘরটা **ভরে, আটকায় না**: এক ব্যাংকের বহু শাখা, আর সুবিধাটা অন্য
 * শাখার হতেই পারে। ⚠️ আর কেউ আগে থেকে কিছু লিখে থাকলে সেটা রাখা হয় —
 * টাইপ করা জিনিস নীরবে বদলে গেলে ফর্মের উপর বিশ্বাস চলে যায়।
 */
/*
 * মাসিক কিস্তি — ক্ষয়িষ্ণু জেরে (reducing balance)।
 *
 *     EMI = P × r × (1+r)ⁿ ÷ ((1+r)ⁿ − 1),  r = বার্ষিক হার ÷ 12 ÷ 100
 *
 * ⓘ হার শূন্য হলে সোজা ভাগ, নাহলে শূন্য দিয়ে ভাগ পড়ত।
 */
function emi (principal, annualRate, months) {
    const r = annualRate / 12 / 100

    if (r <= 0) return principal / months

    const growth = Math.pow(1 + r, months)

    return principal * r * growth / (growth - 1)
}

/*
 * ক্ষয়িষ্ণু জেরে `left`টা কিস্তি বাকি থাকলে এখন কত পাওনা।
 *
 * ⓘ বাকি কিস্তিগুলোর বর্তমান মূল্য — যোগ করে নয়, সূত্রে। ⚠️ কেবল
 * `কিস্তি × বাকি` লিখলে ভবিষ্যতের সুদটাও আজকের বকেয়ায় ঢুকে যেত, আর
 * সংখ্যাটা ব্যাংকের কাগজের চেয়ে অনেক বড় দেখাত।
 */
function balanceLeft (instalment, annualRate, left) {
    const r = annualRate / 12 / 100

    if (r <= 0) return instalment * left

    return instalment * (1 - Math.pow(1 + r, -left)) / r
}

/*
 * উল্টো দিক — এই বকেয়াটা আর কয়টা কিস্তির সমান।
 *
 * ⛔ `fromInstalment()`-এর মতো দ্বিভাজন লাগে না, সূত্রটা সোজাসুজি
 * উল্টানো যায়। ⚠️ তবে বকেয়া সুদহীন সিলিংয়ের (`কিস্তি ÷ r`) সমান বা
 * বেশি হলে লগারিদমটা সংজ্ঞাহীন — তখন ব্যাংক এই কিস্তিতে টাকাটা
 * কোনোদিনই শোধ হয় না বলছে, আর `null` ফিরিয়ে ঘরটা ছোঁয়াই হয় না।
 */
function countLeft (instalment, annualRate, balance) {
    const r = annualRate / 12 / 100

    if (instalment <= 0) return null
    if (r <= 0) return balance / instalment

    const shrink = 1 - balance * r / instalment

    if (shrink <= 0) return null

    return -Math.log(shrink) / Math.log(1 + r)
}

export function bankFacilityForm ({
    kind = 'cc', branches = {}, branch = '', typedBranch = false, running = false,
    count = '', instalment = '', rate = '', limit = '',
    paid = '', left = '', outstanding = '',
} = {}) {
    const n = (v) => {
        v = (v ?? '').toString().trim()

        return v !== '' && ! isNaN(v) ? parseFloat(v) : null
    }

    return {
        kind,
        branches,
        branch,
        typedBranch,
        running,

        limit,
        rate,
        count,
        instalment,

        /*
         * ⭐ চলতি ঋণের তিনটা ঘর — মালিকের নির্দেশ, ২১ সেপ্টেম্বর ২০২৬:
         * *"কয়টা কিস্তি ইতিমধ্যে দেওয়া … তার পর বাকি আর কত কিস্তি
         * রয়েছে auto আসবে, তার পর আজকের বকেয়া outstanding auto আসবে,
         * যেকোনো একটা দিলে বাকিগুলো auto হবে"*।
         *
         * ⓘ তিনটাই একই সত্যের তিন রূপ, তাই যেটা হাতে আছে সেটাই দেওয়া
         * যায়: কেউ জানেন কয়টা দিয়েছেন, কেউ ব্যাংকের কাগজে বকেয়াটা
         * দেখেন। ⚠️ একটাকে "আসল" ধরে বাকি দুইটা কেবল দেখানো হলে যাঁর
         * হাতে অন্য সংখ্যাটা আছে তাঁকে মাথায় হিসাব করতে হত।
         */
        paid,
        left,
        outstanding,

        /* ⓘ ধরনটা বদলালে কোন ঘরগুলো থাকবে — পর্দার `x-show` এগুলোই পড়ে */
        get hasInstalments () {
            return this.kind === 'term' || this.kind === 'ltr' || this.kind === 'lease'
        },

        get hasRenewal () {
            return this.kind === 'cc'
        },

        get hasExpiry () {
            return this.kind === 'bg'
        },

        get hasInterest () {
            return this.kind !== 'bg'
        },

        /* ব্যাংক বাছা হলো — শাখাটা ভরে দাও, যদি কেউ নিজে কিছু না লিখে থাকেন */
        pickedBank (id) {
            const found = this.branches[id]

            if (this.typedBranch) return
            if (found === undefined || found === null || found === '') return

            this.branch = found
        },

        /* মানুষ নিজে শাখা লিখেছেন — এরপর আর ভরা হয় না */
        branchTyped () {
            this.typedBranch = this.branch.toString().trim() !== ''
        },

        /*
         * সীমা + হার + সংখ্যা → কিস্তির অঙ্ক, ক্ষয়িষ্ণু জেরে।
         *
         * ⛔ আগে সরল সুদে গোনা হত, আর সেটা টাকার ভুল ছিল: ২৫,০০,০০০ ·
         * ১৩.৫৫% · ৩৬ কিস্তিতে পর্দা বলত ৯৭,৬৭৩.৬১, ব্যাংক বলে
         * ৮৪,৮৯৮.৯৬ — তিন বছরে ৪.৬ লাখ টাকার ফারাক (মালিক ধরেছেন,
         * ২১ সেপ্টেম্বর ২০২৬)।
         *
         * ⓘ সূত্রটা সার্ভারেও হুবহু এক ([[LoanSchedule::instalment]]) —
         * পর্দা আর খাতা দুই সংখ্যা বললে কোনটা সত্যি তা বলা যেত না।
         */
        fromTerms () {
            const p = n(this.limit)
            const r = n(this.rate)
            const c = n(this.count)

            if (p === null || p <= 0 || c === null || c < 1) return

            this.instalment = emi(p, r === null ? 0 : r, c).toFixed(2)
        },

        /*
         * কিস্তির অঙ্ক টাইপ হলো → হার নতুন করে।
         *
         * ⓘ ক্ষয়িষ্ণু জেরে হারটা সূত্র উল্টে বের করা যায় না — তাই
         * দ্বিভাজন: শূন্য থেকে শুরু করে দুই পাশ থেকে চেপে আসা। ⚠️ ষাট
         * ধাপে পয়সার নিচে নেমে যায়, আর সেটা ব্রাউজারে চোখেই পড়ে না।
         */
        fromInstalment () {
            const p = n(this.limit)
            const c = n(this.count)
            const a = n(this.instalment)

            if (p === null || p <= 0 || c === null || c < 1 || a === null) return

            // ⛔ সুদহীন কিস্তির চেয়ে কম হলে হার ঋণাত্মক হত — ব্যাংক তা দেয় না
            /*
             * ⛔ আগে এখানে শর্ত ছাড়াই `this.rate = '0.00'` বসত, আর
             * সেটাই লাইভে *"সুদের হার সংরক্ষণের পরে ০% হয়ে যায়"*
             * ফলাত (২৬ সেপ্টেম্বর ২০২৬)।
             *
             * ⚠️ এই ফাংশন বাঁধা `x-on:input`-এ, তাই **প্রতিটা কী-চাপে**
             * চলে। ⓘ ৮৪,৮৯৮ লিখতে গিয়ে মাঝপথের মানগুলো হয় ৮, ৮৪,
             * ৮৪৮… আর প্রতিটাই সুদহীন কিস্তির চেয়ে কম — তাই মানুষটা
             * হার লিখে রাখলেও সেটা মুছে যেত।
             *
             * ⭐ তাই শূন্য বসানো হয় কেবল যখন ঘরটা খালি — হিসাবটা
             * তখনও হয়, কিন্তু মানুষের লেখা কিছু মুছে দেওয়া হয় না।
             * ⓘ নিয়মটা এই ফাইলের নিজের পরীক্ষায় আগে থেকেই লেখা ছিল —
             * *"মানুষের টাইপ করা জিনিস মুছে যায় না"* — কেবল অসম্পূর্ণ
             * অবস্থাটা ঢাকা পড়েনি।
             */
            if (a <= p / c) {
                if (this.rate === '' || this.rate === null || this.rate === undefined) {
                    this.rate = '0.00'
                }

                return
            }

            let low = 0
            let high = 100

            for (let i = 0; i < 60; i++) {
                const mid = (low + high) / 2

                if (emi(p, mid, c) > a) {
                    high = mid
                } else {
                    low = mid
                }
            }

            this.rate = ((low + high) / 2).toFixed(2)
        },

        /* কয়টা দেওয়া হয়েছে টাইপ হলো → বাকি কয়টা, আর আজকের বকেয়া */
        fromPaid () {
            const c = n(this.count)
            const p = n(this.paid)

            if (c === null || c < 1 || p === null || p < 0 || p > c) return

            this.left = String(c - p)
            this.drawnFromLeft(c - p)
        },

        /* বাকি কয়টা টাইপ হলো → কয়টা দেওয়া, আর আজকের বকেয়া */
        fromLeft () {
            const c = n(this.count)
            const l = n(this.left)

            if (c === null || c < 1 || l === null || l < 0 || l > c) return

            this.paid = String(c - l)
            this.drawnFromLeft(l)
        },

        /*
         * আজকের বকেয়া টাইপ হলো → আর কয়টা কিস্তি, আর কয়টা দেওয়া হয়েছে।
         *
         * ⓘ ব্যাংকের কাগজে বকেয়াটাই লেখা থাকে, কিস্তির গোনা নয় — তাই
         * এই দিকটাই সবচেয়ে বেশি ব্যবহার হবে।
         */
        fromOutstanding () {
            const c = n(this.count)
            const a = n(this.instalment)
            const b = n(this.outstanding)

            if (c === null || c < 1 || a === null || a <= 0 || b === null || b <= 0) return

            const l = countLeft(a, n(this.rate) ?? 0, b)

            if (l === null) return

            const rounded = Math.min(c, Math.max(0, Math.round(l)))

            this.left = String(rounded)
            this.paid = String(c - rounded)
        },

        /*
         * ⚠️ বকেয়াটা কেবল তখনই বসে যখন কিস্তির অঙ্কটা জানা — নাহলে
         * গোনার মতো কিছুই নেই, আর ০ বসিয়ে দিলে সেটা একটা **উত্তর**
         * হিসেবে পড়া হত।
         */
        drawnFromLeft (left) {
            const a = n(this.instalment)

            if (a === null || a <= 0) return

            this.outstanding = balanceLeft(a, n(this.rate) ?? 0, left).toFixed(2)
        },
    }
}

/*
 * ব্যাংকের সুবিধা — এখনো কত তোলা যাবে: স্টক × (১ − মার্জিন) থেকে ব্যবহৃত বাদ।
 * ⛔ কেবল দেখানো, সংরক্ষণ হয় না — আসল হিসাব খতিয়ানের।
 */
export function drawingPower ({ stock = 0, margin = 30, drawn = 0 } = {}) {
    return {
        stock,
        margin,
        drawn,

        get limit () {
            return this.stock * (1 - this.margin / 100)
        },

        get drawable () {
            return new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2 })
                .format(Math.max(0, this.limit - this.drawn))
        },

        get sum () {
            const f = new Intl.NumberFormat('en-IN')

            return f.format(this.stock) + ' - ' + this.margin + '% = ' + f.format(this.limit)
        },
    }
}

/*
 * পণ্যের প্যাকের টেবিল — "১ কার্টন = ১২ বক্স", আর পাশে "= ২৮৮ পিস"।
 * ধাপ ৪খ, ২০ সেপ্টেম্বর ২০২৬।
 *
 * ⓘ মালিকের বাক্যটাই নকশা: *"২৪ পিসে এক বক্স, ১২ বক্সে এক কার্টন"*। তাই
 * প্রতিটা সারি অন্য একটা এককের হিসাবে লেখা যায়, আর base-এ কত সেটা এখানে
 * গুণ করে দেখানো হয় — টাইপ করার সাথে সাথেই, যাতে ভুলটা জমা দেওয়ার আগেই
 * চোখে পড়ে।
 *
 * ⚠️ এই সংখ্যাটা কেবল দেখানোর — আসল হিসাব আর পাহারা সার্ভারে
 * ([[ProductPackService]])। ⛔ দুই জায়গায় দুই নিয়ম হলে পর্দা এক সংখ্যা
 * দেখাত আর মজুদে বসত আরেকটা।
 */
export function productPacks ({ rows = [], base = 0, baseName = '', names = {}, defaults = {} } = {}) {
    return {
        rows,
        base,
        baseName,
        names,

        /*
         * কোন কাজে কোন প্যাক আগে থেকে বাছা — কেনা, বেচা, POS, কাউন্টার।
         * ⓘ রেডিও চারটা কলামে, তাই অবস্থাটা এখানে; সারি মুছে ফেললে ঐ
         * কাজের বাছাইটা base-এ ফিরে যায় ([[dropped()]])।
         */
        defaults,

        /*
         * ⛔ একক বদলালে base-ও বদলায় — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ── ⚠️ মালিক যা দেখতেন ─────────────────────────────
         * *"একক পরিবর্তন করতে গেলে এটা দেখায় কেন"* — সংরক্ষণে চারবার
         * *"ডিফল্ট হিসেবে যে প্যাক বাছা হয়েছে, সেটা এই পণ্যের টেবিলে
         * নেই"*। ⓘ চারবার, কারণ চারটা কাজের চারটা ডিফল্ট
         * ([[ProductPackService::KINDS]])।
         *
         * ── ⛔ কেন ─────────────────────────────────────────
         * `base` পাতা আঁকার সময়ে বসানো হত (`$product->unit_id`), আর
         * "base" বাছলে রেডিওটা **ঐ আইডিটাই** পাঠায়, শূন্য নয়। তাই
         * উপরে একক বদলালেও রেডিওগুলো **পুরনো** এককের আড়াইডি পাঠাত।
         * সার্ভার আগে নতুন এককটা বসায়, তারপর দেখে পাঠানো ডিফল্টটা নতুন
         * base-ও নয়, প্যাকের তালিকাতেও নেই — তখন চারটা অস্বীকার।
         *
         * ⓘ তাই এককের ঘরটা শোনা হয়। যে ডিফল্টগুলো পুরনো base-এর
         * দিকে তাকিয়ে ছিল, তারা নতুনটায় যায় — হুবহু [[dropped()]]-এর নিয়মে।
         * ⚠️ যেগুলো সতি্যিকারের প্যাকের দিকে তাকিয়ে, তারা যেখানে ছিল
         * সেখানেই থাকে — একক বদলালে "কার্টনে কিনি" বাতিল হওয়ার কারণ নেই।
         */
        init () {
            const field = this.$el.closest('form')?.querySelector('[name="unit_id"]')

            if (!field) {
                return
            }

            field.addEventListener('change', () => this.baseBecame(field.value))
        },

        /** নতুন base — নামও সাথে যায়, নাহলে সারিটা পুরনো নাম নিয়ে বসে থাকত */
        baseBecame (unitId) {
            const was = this.base
            const now = Number(unitId) || 0

            if (now === was) {
                return
            }

            this.base = now
            this.baseName = this.nameOf(now)

            for (const kind of ['purchase', 'sales', 'pos', 'counter']) {
                if (String(this.defaults[kind]) === String(was)) {
                    this.defaults[kind] = now
                }
            }
        },

        add () {
            this.rows.push({ unit_id: '', per_qty: '', per_unit_id: '', barcode: '' })
        },

        remove (i) {
            const gone = this.rows[i].unit_id

            this.rows.splice(i, 1)
            this.dropped(gone)
        },

        /** সরানো এককটা কোনো কাজের ডিফল্ট থাকলে সেটা base-এ ফেরে */
        dropped (unitId) {
            for (const kind of ['purchase', 'sales', 'pos', 'counter']) {
                if (String(this.defaults[kind]) === String(unitId)) {
                    this.defaults[kind] = this.base
                }
            }
        },

        /** এককের নাম — id থেকে; অচেনা হলে ফাঁকা */
        nameOf (id) {
            return this.names[String(id)] || ''
        },

        /*
         * base-এ কত — শিকল ধরে, সার্ভারের [[ProductPackService::factors()]]-এর
         * একই নিয়মে: যার "কিসের" জানা, সে মেটে; কেউ না মিটলে বাকিরা চক্রে।
         */
        factors () {
            const known = {}
            known[String(this.base)] = 1

            let left = this.rows.filter(row => row.unit_id && row.per_qty)
            let moved = true

            while (left.length > 0 && moved) {
                moved = false
                const still = []

                for (const row of left) {
                    const per = String(row.per_unit_id || this.base)

                    if (known[per] !== undefined) {
                        known[String(row.unit_id)] = known[per] * parseFloat(row.per_qty)
                        moved = true
                    } else {
                        still.push(row)
                    }
                }

                left = still
            }

            return known
        },

        /** এক সারির পাশে যা লেখা থাকে — "= ২৮৮ পিস", বা চক্র হলে ফাঁকা */
        inBase (row) {
            if (!row.unit_id || !row.per_qty) {
                return ''
            }

            const value = this.factors()[String(row.unit_id)]

            if (value === undefined || !isFinite(value)) {
                return ''
            }

            const shown = Number.isInteger(value) ? String(value) : String(Math.round(value * 1000000) / 1000000)

            return '= ' + shown + ' ' + this.baseName
        },

    }
}

/*
 * ⭐ ছবি বাছলেই পাশে দেখা — মালিক, ৩ অক্টোবর ২০২৬: বিলের লোগো *"upload hole ekhane dekhar bebosta koro"*।
 *
 * ⓘ সংরক্ষণের আগেই বাছা ফাইলটা দেখায় (ব্রাউজারের নিজের অস্থায়ী ঠিকানা, সার্ভারে কিছু যায় না)।
 * ব্যবহার: `x-data="imagePreview({ current: '…' })"`, ফাইলের ঘরে `@change="pick($event)"`, ছবিতে `:src="url"`।
 */
export function imagePreview ({ current = '' } = {}) {
    return {
        url: current,
        picked: false,

        pick (event) {
            const file = event.target.files && event.target.files[0]

            if (this.picked && this.url) {
                URL.revokeObjectURL(this.url)
            }

            this.picked = Boolean(file)
            this.url = file ? URL.createObjectURL(file) : current
        },
    }
}

/*
 * ⓘ বাইট → "7.7" — MB, ইংরেজি অঙ্কে, বড়জোর এক দশমিক, নিচের দিকে; সার্ভারের [[UploadLimit::megabytes()]]-এর হুবহু একই।
 */
export function megabytesLabel (bytes) {
    const tenths = Math.floor((Number(bytes) * 10) / (1024 * 1024))

    return tenths % 10 === 0 ? String(tenths / 10) : `${Math.floor(tenths / 10)}.${tenths % 10}`
}

/*
 * ⭐ ফাইল তোলার বাংলা বোতাম — পাতা সাজানোর পরিকল্পনা ধাপ ১, ১০ অক্টোবর ২০২৬: *"ব্রাউজারের ইংরেজি 'Choose File' আর
 * দেখাবে না"*।
 *
 * ⓘ ব্রাউজারের ফাইল-ঘর তার লেখা ("Choose File", "No file chosen") নিজের ভাষায় আঁকে, বদলানোর উপায় নেই। ⭐ তাই আসল ঘরটা
 * লুকানো, আর বাংলা বোতাম তার `<label>`; বাছা ফাইলের নাম (বা কয়টা) এখানে রাখা হয়, পর্দা `label` দেখায়।
 * ব্যবহার: `x-data="filePick({ none: '…', many: '… :count …' })"`, ঘরে `@change="pick($event)"`, নামে `x-text="label"`।
 *
 * ⭐ টেনে আনা (রসিদ-পরিশোধ মিল-তালিকা #৩৭, নকশা পাতা ২: "ব্যাংক স্লিপ / স্ক্রিনশট টেনে আনুন বা বাছুন"; ২৫ অক্টোবর ২০২৬):
 * বাক্সে ফাইল ফেললে [[drop()]] **সেই আসল ঘরটাই** ভরে, যেটা বোতাম ভরে — একই নাম, তাই সার্ভার একই নিয়মে দেখে; তারপর ঘরে
 * `change` ছোঁড়ে, ফলে বড় ফাইল ফেরানো ([[pick()]]) আর পাতার নিজের শ্রোতা (স্ক্যানার) বোতামের মতোই চলে।
 * ⛔ ব্রাউজার টেনে আনায় `accept` মানে না — তাই ধরন এখানে মেলানো ([[acceptsFile()]]); একটার ঘরে কয়েকটা ফেললে কিছুই বসে না।
 * ⓘ বাছা ফাইলের নাম `names`-এ, প্রতিটার পাশে "সরান" ([[remove()]]) — সেটাও আসল ঘর বদলে `change` ছোঁড়ে।
 */
export function filePick ({ none = '', many = ':count', max = 0, svgMax = 0, tooBig = '', wrongType = '', oneOnly = '' } = {}) {
    /* ⓘ এই ফাইলের সীমা — `.svg` হলে তার নিজেরটা (থাকলে), নইলে সাধারণটা; ০ মানে সীমা নেই */
    const limitOf = (file) => (svgMax > 0 && /\.svg$/i.test(file.name) ? svgMax : max)

    /* ⓘ বাক্সের আসল ফাইল-ঘর — যে ঘটনা যেখান থেকেই আসুক (বাক্স বা "সরান" বোতাম) */
    const inputOf = (event) => {
        const box = event && event.currentTarget && event.currentTarget.closest
            ? event.currentTarget.closest('[data-file-input]')
            : null

        return box ? box.querySelector('input[type="file"]') : null
    }

    /* ⓘ আসল ঘরে ফাইলগুলো বসানো আর `change` ছোঁড়া — বোতামে বাছার হুবহু পরের ধাপ */
    const fill = (input, files, all) => {
        if (files.length === 0) {
            input.value = ''
        } else if (all && files.length === all.length) {
            input.files = all
        } else if (typeof DataTransfer !== 'undefined') {
            const bag = new DataTransfer()
            files.forEach(file => bag.items.add(file))
            input.files = bag.files
        } else {
            return false
        }

        input.dispatchEvent(new Event('change', { bubbles: true }))

        return true
    }

    return {
        label: none,
        picked: false,
        refused: '',
        names: [],
        over: false,

        /* ⓘ টানা ফাইল বাক্সের উপর — বাক্স জ্বলে, ব্রাউজার ফাইলটা নিজে খোলে না */
        dragOver (event) {
            event.preventDefault()
            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'copy'
            }
            this.over = true
        },

        /* ⓘ বাক্সের বাইরে গেলে — ভিতরের কোনো অংশে ঢুকলে নয় */
        dragLeave (event) {
            const box = event.currentTarget

            if (!box || !event.relatedTarget || !box.contains(event.relatedTarget)) {
                this.over = false
            }
        },

        /**
         * ⭐ ফেলা ফাইল — আসল ঘরে, বোতামের মতোই। ধরন না মিললে বা একটার ঘরে কয়েকটা হলে ঘর অবিকল, পাশে কারণ।
         */
        drop (event) {
            event.preventDefault()
            this.over = false

            const input = inputOf(event)
            const dropped = event.dataTransfer && event.dataTransfer.files ? event.dataTransfer.files : null
            const files = dropped ? Array.from(dropped) : []

            if (!input || input.disabled || files.length === 0) {
                return
            }

            if (!input.multiple && files.length > 1) {
                this.refused = oneOnly

                return
            }

            const wrong = files.find(file => !acceptsFile(file, input.getAttribute('accept')))

            if (wrong) {
                this.refused = wrongType.replace(':name', wrong.name)

                return
            }

            fill(input, files, dropped)
        },

        /* ⓘ একটা বাছা ফাইল সরানো — বাকিগুলো থাকে; শেষটা গেলে ঘর খালি */
        remove (event, index) {
            const input = inputOf(event)

            if (!input) {
                return
            }

            const files = input.files ? Array.from(input.files) : []
            const left = files.filter((file, at) => at !== Number(index))

            if (!fill(input, left, null)) {
                fill(input, [], null)
            }
        },

        /*
         * ⭐ বড় ফাইল বাছার মুহূর্তেই ফেরানো (fe, ২১ অক্টোবর ২০২৬): ঘর খালি করা হয় (তাই জমায় যায় না), পাশে বাংলা বার্তা।
         * ⛔ নইলে লাইভে ৮ MB-র বেশি ফাইল পাঠালে PHP গোটা ফর্ম ফেলে দিত — মানুষ জানতেন না কী হলো।
         */
        pick (event) {
            const files = event.target.files ? Array.from(event.target.files) : []
            const over = files.find(file => limitOf(file) > 0 && file.size > limitOf(file))

            this.refused = over ? tooBig.replace(':mb', megabytesLabel(limitOf(over))) : ''

            if (over) {
                event.target.value = ''
                this.picked = false
                this.label = none
                this.names = []

                return
            }

            this.picked = files.length > 0
            this.names = files.map(file => file.name)
            this.label = files.length === 0
                ? none
                : (files.length === 1 ? files[0].name : many.replace(':count', String(files.length)))
        },
    }
}

/**
 * ⓘ এই ফাইল ঘরের `accept`-এ পড়ে কি না — ব্রাউজারের বাছাইয়ের একই নিয়ম: `.ext` নামের শেষে, `image/*` ধরনের শুরুতে, বাকিটা
 * পুরো ধরন। `accept` না থাকলে সব চলে।
 */
export function acceptsFile (file, accept) {
    const tokens = String(accept || '').split(',').map(token => token.trim().toLowerCase()).filter(token => token !== '')

    if (tokens.length === 0) {
        return true
    }

    const name = String(file && file.name ? file.name : '').toLowerCase()
    const type = String(file && file.type ? file.type : '').toLowerCase()

    return tokens.some(token => {
        if (token.startsWith('.')) {
            return name.endsWith(token)
        }

        if (token.endsWith('/*')) {
            return type.startsWith(token.slice(0, -1))
        }

        return type === token
    })
}

/**
 * ⭐ শুধু চেক ছাপা — বই বাছা, পরের নম্বর, নতুন বইয়ের প্রথম পাতা (মালিক, ১১ নভেম্বর ২০২৬; [[ChequePrintController::freePrint()]])।
 *
 * ⓘ আসল ছাপা নতুন ট্যাবে — তারপর এই পাতা নিজেকে নতুন করে, যাতে বইয়ের পরের নম্বর আর খাতা ঠিক থাকে; "পরীক্ষার ছাপা" কিছু বসায় না,
 *   তাই তখন নয়। ⛔ আগে এটা ফর্মে লেখা ছিল (`setTimeout(...)`), যা CSP-Alpine চালায় না — পাতা নতুন হত না (csp-expressions.test.js)।
 */
export function chequeFreeForm ({ book = '', next = {}, first = '' }) {
    return {
        book,
        next,
        first,
        afterSubmit (event) {
            if (event?.submitter?.name === 'test') return
            setTimeout(() => window.location.reload(), 1500)
        },
    }
}

/**
 * ⭐ এক পাতায় কয়টা — বাছলেই তালিকা আবার খোলে, প্রথম পাতা থেকে (মালিক, ১৩ নভেম্বর ২০২৬; [[PerPage]])।
 * ⓘ CSP-Alpine-এ পর্দা থেকে `$el.form.submit()` লেখা যায় না — তাই একটা নামওয়ালা কাজ।
 */
export function perPagePicker () {
    return {
        go (event) {
            const form = event.target.form
            if (form) form.requestSubmit ? form.requestSubmit() : form.submit()
        },
    }
}

/**
 * ⭐ ছাঁকনি প্যানেল — ডান পাশ থেকে (মালিকের অনুমোদিত নমুনা, ১৪ নভেম্বর ২০২৬; [[filter-layout]], [[FilterSet]])।
 *
 * ⓘ টিক দিলে তালিকা তখনই বদলায় না; প্যানেল একই ঠিকানায় `_filter_counts=1` দিয়ে জিজ্ঞেস করে আর প্রতিটা ঘরের সংখ্যা ও
 *   নিচের "Nটা … দেখুন" বসায় — চাপার আগেই জানা যায় কতটা আসবে। "বন্ধ" বা Esc চাপলে টিক খোলার সময়ের মতো ফেরে।
 * ⓘ প্রশ্ন ধীর হলে পুরোনো উত্তর নতুনটার উপর বসে না — কেবল শেষ প্রশ্নের উত্তর নেওয়া হয়।
 */
export function filterPanel () {
    return {
        open: false,
        total: null,
        picked: 0,
        asked: 0,
        liveAsked: 0,
        liveTimer: null,
        saved: [],
        // ⓘ সাধারণ ঘর, গণনা-করা নয় — CSP-Alpine গণনা-করা ঘরের লেখা পর্দায় নিজে বদলায় না
        showText: '',
        pickedText: '',
        init () {
            this.picked = this.countPicked()
            this.paint()
        },
        paint () {
            const tpl = this.$root.dataset.show ?? ''
            this.showText = this.total === null ? (this.$root.dataset.showPlain ?? '') : tpl.replace(':n', Number(this.total).toLocaleString('en-IN'))
            const el = this.$root.querySelector('[data-picked]')
            this.pickedText = this.picked > 0 && el ? el.dataset.picked.replace('#', String(this.picked)) : ''
        },
        form () {
            return document.getElementById(this.$root.dataset.form)
        },
        fields () {
            return Array.from(this.$root.querySelectorAll('.list-filter-drawer [form], .list-filter-drawer input[type="hidden"]'))
        },
        openPanel () {
            this.saved = this.fields().map((el) => [el, el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value])
            this.open = true
            this.refresh()
        },
        closePanel () {
            if (! this.open) return
            // ⓘ তাৎক্ষণিক তালিকায় বাছাই ইতিমধ্যে বসে গেছে — বন্ধ করলে ফেরানো হয় না; কেবল তাৎক্ষণিক নেই এমন পাতায় (রিপোর্ট) আগের মতো ফেরে
            if (! this.liveOn()) {
                for (const [el, was] of this.saved) {
                    if (el.type === 'checkbox' || el.type === 'radio') el.checked = was
                    else if (this.pickerOf(el)) this.setPicker(el, was)
                    else el.value = was
                }
            }
            this.open = false
            this.picked = this.countPicked()
            this.paint()
        },
        countPicked () {
            // ⓘ বাছাইয়ের ঘরে প্রথম মানটাই ডিফল্ট (যেমন "মাপ: বিক্রি") — সেটা বাছা নয়
            return this.fields().filter((el) => {
                if (el.type === 'checkbox' || el.type === 'radio') return el.checked && ! this.isDefault(el)
                if (el.tagName === 'SELECT') return el.selectedIndex > 0
                // ⓘ লিখে-খোঁজা পক্ষের লুকানো ঘর বাছা গোনে; বাকি লুকানো ঘর ("শুরু থেকে") নয়
                if (el.type === 'hidden') return this.pickerOf(el) !== null && el.value !== ''
                return el.value !== ''
            }).length
        },
        /** ⓘ লিখে-খোঁজা পক্ষ/পণ্যের ঘর ([[x-ui.party-search]] প্যানেলে, `data-filter-party`) — লুকানো ঘরটা যার ভিতরে */
        pickerOf (el) {
            return el.type === 'hidden' ? el.closest('[data-filter-party]') : null
        },
        /** ⓘ পিকারের নিজের অবস্থাও বদলায় — কেবল লুকানো ঘর বদলালে নামটা পর্দায় থেকে যেত ([[partySearch]] `setFromOutside`) */
        setPicker (el, value) {
            el.value = value
            this.pickerOf(el)?.dispatchEvent(new CustomEvent('party-search-set', { detail: { value } }))
        },
        isDefault (el) {
            // ⓘ একটাই-বাছাইয়ের অংশে ডিফল্ট (যেমন "চালু") চালু ছাঁকনি নয় — সার্ভার নিজেই চিহ্ন দেয় (`data-default`)
            return el.type === 'radio' && el.hasAttribute('data-default')
        },
        changed () {
            this.picked = this.countPicked()
            this.paint()
            this.refresh()
            this.liveSoon()
        },
        /** তাৎক্ষণিক তালিকা চলে কি না — GET ফর্ম, রিপোর্ট নয় */
        liveOn () {
            const form = this.form()
            return Boolean(form) && (form.method || 'get').toLowerCase() === 'get' && ! this.$root.hasAttribute('data-no-live')
                && Boolean(this.$root.querySelector('[data-filter-results]')) && typeof fetch === 'function' && typeof DOMParser === 'function'
        },
        liveSoon () {
            if (! this.liveOn()) return
            clearTimeout(this.liveTimer)
            this.liveTimer = setTimeout(() => this.live(), 400)
        },
        /** ⭐ টিকের সাথে তালিকা — একই ঠিকানার পাতা এনে কেবল তালিকার অংশ বদলানো; ঠিকানাও বদলায় (রিফ্রেশে একই থাকে) */
        async live () {
            const form = this.form()
            const address = new URL(formUrl(form))
            address.searchParams.delete('page')
            address.searchParams.delete('_filter_counts')
            address.searchParams.delete('show[]')
            const url = address.toString()
            const ticket = ++this.liveAsked
            try {
                // ⓘ তালিকার অংশ-বদলের একই পথ ([[list-swap.js]]): টেবিল, পাতা, চিপ আর নিচের যোগফলের পট্টি একসাথে
                const response = await fetch(url, { headers: { [PART_HEADER]: PART_VALUE, Accept: 'text/html' }, credentials: 'same-origin' })
                if (! response.ok || ticket !== this.liveAsked) return
                const doc = new DOMParser().parseFromString(await response.text(), 'text/html')
                if (ticket !== this.liveAsked) return
                if (! placeParts(document, doc)) {
                    const fresh = doc.querySelector('[data-filter-results]')
                    const here = this.$root.querySelector('[data-filter-results]')
                    if (! fresh || ! here) return
                    here.replaceChildren(...Array.from(fresh.childNodes).map((n) => document.importNode(n, true)))
                    // ⓘ নিচের যোগফলের পট্টি খোলসে, তালিকার বাইরে — নতুন পাতার পট্টির লেখা এনে বসানো (হিন্টগুলো যেমন আছে)
                    const foot = document.querySelector('[data-look-listfoot]')
                    const freshFoot = doc.querySelector('[data-list-foot-totals]') ?? doc.querySelector('[data-look-listfoot]')
                    if (foot && freshFoot) {
                        const hints = foot.querySelector(':scope > [data-look-hints]')
                        ;[...foot.childNodes].filter((n) => n !== hints).forEach((n) => n.remove())
                        ;[...freshFoot.childNodes].filter((n) => ! (n.matches && n.matches('[data-look-hints]'))).forEach((n) => foot.insertBefore(document.importNode(n, true), hints))
                    }
                }
                window.history.replaceState(window.history.state, '', url)
            } catch {
                // ⓘ না এলে আগের তালিকাই থাকে — "দেখাও" চাপলে পুরো পাতা আসে
            }
        },
        async refresh () {
            const form = this.form()
            if (! form || typeof fetch !== 'function') return
            // ⓘ গোনা ছাড়া প্যানেল ([[Panel::plain()]]) — পাতা নিজে ছাঁকে, সংখ্যা নেই; টিকের সাথে সার্ভারে প্রশ্ন নয়
            if (this.$root.hasAttribute('data-no-counts')) return
            const params = new URLSearchParams(new FormData(form))
            params.delete('page')
            params.set('_filter_counts', '1')
            const ticket = ++this.asked
            try {
                const response = await fetch(form.action + (form.action.includes('?') ? '&' : '?') + params.toString(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                })
                if (! response.ok || ticket !== this.asked) return
                const data = await response.json()
                if (ticket !== this.asked) return
                this.total = data.total
                this.paint()
                for (const [key, counts] of Object.entries(data.counts ?? {})) {
                    const section = this.$root.querySelector(`[data-filter-section="${key}"]`)
                    if (! section) continue
                    for (const row of section.querySelectorAll('[data-value]')) {
                        const n = counts[row.dataset.value] ?? 0
                        const pill = row.querySelector('[data-count]')
                        if (pill) pill.textContent = Number(n).toLocaleString('en-IN')
                        row.classList.toggle('is-zero', n === 0 && ! row.querySelector('input')?.checked)
                    }
                }
            } catch {
                // ⓘ সংখ্যা না এলে পুরোনোটাই থাকে; ছাঁকনি নিজে ঠিকই চলে
            }
        },
        toggleGroup (event) {
            event.currentTarget.closest('[data-filter-section]')?.classList.toggle('is-shut')
        },
        pickAll (event) {
            event.currentTarget.closest('[data-filter-section]')?.querySelectorAll('input[type="checkbox"]').forEach((el) => { el.checked = true })
            this.changed()
        },
        pickNone (event) {
            event.currentTarget.closest('[data-filter-section]')?.querySelectorAll('input[type="checkbox"]').forEach((el) => { el.checked = false })
            this.changed()
        },
        showMore (event) {
            event.currentTarget.closest('[data-filter-section]')?.classList.add('show-more')
        },
        quickMin (event) {
            const min = event.currentTarget.closest('[data-filter-section]')?.querySelector('input[name$="_min"]')
            if (min) min.value = event.currentTarget.dataset.min
            this.changed()
        },
        clearAll () {
            this.fields().forEach((el) => {
                if (el.type === 'checkbox') el.checked = false
                else if (el.type === 'radio') el.checked = this.isDefault(el)
                // ⭐ লিখে-খোঁজা পক্ষও খালি — আগে "সব সরান" এটাকে ছুঁত না (লুকানো ঘর), পক্ষ বাছাই থেকে যেত
                else if (this.pickerOf(el)) this.setPicker(el, '')
                else if (el.type !== 'hidden') el.value = ''
            })
            this.changed()
        },
        find (event) {
            const needle = (event.target.value ?? '').trim().toLowerCase()
            const section = event.target.closest('[data-filter-section]')
            if (! section) return
            section.classList.toggle('show-more', needle !== '')
            section.querySelectorAll('[data-option]').forEach((row) => {
                row.hidden = needle !== '' && ! (row.dataset.option ?? '').toLowerCase().includes(needle)
            })
        },
    }
}

/** ⭐ বারের "ছাঁকনি (৩)" বোতাম — প্যানেল খোলা/ভাঁজ ([[filterPanel]] শোনে) */
export function filterToggle () {
    return {
        toggle () {
            window.dispatchEvent(new CustomEvent('filter-panel-toggle'))
        },
    }
}

/*
 * ⭐ "+" — বাছাইয়ের ঘরের পাশে ছোট ফর্ম: নতুন ব্র্যান্ড বা শ্রেণি, পণ্যের ফর্ম না ছেড়ে (রিটেইল ম্যানেজমেন্ট, মালিকের ok করা
 * নমুনা ২, পর্দা ৪; ১২ ডিসেম্বর ২০২৬)। ⓘ সার্ভারের দরজা মাস্টার-তালিকার পুরনোটাই (চাবি, নকল নামের সতর্কতা) — উত্তর JSON-এ।
 * ⓘ ঘরগুলোর `name` নেই, তাই বাইরের ফর্মের সাথে যায় না; Enter বাইরের ফর্ম জমা দেয় না।
 */
export function quickAdd ({ url, target, csrf, failed = '', required = '', fields = ['name_en', 'name_bn'] }) {
    return {
        open: false,
        busy: false,
        nameEn: '',
        nameBn: '',
        error: '',

        toggle () {
            this.open = ! this.open
            this.error = ''
            if (this.open && this.$nextTick) this.$nextTick(() => this.$refs?.first?.focus())
        },

        close () {
            this.open = false
        },

        async save () {
            if (this.busy) return
            if (this.nameEn.trim() === '') {
                this.error = required

                return
            }

            this.busy = true
            this.error = ''

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    // ⓘ দ্বিতীয় ঘরের নাম ডাকার জায়গা বলে — ব্র্যান্ডে `name_bn`, কাউন্টারের নতুন গ্রাহকে `phone` (১৫ ডিসেম্বর ২০২৬)
                    body: JSON.stringify({ [fields[0]]: this.nameEn.trim(), [fields[1]]: this.nameBn.trim() }),
                })
                const data = await response.json().catch(() => ({}))

                if (! response.ok) {
                    const first = Object.values(data?.errors ?? {}).flat()[0]
                    this.error = first ?? data?.message ?? failed

                    return
                }

                // ⭐ খোঁজার পিকার (১৬ ডিসেম্বর ২০২৬) — নতুন সারি পিকারের তালিকায়, মান বাইরে থেকে বসে, তারপর `change`
                const hidden = document.querySelector(`input[type=hidden][name="${target}"]`)
                const picker = hidden?.closest('[x-data]')
                const state = picker && window.Alpine ? window.Alpine.$data(picker) : null
                if (hidden && state && Array.isArray(state.options)) {
                    if (! state.options.some((o) => String(o.id) === String(data.id))) {
                        state.options.push({ id: data.id, label: String(data.name), hint: this.phone.trim(), find: `${String(data.name)} ${this.phone.trim()}`.toLowerCase() })
                    }
                    picker.dispatchEvent(new CustomEvent('party-search-set', { detail: { value: data.id } }))
                    hidden.value = String(data.id)
                    hidden.dispatchEvent(new Event('change', { bubbles: true }))
                }

                const select = document.getElementById(target)
                if (select && select.tagName === 'SELECT') {
                    const option = document.createElement('option')
                    option.value = String(data.id)
                    option.textContent = String(data.name)
                    select.append(option)
                    select.value = option.value
                    select.dispatchEvent(new Event('change', { bubbles: true }))
                }

                this.nameEn = ''
                this.nameBn = ''
                this.open = false
            } catch {
                this.error = failed
            } finally {
                this.busy = false
            }
        },
    }
}

/*
 * ⭐ কাউন্টারের ＋ নতুন গ্রাহক — মোবাইল (বাধ্যতামূলক) · নাম · ঠিকানা (মালিক, ১৫ ডিসেম্বর ২০২৬)।
 * ⓘ মোবাইলটা আগেই কোনো গ্রাহকের হলে নতুন বানায় না — সেই গ্রাহককেই বিলে বসায় (সার্ভার বলে `existing`)।
 * ⓘ ঘরগুলোর `name` নেই — বিলের ফর্মের সাথে যায় না; Enter বিল জমা দেয় না।
 */
export function quickCustomer ({ url, target, csrf, failed = '', required = '', found = '' }) {
    return {
        open: false,
        busy: false,
        phone: '',
        name: '',
        address: '',
        error: '',
        note: '',

        toggle () {
            this.open = ! this.open
            this.error = ''
            this.note = ''
            if (this.open && this.$nextTick) this.$nextTick(() => this.$refs?.first?.focus())
        },

        close () {
            this.open = false
        },

        async save () {
            if (this.busy) return
            if (this.phone.trim() === '') {
                this.error = required

                return
            }

            this.busy = true
            this.error = ''

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    // ⛔ শাখার ছাপ — নইলে শাখার পাহারা "পুরনো পাতার ফর্ম" বলে থামায় ([[KeepsAFormInItsOwnBranch]]; মালিক, ১৬ ডিসেম্বর ২০২৬)
                    body: JSON.stringify({ phone: this.phone.trim(), name: this.name.trim(), address: this.address.trim(), _branch: document.querySelector('input[name=_branch]')?.value ?? '' }),
                })
                const data = await response.json().catch(() => ({}))

                if (! response.ok) {
                    const first = Object.values(data?.errors ?? {}).flat()[0]
                    this.error = first ?? data?.message ?? failed

                    return
                }

                const select = document.getElementById(target)
                if (select) {
                    let option = [...select.options].find((o) => o.value === String(data.id))
                    if (! option) {
                        option = document.createElement('option')
                        option.value = String(data.id)
                        option.textContent = String(data.name)
                        select.append(option)
                    }
                    select.value = option.value
                    select.dispatchEvent(new Event('change', { bubbles: true }))
                }

                this.phone = ''
                this.name = ''
                this.address = ''
                this.open = false
                this.note = data.existing ? found : ''
            } catch {
                this.error = failed
            } finally {
                this.busy = false
            }
        },
    }
}
