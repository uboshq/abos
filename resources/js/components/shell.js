import { closesOnScroll } from './row-menu-scroll.js'

/*
 * শেলের ছোট কম্পোনেন্টগুলো — খোঁজা, মেনু, ফুল-স্ক্রিন, ভাগ করা।
 *
 * ── ⭐ কেন এগুলো ব্লেড থেকে এখানে এল, ১৯ সেপ্টেম্বর ২০২৬ ────────────────
 * নিরীক্ষার ধাপ ৩.১: CSP থেকে `unsafe-eval` তোলা। ⓘ Alpine-এর সাধারণ
 * সংস্করণ অ্যাট্রিবিউটের লেখাটা `new Function()` দিয়ে চালায় — ঠিক যেটা
 * `unsafe-eval` ছাড়া নিষেধ। CSP সংস্করণের নিজের পার্সার আছে, কিন্তু সে
 * কেবল **এক্সপ্রেশন** বোঝে: `a = 1; b = 2`, `() => …`, `?.`, টেমপ্লেট
 * লিটারাল, `Math` — কোনোটাই না। অ্যাট্রিবিউটের ভিতরে পদ্ধতি লেখা তো নয়ই।
 *
 * ⓘ তাই প্রতিটা "একটু বেশি" অ্যাট্রিবিউট একটা নামওয়ালা পদ্ধতি হয়েছে,
 * আর পদ্ধতিটা এখানে — যেখানে সাধারণ JavaScript চলে।
 */

/**
 * যেকোনো কিছু খুঁজুন — টপবারের প্যালেট।
 *
 * ── ⭐ Ctrl+K আর তীর, ২৭ সেপ্টেম্বর ২০২৬ (A-06, A-07) ──────────────────
 * ⛔ টপবারের বোতামের `title`-এ লেখা ছিল "(Ctrl K)", অথচ গোটা অ্যাপে ঐ
 * চাবির কোনো শ্রোতা ছিল না — চাপলে ব্রাউজার নিজের ঠিকানা-বারে খুঁজত।
 * ⚠️ আর প্যালেট খুললেও ফলগুলোয় যাওয়া যেত কেবল ইঁদুরে: হাত কীবোর্ড
 * থেকে সরাতেই হত, অথচ প্যালেটের পুরো অর্থটাই ওটা না সরানো।
 *
 * ⓘ এখন: Ctrl+K / ⌘K যেকোনো পাতায় খোলে (`hotkey()`), ↓ ↑ বাছাই সরায়,
 * ↵ বাছা ফলটা খোলে, Esc বন্ধ করে। বাছা সারিটা `aria-selected`, আর ঘরটা
 * `aria-activedescendant` দিয়ে স্ক্রিন-রিডারকে বলে কোনটা বাছা।
 */
/**
 * ⭐ গ্লোবাল খোঁজা — তিন অক্ষর, থামার ৩০০ মিলিসেকেন্ড পরে; Enter তখনই (মালিক, ২৩ নভেম্বর ২০২৬)।
 * ⓘ সার্ভারের একই সীমা ([[SearchEngine::MIN_TERM]])।
 */
export const COMMAND_MIN_CHARS = 3
export const COMMAND_WAIT = 300

export function commandCenter ({ url }) {
    return {
        open: false,
        q: '',
        hits: [],
        busy: false,
        timer: null,

        /*
         * ⭐ খালি বাক্সের দুইটা তালিকা — ২ অক্টোবর ২০২৬ (ডিজাইন-চেকলিস্ট, ধাপ ৭ · ৫)।
         * ⓘ সার্ভার বাছে ([[StartingPoints]]): সাম্প্রতিক কাগজ আজকের দেয়াল
         * দিয়ে, কাজ মেনু আর রুটের অনুমতি দিয়ে। এখানে কেবল দেখানো আর বাছা।
         */
        recent: [],
        actions: [],

        // ⓘ বাছা ফলের ক্রম — ফল না থাকলেও ০, পড়ার সময় `hits.length` দেখা হয়
        active: 0,

        /*
         * ⭐ ফোনে (sm-এর নিচে) ঘরটা কেবল আইকন — চাপলে পুরো-প্রস্থের খোঁজা নামে (লাইভ-হটফিক্স, ২১ অক্টোবর ২০২৬)।
         * ⓘ CSS ঠিক করে কখন দেখায় (`[data-shell-search][data-expanded="true"]`), এখানে কেবল অবস্থা।
         */
        expanded: false,

        get expandedFlag () {
            return this.expanded ? 'true' : 'false'
        },

        show () {
            /* ⓘ ঘরটা চোখে না পড়লে (ফোনের আইকন-অবস্থা) আগে পুরো-প্রস্থে খোলা, তারপর ফোকাস */
            if (this.$refs.box && this.$refs.box.offsetParent === null) this.expanded = true

            this.open = true
            this.$nextTick(() => {
                this.$refs.box?.focus()
                this.$refs.box?.select?.()
                this.place()
            })

            /* ⓘ প্রতিবার খোলায় নতুন করে — এইমাত্র খোলা কাগজটাও যেন তালিকায় থাকে */
            if (this.blank) this.start()
        },

        /*
         * ⭐ প্যানেল খোঁজার ঘরের ঠিক নিচে, বাঁ কিনারা ঘরের সাথে — ডানে পর্দা ছাড়ালে ভেতরে সরে আসে (Fiori shell bar search)।
         * ⛔ আগে প্যানেলটা পুরো পাতার উপর আলাদা ডায়ালগ ছিল (`position:fixed; inset:0`) — বার থেকে বিচ্ছিন্ন, নিজের দ্বিতীয় ঘরসহ;
         * চওড়া পর্দায় বাঁয়ে রেল আর সাইডবারের উপর খুলত (মালিকের স্ক্রিনশট, ১৬৮৭px)।
         */
        place () {
            const panel = this.$refs.panel

            if (! panel || typeof panel.getBoundingClientRect !== 'function') return

            panel.style.transform = ''
            const over = panel.getBoundingClientRect().right - (window.innerWidth - 8)

            if (over > 0) panel.style.transform = 'translateX(' + (-Math.ceil(over)) + 'px)'
        },

        /*
         * ⭐ খালি বাক্সের তালিকা আনা — `q` ছাড়া একই ঠিকানা।
         *
         * ⓘ ব্যর্থ হলে নীরবে খালি: তখন বাক্সটা আগের মতোই "খুঁজতে লিখুন" বলে।
         */
        async start () {
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' } })
                const data = await res.json()

                this.recent = Array.isArray(data.recent) ? data.recent : []
                this.actions = Array.isArray(data.actions) ? data.actions : []
            } catch {
                this.recent = []
                this.actions = []
            }

            if (this.blank) this.active = 0
        },

        /** ⓘ ঘরে কিছুই লেখা নেই — ফাঁকা জায়গাও "কিছু না" */
        get blank () {
            return this.q.trim() === ''
        },

        /*
         * ⭐ এই মুহূর্তে বাছাই করা যায় এমন সারি — খালি বাক্সে আগে সাম্প্রতিক
         * কাগজ, তারপর কাজ; লিখলে খোঁজার ফল।
         *
         * ⚠️ তীর আর ↵ এই একটা তালিকাই দেখে, তাই খালি বাক্সেও ↓ ↑ ↵ হুবহু
         * একই রকম চলে — আলাদা কোনো কীবোর্ড-নিয়ম নেই।
         */
        get items () {
            return this.blank ? [...this.recent, ...this.actions] : this.hits
        },

        get recentList () {
            return this.blank ? this.recent : []
        },

        get actionList () {
            return this.blank ? this.actions : []
        },

        get hitList () {
            return this.blank ? [] : this.hits
        },

        /** ⓘ কাজের সারির ক্রম গোটা তালিকায় — সাম্প্রতিকগুলোর পরে */
        actionIndex (j) {
            return this.recentList.length + j
        },

        actionId (j) {
            return this.hitId(this.actionIndex(j))
        },

        isActionActive (j) {
            return this.isActive(this.actionIndex(j))
        },

        pointAction (j) {
            this.point(this.actionIndex(j))
        },

        /*
         * ⓘ "খুঁজতে লিখুন" কখন: এক অক্ষর লেখা, অথবা বাক্স খালি **আর**
         * দেখানোর মতো কিছুই নেই (নতুন মানুষ, কিছুই খোলেননি, কিছুই বানাতে পারেন না)।
         */
        get hint () {
            return this.tooShort && ! (this.blank && this.items.length > 0)
        },

        /*
         * Ctrl+K / ⌘K — পাতার যেখানেই থাকুন।
         *
         * ── ⚠️ রোলের পাতায় রোল খোঁজা আগে ──────────────────────────────
         * মালিকের স্পেক §২.৯: অনুমতির পর্দায় Ctrl+K মানে **রোল খোঁজা**
         * (`actions.js`)। ⓘ ওই শ্রোতা `document`-এ বসে, এটা `window`-এ —
         * তাই ঘটনা আগে ওর কাছে যায়, আর ঘর পেলে সে `preventDefault()` করে।
         * ⭐ এখানে সেটা দেখে সরে দাঁড়ানো হয়: কোন পাতার কোন চাবি, সেই
         * তালিকা এই ফাইলে লিখতে হয় না, আর নতুন কোনো পাতা নিজের Ctrl+K
         * চাইলে একই পথে পায়।
         *
         * ⛔ Shift বা Alt চাপা থাকলে নয় — Ctrl+Shift+K ফায়ারফক্সের কনসোল,
         * আর কিছু লেআউটে Ctrl+Alt মানে AltGr (অক্ষর টাইপ করা)।
         *
         * ⚠️ `code === 'KeyK'`-ও দেখা হয়: বাংলা লেআউটে `key` একটা বাংলা
         * অক্ষর, কিন্তু চাবিটা একই জায়গায়।
         */
        hotkey (event) {
            if (event.defaultPrevented) return

            /*
             * ⭐ "/" — Fiori আর বড় ওয়েব-অ্যাপের চেনা খোঁজার চাবি (ওয়েবের মান ধাপ ২, ২০ অক্টোবর ২০২৬)। ⛔ কেবল যখন কেউ কোনো
             * ঘরে লিখছেন না — নাহলে তারিখ বা ভগ্নাংশ লেখার মাঝে খোঁজা খুলে যেত।
             */
            if (event.key === '/' && ! event.ctrlKey && ! event.metaKey && ! event.altKey && ! this.typing(event.target)) {
                event.preventDefault()
                this.show()
                return
            }

            if (! (event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) return

            const key = typeof event.key === 'string' ? event.key.toLowerCase() : ''

            if (key !== 'k' && event.code !== 'KeyK') return

            event.preventDefault()
            this.show()
        },

        /** কেউ কি কোনো লেখার ঘরে আছেন — তখন "/" লেখা, খোঁজা নয় */
        typing (target) {
            if (! target || typeof target.closest !== 'function') return false

            return target.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]') !== null
        },

        close () {
            this.open = false
            this.expanded = false
        },

        /** Esc ঘরের ভেতরে — বন্ধ, আর ফোকাস ছেড়ে দেওয়া (পাতার অন্য চাবি আবার কাজ করুক) */
        dismiss () {
            this.close()
            this.$refs.box?.blur?.()
        },

        /** ↓ ↑ — দুই প্রান্তে থামে, ঘুরে অন্য মাথায় যায় না */
        step (by) {
            if (this.items.length === 0) return

            this.active = Math.min(Math.max(this.active + by, 0), this.items.length - 1)

            this.$nextTick(() => {
                // ⚠️ `nearest` — নাহলে প্রতিটা চাপে তালিকা লাফাত
                document.getElementById(this.hitId(this.active))?.scrollIntoView?.({ block: 'nearest' })
            })
        },

        next () {
            this.step(1)
        },

        prev () {
            this.step(-1)
        },

        /*
         * ↵ — বাছা ফলটা খোলা।
         *
         * ⓘ লিংকটাই চাপা হয়, ঠিকানা হাতে বসানো হয় না: ইঁদুরের ক্লিক আর
         * ↵ তখন হুবহু একই পথে যায় — পাতার অন্য কোনো লিংক-শ্রোতাও দুইটায়
         * একই রকম চলে।
         *
         * ⚠️ বাংলা IME-তে অক্ষর গড়ার মাঝখানের ↵ (`isComposing`) অক্ষরটারই —
         * তখন ফল খুললে অর্ধেক লেখা শব্দে পাতা চলে যেত।
         */
        choose (event) {
            if (event && event.isComposing) return

            // ⭐ খোঁজা অপেক্ষায় থাকলে Enter তখনই খোঁজে — পুরনো ফল খোলে না (মালিক, ২৩ নভেম্বর ২০২৬)
            if (this.timer !== null && ! this.tooShort) {
                this.fetchHits()

                return
            }

            if (! this.items[this.active]) return

            document.getElementById(this.hitId(this.active))?.click()
        },

        /** ইঁদুর যে সারিতে, বাছাইও সেখানে — দুইটা আলাদা হাইলাইট নয় */
        point (i) {
            this.active = i
        },

        isActive (i) {
            return i === this.active
        },

        hitId (i) {
            return 'command-hit-' + i
        },

        /** ⓘ `null` হলে Alpine অ্যাট্রিবিউটটাই সরায় — খালি id নয় */
        get activeId () {
            return this.items[this.active] ? this.hitId(this.active) : null
        },

        get tooShort () {
            return [...this.q.trim()].length < COMMAND_MIN_CHARS
        },

        get nothingFound () {
            return ! this.tooShort && ! this.busy && this.hits.length === 0
        },

        /*
         * প্রতিটা অক্ষরে অনুরোধ নয় — থেমে যাওয়ার পর।
         *
         * ⓘ ৩০০ মিলিসেকেন্ড ([[COMMAND_WAIT]]; আগে ২০০): টাইপ করার স্বাভাবিক বিরতির চেয়ে বড়, আর
         * মানুষের কাছে তাৎক্ষণিকই মনে হয়। ⚠️ না দিলে 'invoice' লিখতে
         * সাতটা অনুরোধ যেত, আর শেষেরটা আগে ফিরলে তালিকায় ভুল ফল বসত।
         */
        ask () {
            clearTimeout(this.timer)
            this.timer = null

            if (this.tooShort) {
                this.hits = []
                this.active = 0
                this.busy = false

                return
            }

            this.busy = true

            this.timer = setTimeout(() => this.fetchHits(), COMMAND_WAIT)
        },

        /*
         * ⓘ সার্ভারকে জিজ্ঞাসা — ঘড়ি ফুরালে, বা Enter চাপলে তখনই ([[choose()]])।
         * ⛔ উত্তর আসার আগে লেখা বদলালে পুরনো উত্তর বসে না — পরেরটা আসছে।
         */
        async fetchHits () {
            clearTimeout(this.timer)
            this.timer = null

            const asked = this.q

            try {
                const res = await fetch(url + '?q=' + encodeURIComponent(asked))
                const data = await res.json()

                if (asked !== this.q) return

                this.hits = data.hits ?? []
            } catch {
                if (asked !== this.q) return

                // ⓘ নীরবে খালি — খোঁজা ব্যর্থ হলে পাতা ভাঙার কারণ নেই
                this.hits = []
            }

            // ⚠️ নতুন ফল মানে নতুন তালিকা — পুরনো ক্রমটা অন্য জিনিস দেখাত
            this.active = 0
            this.busy = false
        },
    }
}

/*
 * ফুল-স্ক্রিন — অবস্থাটা document থেকেই পড়া হয়, নিজে মনে রাখা হয় না।
 * ⓘ Esc বা F11 দিয়েও ছাড়া যায়; নিজের boolean রাখলে বোতাম ভুল আইকন দেখাত।
 */
export function fullscreenToggle () {
    return {
        full: false,

        sync () {
            this.full = Boolean(document.fullscreenElement)
        },

        toggle () {
            if (document.fullscreenElement) {
                document.exitFullscreen()
            } else {
                // ⓘ ক্লিক ছাড়া বা policy আটকালে প্রত্যাখ্যাত — পাতা যেমন আছে থাকে
                document.documentElement.requestFullscreen().catch(() => {})
            }
        },
    }
}

/*
 * টপবারের একটা মডিউলের তালিকা — বোতামের ঠিক নিচে, fixed।
 * ⓘ ২৬৪ = তালিকার চওড়া (w-64) + ৮px ফাঁক — ডান প্রান্তের মডিউলটা
 * নাহলে পর্দার বাইরে খুলত।
 */
export function topnavMenu () {
    return {
        open: false,
        x: 0,
        y: 0,

        place () {
            const r = this.$refs.btn.getBoundingClientRect()
            this.x = Math.max(8, Math.min(r.left, window.innerWidth - 264))
            this.y = r.bottom + 4
        },

        toggle () {
            this.open = ! this.open

            if (this.open) {
                this.place()
            }
        },

        close () {
            this.open = false
        },

        get position () {
            return { left: this.x + 'px', top: this.y + 'px' }
        },
    }
}

/*
 * ⊞ লঞ্চারের খোঁজা — টাইলের চাবিতে (বাংলা নাম · ইংরেজি নাম · কোড) লেখা প্রতিটা শব্দ আছে কি না।
 *
 * ⓘ দুই পাশই NFC আর ছোট হাতে: বাংলার "য়" একটা অক্ষরেও লেখা যায় (U+09DF), দুইটাতেও (য + ় ) — কীবোর্ড ভেদে দুই রকম আসে,
 * আর না মেলালে "বিক্রয়" লিখে বিক্রয়ই পাওয়া যেত না। খালি খোঁজা মানে সব।
 */
export function launcherMatches (keys, q) {
    const fold = (text) => String(text ?? '').normalize('NFC').toLowerCase()
    const words = fold(q).split(/\s+/).filter(Boolean)
    const hay = fold(keys)

    return words.every(word => hay.includes(word))
}

/*
 * অ্যাপের পাতা — খোঁজার সাথে শিরোনামও মিলিয়ে রাখা।
 * ⓘ দলের একটা নামও না মিললে শিরোনামটা নিজেও সরে যায়।
 *
 * ── ⭐ বারের ⊞ সব মডিউলও এটাই, ২১ অক্টোবর ২০২৬ ([[shell.launcher]]) ──────
 * ⓘ Odoo রূপের শিট `shows()`/`showsAny()` নেয় (টাইলপ্রতি অ্যাট্রিবিউট); বারের পাতা টাইলে কোনো এক্সপ্রেশন রাখে না —
 * `q` বদলালে `filter()` প্রতিটা `[data-launcher-keys]` ঘর নিজেই লুকায় বা দেখায় (CSP-Alpine অ্যাট্রিবিউটে কেবল সরল ডাক)।
 * ⓘ চাবি: Alt+M খোলে-বন্ধ করে, Esc বন্ধ করে (ফোকাস বোতামে ফেরে), তীর টাইলে টাইলে চলে, ↓ খোঁজা থেকে প্রথম টাইলে,
 * ↵ খোঁজায় থাকলে প্রথম মেলা টাইলটা খোলে।
 */
export function launcher () {
    return {
        open: false,
        q: '',
        none: false,
        panel: '',

        init () {
            this.$watch('q', () => this.filter())
        },

        get openFlag () {
            return this.open ? 'true' : 'false'
        },

        get panelStyle () {
            return this.panel
        },

        /*
         * ⭐ কার্ডটা ⊞ বোতামের ঠিক নিচে, বোতামের মাঝ বরাবর (মালিক, ৭ ডিসেম্বর ২০২৬: "আইকনটার নিচে বরাবর … ছোট্ট করে পপআপ")।
         * ⓘ পর্দার কিনারা থেকে অন্তত ৮px ভেতরে; ফোনে আর ছোট ট্যাবলেটে (৭৬৮px-এর নিচে, বোতামটাই নেই) কিছু বসে না — সেখানে পুরো পর্দা ([[shell.launcher]])।
         * ⓘ CSP-Alpine: জায়গাটা লেখা হয় `:style`-এর একটা গেটারে — CSSOM দিয়ে বসে, ইনলাইন-স্টাইলের নিষেধে আটকায় না।
         */
        place () {
            const wide = window.matchMedia('(min-width: 768px)').matches
            const rail = this.railButton()

            /*
             * ⭐ ১ নম্বর রূপে ⊞ রেলের মাথায় — তালিকা বোতামের ঠিক ডান পাশে, মাথা বোতামের মাথা বরাবর (মালিক, ৭ ডিসেম্বর ২০২৬:
             *   "মডিউলগুলো এটার ডান পাশেই খুলবে … যাতে করে মাউসটা টাইনা দূরে না নিতে হয়"; [[RailLauncher]])।
             * ⓘ নিচে জায়গা না থাকলে উপরে সরে, পর্দার কিনারা থেকে অন্তত ৮px ভেতরে।
             */
            if (wide && rail) {
                /*
                 * ⭐ স্ক্রল নেই — মালিক, ৭ ডিসেম্বর ২০২৬: "এই পপআপটা যাতে কোনো স্ক্রল না করতে হয়"। তাই কলাম মডিউলের সংখ্যা ধরে
                 *   (১৬ পর্যন্ত ৪, ২৫ পর্যন্ত ৫, তার বেশি ৬), কার্ড চওড়া হয়ে সব সারি একবারে ধরে; উচ্চতার সীমা নেই ([[navy-look.css]])।
                 * ⓘ নিচে না ধরলে উপরে সরে — খোলার পরে আসল উচ্চতা মেপে (`fit()`)।
                 */
                const r = rail.getBoundingClientRect()
                const count = this.$root.querySelectorAll('[data-launcher-cell]').length
                const cols = count <= 16 ? 4 : (count <= 25 ? 5 : 6)
                const width = Math.min(cols * 112 + 24, window.innerWidth - Math.round(r.right) - 16)

                this.panel = `top: ${Math.round(Math.max(8, r.top))}px; left: ${Math.round(r.right + 8)}px; width: ${Math.round(width)}px; --launcher-cols: ${cols}`
                return
            }

            /* ⭐ Managio-র ৯ ফোঁটা বোতাম বারের ডানে (Material, Liquid Glass, UBOS) — কার্ড তার ঠিক নিচে, ডান কিনারা মিলিয়ে (১৬ ডিসেম্বর ২০২৬) */
            const m3 = document.querySelector('[data-m3-module-launcher]')

            if (wide && m3 && m3.offsetParent !== null) {
                const r = m3.getBoundingClientRect()
                const count = this.$root.querySelectorAll('[data-launcher-cell]').length
                const cols = count <= 16 ? 4 : (count <= 25 ? 5 : 6)
                const width = Math.min(cols * 112 + 24, window.innerWidth - 16)
                const left = Math.max(8, Math.min(r.right - width, window.innerWidth - width - 8))

                this.panel = `top: ${Math.round(r.bottom + 8)}px; left: ${Math.round(left)}px; width: ${Math.round(width)}px; --launcher-cols: ${cols}`
                return
            }

            const button = this.$refs.button

            if (! wide || ! button || button.offsetParent === null) {
                this.panel = ''
                return
            }

            /* ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: সব রূপে পপআপে স্ক্রল নেই — রেলের মতোই কলাম মডিউলের সংখ্যা ধরে, কার্ড চওড়া হয় */
            const r = button.getBoundingClientRect()
            const count = this.$root.querySelectorAll('[data-launcher-cell]').length
            const cols = count <= 16 ? 4 : (count <= 25 ? 5 : 6)
            const width = Math.min(cols * 112 + 24, window.innerWidth - 16)
            const left = Math.max(8, Math.min(r.left + r.width / 2 - width / 2, window.innerWidth - width - 8))

            this.panel = `top: ${Math.round(r.bottom + 8)}px; left: ${Math.round(left)}px; width: ${Math.round(width)}px; --launcher-cols: ${cols}`
        },

        show () {
            // ⭐ ⊞ নিজের পাতা খোলে — মালিক, ১৯ নভেম্বর ২০২৬ রাত: "টপ বারে যে মডিউল আইকনটা … ক্লিক করলে পর্দার মাঝখানে পপআপ আসবে …
            //    মেনু বারের নিচে … সিলেক্টর … এখন যেভাবে আসতেছে এইভাবেই আসবে। তার মানে দুইটা দুই জায়গায়"। "ABOS"-এ পাতাটা মাঝের
            //    পপআপ ([[abos-look.css]]); মেনুর নিচের তালিকা নিজের বোতামেই খোলে ([[chrome/rose.blade.php]])।
            this.place()
            this.open = true
            this.railButton()?.setAttribute('aria-expanded', 'true')
            this.$nextTick(() => {
                this.fit()
                this.$refs.q?.focus()
            })
        },

        /* ⓘ রেলের পাশের কার্ড পর্দার নিচে ছাড়ালে উপরে তোলা — আসল উচ্চতা মেপে, কিনারা থেকে ৮px ভেতরে */
        fit () {
            const card = this.$root.querySelector('[data-launcher-panel]')

            if (! this.railButton() || ! card) return

            const box = card.getBoundingClientRect()
            const over = box.bottom - (window.innerHeight - 8)

            if (over > 0) {
                const top = Math.max(8, box.top - over)

                this.panel = this.panel.replace(/top: \d+px/, `top: ${Math.round(top)}px`)
            }
        },

        close () {
            if (! this.open) return

            const rail = this.railButton()

            this.open = false
            this.q = ''
            rail?.setAttribute('aria-expanded', 'false')
            this.$nextTick(() => (rail ?? this.$refs.button)?.focus())
        },

        /* ⓘ রেলের ⊞ — কেবল ১ নম্বর রূপে আঁকা হয়, আর দেখা গেলে (ফোনে রেল নেই) */
        railButton () {
            const rail = document.querySelector('[data-rail-launcher]')

            return rail && rail.offsetParent !== null ? rail : null
        },

        shows (name) {
            return ! this.q || name.includes(this.q.toLowerCase())
        },

        showsAny (names) {
            return ! this.q || names.some(n => n.includes(this.q.toLowerCase()))
        },

        /* ⓘ প্রতিটা টাইলের ঘর — খোঁজায় যেটা মেলে না সে `hidden` */
        filter () {
            let shown = 0

            for (const cell of this.$root.querySelectorAll('[data-launcher-keys]')) {
                const hit = launcherMatches(cell.dataset.launcherKeys, this.q)

                cell.hidden = ! hit
                shown += hit ? 1 : 0
            }

            this.none = shown === 0
        },

        tiles () {
            return [...this.$root.querySelectorAll('[data-launcher-cell]:not([hidden]) [data-launcher-tile]')]
        },

        first () {
            this.tiles()[0]?.focus()
        },

        openFirst () {
            this.tiles()[0]?.click()
        },

        hotkey (event) {
            if (event.code === 'KeyM' && event.altKey && ! event.ctrlKey && ! event.metaKey) {
                event.preventDefault()

                if (this.open) this.close()
                else this.show()

                return
            }

            if (event.key === 'Escape' && this.open) {
                event.preventDefault()
                this.close()
            }
        },

        /*
         * তীর-চাবি — চোখে যে সারি, সেই সারি ধরেই (কলাম পর্দার মাপে ৩ থেকে ৬)।
         * ⓘ এক সারিতে কয়টা তা মাপা হয় প্রথম টাইলের সাথে একই উচ্চতায় কয়টা বসেছে দেখে; উপরের সারি থেকে ↑ খোঁজায় ফেরে।
         */
        move (event) {
            const steps = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 'down', ArrowUp: 'up', Home: 'home', End: 'end' }
            const step = steps[event.key]

            if (step === undefined) return

            const tiles = this.tiles()
            const at = tiles.indexOf(document.activeElement)

            if (at === -1) return

            event.preventDefault()

            const top = tiles[0].getBoundingClientRect().top
            const columns = Math.max(1, tiles.filter(t => Math.abs(t.getBoundingClientRect().top - top) < 2).length)
            const jumps = { down: columns, up: -columns, home: -at, end: tiles.length - 1 - at }
            const next = at + (typeof step === 'number' ? step : jumps[step])

            if (next < 0 && step === 'up') {
                this.$refs.q?.focus()
                return
            }

            tiles[Math.min(Math.max(next, 0), tiles.length - 1)]?.focus()
        },
    }
}

/** সাইডবারের মেনু ছাঁকা — কিছু না মিললে সেটাও বলা হয় */
export function sidebarFilter () {
    return {
        filter: '',

        get term () {
            return this.filter.toLowerCase().trim()
        },

        shows (label) {
            return this.filter === '' || label.includes(this.term)
        },

        noneMatch (labels) {
            return this.filter !== '' && ! labels.some(l => l.includes(this.term))
        },
    }
}

/*
 * সারির কাজের মেনু — খোলার সময় fixed-এ বসে।
 *
 * ⓘ বোতামটা `.table-responsive`-এর ভেতরে, আর তার `overflow-x: auto` দুই
 * দিকেই কাটে। `absolute` মেনু শেষ সারিতে পুরোপুরি অদৃশ্য হত। নিচে না
 * কুলালে উপরে — পর্দার কোন প্রান্তেই কাটা যায় না।
 */
export function rowActions () {
    return {
        open: false,
        openedAt: 0,

        /** ⓘ `@scroll.window.capture` — [[closesOnScroll()]] */
        scrolled (event) {
            if (! this.open) return
            const t = event?.target
            const page = t === document || t === document.documentElement || t === document.body || t === window
            if (closesOnScroll({ target: page ? 'page' : 'element', inMenu: ! page && Boolean(this.$refs.menu?.contains(t)), openedAt: this.openedAt, now: window.scrollY })) {
                this.open = false
            }
        },

        place (tries = 0) {
            const r = this.$refs.button.getBoundingClientRect()
            const m = this.$refs.menu

            // ⓘ মেনু এখনো দেখা দেয়নি (ফোনে ব্যস্ত পাতায় x-show কয়েক শো ms পরে বসে) — মাপ ০ হলে পরের ফ্রেমে আবার মাপি; নইলে উচ্চতা
            //   ০ ধরে নিচে বসাত, আর মেনু পর্দার নিচ ছাড়িয়ে যেত
            if (m.offsetHeight === 0 && tries < 30) {
                requestAnimationFrame(() => this.open && this.place(tries + 1))

                return
            }
            const rtl = getComputedStyle(document.documentElement).direction === 'rtl'

            m.style.insetInlineEnd = (rtl ? r.left : window.innerWidth - r.right) + 'px'

            /*
             * ⓘ যেদিকে জায়গা বেশি সেদিকে, আর সেই জায়গার মাপে — লম্বা "অ্যাকশন ▾" মেনু (২০টা সারি) নিচে না ধরলে আগে উপরে
             * উঠত আর পর্দার মাথায় কাটা পড়ত (৮ নভেম্বর ২০২৬, প্রথম ছবি)। এখন যতটুকু ধরে, বাকিটা মেনুর ভিতরে স্ক্রল।
             */
            m.style.maxHeight = ''
            const below = window.innerHeight - r.bottom - 12
            const above = r.top - 12
            const tall = m.offsetHeight

            if (tall <= below || below >= above) {
                m.style.bottom = 'auto'
                m.style.top = (r.bottom + 4) + 'px'
                if (tall > below) m.style.maxHeight = below + 'px'
            } else {
                m.style.top = 'auto'
                m.style.bottom = (window.innerHeight - r.top + 4) + 'px'
                if (tall > above) m.style.maxHeight = above + 'px'
            }
        },

        toggle () {
            this.open = ! this.open

            if (this.open) {
                this.openedAt = window.scrollY
                this.$nextTick(() => this.place())
            }
        },
    }
}

/** সংরক্ষিত দৃশ্যের মেনু — নামের ঘরটা মেনুর ভেতরেই */
export function viewMenu () {
    return {
        open: false,
        naming: false,

        close () {
            this.open = false
            this.naming = false
        },

        startNaming () {
            this.naming = true
            this.$nextTick(() => this.$refs.viewName?.focus())
        },
    }
}

/** এই পাতার লিংক ভাগ করা */
export function shareMenu ({ url }) {
    return {
        open: false,
        copied: false,

        copy () {
            navigator.clipboard.writeText(url)
            this.copied = true
            setTimeout(() => { this.copied = false }, 2000)
        },
    }
}

/**
 * ⓘ SMS-এ কয়টা ভাগে যাবে — বাংলা (ইউনিকোড) 70/67, ইংরেজি 160/153 অক্ষরে; সার্ভারের [[SmsOutbox::parts()]]-এর একই হিসাব।
 *
 * @returns {{ length: number, parts: number, unicode: boolean }}
 */
const smsMeasure = (text) => {
    // eslint-disable-next-line no-control-regex -- the ASCII range is the point: any letter outside it makes the SMS Unicode (70/67), as SmsOutbox::parts() counts
    const unicode = /[^\x00-\x7F]/.test(text)
    const length = Array.from(text).length
    const [single, multi] = unicode ? [70, 67] : [160, 153]

    return { length, parts: length === 0 ? 0 : (length <= single ? 1 : Math.ceil(length / multi)), unicode }
}

/**
 * গ্রাহককে পাঠানোর লিংক — কপি করার বোতামসহ, আর "পার্টিকে পাঠান" পপআপ।
 *
 * ⭐ পার্টির WhatsApp-এ (মালিকের "ok", ১০ নভেম্বর ২০২৬): `choices` সার্ভারে আসল মান বসিয়ে দুই ভাষায় বানানো লেখা;
 * এখানে কেবল বাছাই আর ভাষা ধরে কোনটা দেখাবে, তা ঠিক হয়। ⓘ যা যায় তা সার্ভার আবার বানায়, এই লেখা নয়।
 *
 * ⭐ ধাপ ৩ (নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব ক): একই পপআপে ওপরে পথ (WhatsApp / SMS) আর ভাষা; "লেখা" পথ ধরে বদলায়
 * (`choices` WhatsApp-এর, `smsChoices` SMS-এর); SMS-এ অক্ষর আর ভাগের লাইন; নিচে কী ঘটবে তার এক লাইন।
 * ⓘ ⋯ মেনুর "WhatsApp-এ পাঠান" / "SMS পাঠান" থেকে এলে পপআপ ঐ পথ বাছা অবস্থায় খোলা (`channel`); "লিংক কপি" থেকে বন্ধ।
 */
export function sharedLink ({ url, choices = [], smsChoices = [], channel = '', roads = [], locale = 'bn', templateId = '', words = {} }) {
    const listOf = (road) => road === 'sms' ? smsChoices : choices
    const firstOf = (road) => listOf(road).length > 0 ? String(listOf(road)[0].id) : ''
    const start = roads.includes(channel) ? channel : (roads[0] || '')
    const keep = templateId !== '' && listOf(start).some((c) => String(c.id) === String(templateId))

    return {
        copied: false,
        open: roads.includes(channel),
        channel: start,
        locale: locale === 'en' ? 'en' : 'bn',
        templateId: keep ? String(templateId) : firstOf(start),

        copy () {
            navigator.clipboard.writeText(url)
            this.copied = true
            setTimeout(() => { this.copied = false }, 2000)
        },

        show (road) {
            this.pick(road)
            this.open = true
        },

        close () {
            this.open = false
        },

        pick (road) {
            if (! roads.includes(road) || road === this.channel) {
                return
            }

            this.channel = road
            this.templateId = firstOf(road)
        },

        lang (to) {
            this.locale = to === 'en' ? 'en' : 'bn'
        },

        isChosen (choice) {
            return String(choice.id) === String(this.templateId)
        },

        get isWa () {
            return this.channel === 'whatsapp'
        },

        get isSms () {
            return this.channel === 'sms'
        },

        get options () {
            return listOf(this.channel)
        },

        get empty () {
            return this.options.length === 0
        },

        get preview () {
            const chosen = this.options.find((c) => String(c.id) === String(this.templateId))

            if (! chosen) {
                return ''
            }

            return this.locale === 'en' ? chosen.en : chosen.bn
        },

        /* ⓘ "<n> অক্ষর · <k> টি SMS (বাংলায় প্রতি SMS-এ 70 অক্ষর)" — ইংরেজি লেখায় বন্ধনীর কথাটা নেই */
        get smsMeta () {
            const m = smsMeasure(this.preview)

            if (m.length === 0) {
                return ''
            }

            const line = (m.unicode ? (words.metaUnicode || '') : (words.metaPlain || ''))

            return line.replace('#n', String(m.length)).replace('#k', String(m.parts))
        },

        get hint () {
            return this.isSms ? (words.hintSms || '') : (words.hintWa || '')
        },

        /* ⓘ পুরনো ডাক — এক ভাগের বেশি হলে "<k> টা SMS ভাগে যাবে" */
        get smsParts () {
            const m = smsMeasure(this.preview)

            return m.parts <= 1 || ! words.parts ? '' : words.parts.replace('#', String(m.parts))
        },
    }
}

/**
 * ⭐ পার্টিকে বার্তা — লেখার সম্পাদক (ধাপ ৩, নমুনা HUXqpfhxng8823eEFrvH54 ট্যাব খ)।
 *
 * ⓘ নামের চিপ চাপলে শেষ যে লেখার ঘরে (বাংলা বা English) মন ছিল, তার কার্সরের জায়গায় নামটা বসে।
 * ⓘ নিচে বাংলা লেখার নমুনা — নমুনার মান বসিয়ে — আর অক্ষর গোনা; পথ SMS হলে কয়টা SMS-এ যাবে।
 * ⓘ ঘরগুলো সার্ভারের আঁকা (`x-ref`), `x-model` নয় — পুরনো মান (ভুলের পরে ফেরা) HTML-ই রাখে।
 */
export function partyTemplateEditor ({ sample = {}, words = {} }) {
    return {
        bn: '',
        channel: 'whatsapp',
        last: null,

        /* ⓘ ভিতরের x-ref-গুলো x-data-র init-এর পরে বসে — তাই এক টিক পরে পড়া */
        init () {
            this.$nextTick(() => {
                this.last = this.last || this.$refs.bn || null
                this.read()
            })
        },

        read () {
            this.bn = this.$refs.bn ? this.$refs.bn.value : ''
            this.channel = this.$refs.channel ? this.$refs.channel.value : 'whatsapp'
        },

        focus (event) {
            this.last = event.target
        },

        insert (name) {
            const el = this.last || this.$refs.bn

            if (! el) {
                return
            }

            const token = '{' + name + '}'
            const from = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length
            const to = typeof el.selectionEnd === 'number' ? el.selectionEnd : from

            el.value = el.value.slice(0, from) + token + el.value.slice(to)
            el.focus()
            el.setSelectionRange(from + token.length, from + token.length)
            this.read()
        },

        get preview () {
            return this.bn.replace(/\{([A-Za-z0-9_]+)\}/g, (m, k) => (Object.prototype.hasOwnProperty.call(sample, k) ? sample[k] : m)).trim()
        },

        get count () {
            const m = smsMeasure(this.preview)

            if (this.channel === 'sms') {
                return (words.countSms || '').replace('#n', String(m.length)).replace('#k', String(m.parts))
            }

            return (words.count || '').replace('#n', String(m.length))
        },
    }
}

/**
 * বিজ্ঞপ্তির সেটিংসের একটা সারি — ঘণ্টা আর চিঠি, পাশাপাশি।
 *
 * ── ⭐ কেন `x-model` নয়, DOM থেকে পড়া ───────────────────────────────
 * সার্ভার প্রতিটা টিকের অবস্থা `@checked` দিয়ে বসিয়ে দেয়। ⛔ `x-model`
 * বসালে Alpine চালু হওয়ার মুহূর্তে **নিজের শুরুর মান দিয়ে ওটা মুছে
 * দিত** — পর্দা খুললেই সব টিক উল্টে যেত, অথচ কেউ কিছু ছোঁয়নি, আর
 * সংরক্ষণে চাপ দিলে ঐ উল্টো অবস্থাটাই সত্যি হয়ে যেত।
 *
 * ⓘ তাই HTML-ই সত্যের একমাত্র উৎস, আর এই কম্পোনেন্ট কেবল একটা নিয়ম
 * মানায়: ঘণ্টা বন্ধ থাকলে চিঠিও বন্ধ।
 *
 * ── ⚠️ কেন টিকটা নিভিয়ে দেওয়াই যথেষ্ট নয় ───────────────────────────
 * নিষ্ক্রিয় (`disabled`) ঘর ফর্মের সাথে পাঠানোই হয় না, তাই সার্ভারে
 * ওটা "চাই না" হিসেবে পৌঁছায় — আর কন্ট্রোলারেও একই নিয়ম আলাদা করে
 * লেখা আছে। ⓘ দুই জায়গায় এক কথা, কারণ পর্দার নিয়ম কখনো পাহারা নয়:
 * JS বন্ধ থাকলেও উত্তরটা একই হতে হবে।
 */
export function notifyRow () {
    return {
        init () {
            const bell = this.$el.querySelector('[data-notify-bell]')
            const mail = this.$el.querySelector('[data-notify-mail]')
            const label = this.$el.querySelector('[data-notify-mail-label]')

            if (! bell || ! mail) return

            const follow = () => {
                mail.disabled = ! bell.checked
                label?.classList.toggle('opacity-40', ! bell.checked)
            }

            bell.addEventListener('change', follow)
            follow()
        },
    }
}

/*
 * ⭐ পিক — তালিকার লিংকে চাপলে ডকুমেন্টটা উপরেই খোলে।
 *
 * ── ⭐ মালিকের নিয়ম, ২৮ সেপ্টেম্বর ২০২৬ ───────────────────────────────
 * *"হাইপার লিংকে চাপলে পপআপ এলেই ভালো, নাহলে মডিউল/মেনু পরিবর্তন হয়ে
 * যায়, সেটা অত্যন্ত বিরক্তিকর।"*
 *
 * ── ⓘ একটাই শ্রোতা, প্রতিটা লিংকে নয় ────────────────────────────────
 * ⚠️ জরিপ: `doc-link` মোট ১৭৫টা লিংক-জায়গার মাত্র ২২টা, আর সেগুলো কেবল
 * বিক্রয় ও ক্রয়ে। বাকিগুলো কাঁচা `<a>` (বেশিরভাগ `partials/number.blade.php`
 * ধরনের এক-লাইনের পার্শিয়ালে) আর তিনটা ভাগাভাগি করা উপাদানে।
 * ⛔ উপাদান ধরে ছড়ালে বেশিরভাগ তালিকা বাদ পড়ত — নীরবে, কারণ বাদ পড়া
 * তালিকা কোনো পরীক্ষা লাল করে না।
 *
 * ── ⭐ ভুল আন্দাজ হলে যা হয়, সেটাই নকশার আসল কথা ────────────────────
 * ⓘ নিচের বাদের তালিকাটা নির্ভুলতার শর্ত **নয়**, কেবল ছাঁকনি: যেটা
 * ছাঁকনি পেরিয়ে গেল অথচ পিক-যোগ্য নয়, সে সাধারণ নেভিগেশনে গড়িয়ে পড়ে
 * (`fallback()`)। ⚠️ তাই সবচেয়ে খারাপ ফল "আগের মতোই পাতা বদলাল",
 * কখনোই "একটা ফাঁকা বাক্স"।
 */

/*
 * ⛔ যেসব লিংক কখনো পিকে যায় না।
 *
 * ⓘ ফর্মের পাতা (`/create`, `/edit`) — পপআপে ফর্ম ভরে সংরক্ষণ করলে
 * মানুষ কোথায় ফিরতেন সেটা অস্পষ্ট, আর অস্পষ্ট জায়গায় টাকার ফর্ম নয়।
 * ⓘ ছাপা ও নামানো — ওগুলো পাতা নয়, ফাইল।
 */
export const NEVER_PEEK = [
    '/create',
    '/edit',
    '/print',
    '/export',
    '/download',
    '/pdf',
]

/*
 * ⭐ টুকরোর চিহ্ন — সার্ভারের `Peek::FRAGMENT`-এর সাথে হুবহু এক।
 */
export const PEEK_FRAGMENT = 'data-peek-fragment'

/*
 * ⭐ উত্তরটা কি সত্যিই একটা পিক-টুকরো? হলে সেই একটা উপাদান, নাহলে `null`।
 *
 * ── ⛔ কেন, ২ অক্টোবর ২০২৬ ─────────────────────────────────────────────
 * আগে যা আসত তা-ই `innerHTML`-এ বসত। ⚠️ লগইন ফুরোলে লগইনের গোটা পাতা,
 * ফাইলের ঠিকানায় ফাইল, লেআউট-ছাড়া কোনো পাতা — সবই পপআপে ঢুকত, সাথে
 * আরেকটা মেনু, আরেকটা টপবার, **আরেকটা পিকের জানালা আর তার ক্লিক-শ্রোতা**।
 * ⓘ ৩০২টা পাতার লেআউট নিয়ে যে ভয়ে পিক একবার তুলে রাখা হয়েছিল
 * (`82a157bb`), সেটা ঠিক এই জায়গা।
 *
 * ⭐ নিয়ম এখন কড়া: দেহে **একটাই** মূল উপাদান, আর সে চিহ্ন বহন করে।
 * বাকি সব কিছু `null` — আর `null` মানে পুরো পাতায় গড়িয়ে পড়া, আগের মতো।
 */
export function peekFragmentOf (html) {
    if (typeof html !== 'string' || html.trim() === '') return null

    const doc = new DOMParser().parseFromString(html, 'text/html')
    const root = doc.body

    if (! root || root.childElementCount !== 1) return null

    const only = root.firstElementChild

    if (! only.hasAttribute(PEEK_FRAGMENT)) return null

    /* ⛔ টুকরোর ভিতরে আরেকটা জানালা — খোলস ঢুকে পড়েছে, বসানো নয় */
    if (only.querySelector('[x-data="peek"], [x-data^="commandCenter"]') !== null) return null

    return only
}

/* ⓘ যে অ্যাট্রিবিউটগুলো অন্য ঘরের id ধরে রাখে — পিকের ভিতরে নাম বদলালে এগুলোও বদলায় */
const PEEK_ID_REFS = ['form', 'data-form', 'for', 'list', 'aria-controls', 'aria-labelledby', 'aria-describedby']

/**
 * ⭐ পিকের পাতা নিজের ফর্মেই জমা দেয় — পেছনের তালিকায় নয় (মালিক, ১৪ ডিসেম্বর ২০২৬: "প্রিন্সিপালের তালিকায় মাস শুরুর দিন
 * এবং শেষের দিন সিলেক্ট করা যাচ্ছে না")।
 *
 * ⚠️ তালিকা আর ডকুমেন্টের পাতা দুইটাতেই `id="list-form"`। পিকে বসানো পাতার ছাঁকনির ঘর `form="list-form"` বলে, আর ব্রাউজার
 *   দলিলের **প্রথম** `#list-form` ধরে — পেছনের তালিকারটা। তারিখ বাছলে তাই তালিকাটা `?from=…` নিয়ে আবার খুলত, খতিয়ান
 *   যেমন ছিল তেমনই।
 * ⓘ তাই পিকের যে id পেছনের পাতায় আগে থেকেই আছে, সেটা `peek-…` হয়ে যায় (আর যে ঘর ঐ id ধরে, সেটাও); আর ঠিকানা-ছাড়া GET
 *   ফর্ম পিক করা পাতার ঠিকানাতেই যায় — ছাঁকনি দিলে সেই পাতা পুরো খোলে, বাছা তারিখসহ।
 *
 * @param {ParentNode} root  পিকের টুকরো (এখনো দলিলে বসেনি)
 * @param {string} url       পিক করা পাতার ঠিকানা
 * @param {Document} doc
 */
export function peekOwnsItsForms (root, url, doc = document) {
    const renamed = new Map()

    root.querySelectorAll('[id]').forEach((el) => {
        const id = el.id

        if (id !== '' && doc.getElementById(id) !== null) {
            renamed.set(id, 'peek-' + id)
            el.id = 'peek-' + id
        }
    })

    if (renamed.size > 0) {
        for (const attr of PEEK_ID_REFS) {
            root.querySelectorAll(`[${attr}]`).forEach((el) => {
                const value = el.getAttribute(attr) ?? ''
                const next = value.split(/\s+/).map(token => renamed.get(token) ?? token).join(' ')

                if (next !== value) {
                    el.setAttribute(attr, next)
                }
            })
        }
    }

    let target = url

    try {
        const at = new URL(url, doc.location?.href || 'http://localhost/')
        target = at.origin + at.pathname
    } catch {
        target = url
    }

    root.querySelectorAll('form').forEach((form) => {
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' && ! form.hasAttribute('action')) {
            form.setAttribute('action', target)
        }
    })
}

export function peek () {
    return {
        open: false,
        busy: false,
        failed: false,

        /* ⓘ ৪০৩/৪০৪ — দরজা বন্ধ; কাগজের বদলে এক লাইনের কারণ */
        refused: false,
        url: '',
        title: '',

        /* ⓘ `document`-এ বসানো শ্রোতা — সরানোর জন্য ধরে রাখতে হয় */
        listener: null,

        /* ⓘ ফেরার সময় ফোকাসটা যে লিংক থেকে এসেছিল সেখানেই ফেরত যায় */
        cameFrom: null,

        /*
         * ⓘ শ্রোতাটা `document`-এ, কারণ তালিকার লিংকগুলো শত শত জায়গায়
         * আঁকা হয় আর একটাও বদলানো হয়নি ([[peek.blade.php]])।
         *
         * ⛔ আর সে আবার সরেও যায়। ⚠️ না সরলে দুইটা শ্রোতা একসাথে
         * দাঁড়াতে পারত, আর তখন **একটা ক্লিকে দুইটা অনুরোধ** যেত —
         * অ্যাপে লেআউট একবারই বসায় বলে ওটা চোখে পড়ত না, কিন্তু ভুলটা
         * তাতে কম হয় না।
         */
        init () {
            this.listener = (event) => this.maybe(event)

            document.addEventListener('click', this.listener)
        },

        destroy () {
            document.removeEventListener('click', this.listener)
        },

        /*
         * ⛔ বাঁ-ক্লিক ছাড়া কিছুই নয়। ⚠️ Ctrl/⌘ নতুন ট্যাব, Shift নতুন
         * জানালা, মাঝের বোতামও নতুন ট্যাব — ঐ তিনটা কেড়ে নিলে মানুষ
         * ডকুমেন্ট পাশাপাশি খোলার ক্ষমতাটাই হারাতেন।
         */
        maybe (event) {
            if (event.defaultPrevented) return
            if (event.button !== 0) return
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return

            const link = event.target.closest('a')

            if (! this.peekable(link)) return

            event.preventDefault()
            this.cameFrom = link
            this.show(link.href)
        },

        peekable (link) {
            if (link === null) return false
            if (link.hasAttribute('download')) return false
            if (link.hasAttribute('data-no-peek')) return false

            /* ⛔ `target` বসানো মানে লেখক নিজেই অন্য জায়গা চেয়েছেন */
            if (link.target !== '' && link.target !== '_self') return false

            /* ⛔ ফর্মের ভিতরের লিংক — বাতিল/ফিরে যাওয়ার লিংক হয় */
            if (link.closest('form') !== null) return false

            /*
             * ⛔ কেবল পাতার ভিতরের লিংক — মালিকের অভিযোগ, ৩০ সেপ্টেম্বর ২০২৬।
             * ⚠️ বাঁ পাশের মেনুতে মডিউলে চাপলে পাতা না খুলে পপআপ আসছিল।
             * মেনু, মডিউল-পটি, মাথার সারি — ওগুলো পথ বদলানোর জন্যই, আর
             * নিয়মটা ছিল কেবল **তালিকার ডকুমেন্ট-লিংকের** জন্য।
             */
            if (link.closest('main') === null) return false
            if (link.closest('nav, header, aside, [role="navigation"]') !== null) return false

            if (link.origin !== window.location.origin) return false

            const href = link.getAttribute('href') || ''

            if (href === '' || href.startsWith('#')) return false

            /* ⓘ একই পাতার নোঙর — পিক করলে পাতাটা নিজের ভিতরে খুলত */
            if (link.pathname === window.location.pathname) return false

            /*
             * ⛔ কেবল একটা ডকুমেন্ট — ঠিকানার শেষ অংশটা তার নম্বর
             * (`/sales/invoice/7`)। ⓘ তালিকা, মডিউল আর রিপোর্টের পাতা
             * (`/sales/invoice`, `/backup/dashboard`) আগের মতোই পুরো পাতায় খোলে।
             */
            if (! /\/\d+\/?$/.test(link.pathname)) return false

            for (const part of NEVER_PEEK) {
                if (link.pathname.endsWith(part) || link.pathname.includes(part + '/')) {
                    return false
                }
            }

            return true
        },

        async show (url) {
            this.url = url
            this.open = true
            this.busy = true
            this.failed = false
            this.refused = false
            this.$refs.body.innerHTML = ''

            let fragment = null
            let refused = false

            try {
                const res = await fetch(url, {
                    headers: { 'X-Peek': '1' },
                    credentials: 'same-origin',
                    redirect: 'follow',
                })

                /*
                 * ⛔ ৪০৩ বা ৪০৪ হলে ফাঁকা বাক্স নয়, আর পুরো পাতায় গড়িয়ে
                 * পড়াও নয় — দরজাটা পিকে বদলায় না, তাই উত্তরটা "খোলা যায়
                 * না", আর সেটা এক লাইনে বলা হয়। ⚠️ সার্ভারের ত্রুটির পাতাটা
                 * বসানো হয় না: ওটা নিজের `<html>` নিয়ে আসে (২ অক্টোবর ২০২৬)।
                 */
                if (res.status === 403 || res.status === 404) {
                    refused = true
                } else if (res.ok) {
                    fragment = peekFragmentOf(await res.text())
                }
            } catch {
                fragment = null
            }

            this.busy = false

            if (refused) {
                this.refused = true
                this.title = ''
                this.$refs.panel.focus()

                return
            }

            /*
             * ⭐ টুকরো নয় এমন যেকোনো উত্তর — লগইনের পাতা, ফাইল, লেআউট-
             * ছাড়া পাতা — পুরো পাতায় গড়িয়ে পড়ে, পপআপে বসে না।
             */
            if (fragment === null) {
                this.fallback()

                return
            }

            const node = document.importNode(fragment, true)

            peekOwnsItsForms(node, url)
            this.$refs.body.appendChild(node)
            this.title = this.$refs.body.querySelector('h1, h2')?.textContent?.trim() || ''
            this.$refs.panel.focus()
        },

        /*
         * ⓘ পিক না পারলে ব্রাউজার যা করত, সেটাই — পাতাটা খোলা।
         *
         * ⛔ `location.assign()`, `location.href =` নয়। ⓘ দুইটা একই কাজ
         * করে, কিন্তু একটা **ডাকা যায় এমন পদ্ধতি** — তাই পরীক্ষা সত্যিই
         * দেখতে পারে সে ঐ ঠিকানাতেই গেল কি না। ⚠️ `href` বসালে দাবিটা
         * বেশিরভাগ "জানালা খোলা রইল না" পর্যন্তই থামত, আর গড়িয়ে পড়ার
         * আসল অংশটা কোথাও প্রমাণিত হত না।
         */
        fallback () {
            this.open = false
            window.location.assign(this.url)
        },

        close () {
            this.open = false
            this.busy = false
            this.failed = false
            this.refused = false
            this.$refs.body.innerHTML = ''

            this.cameFrom?.focus()
            this.cameFrom = null
        },
    }
}

/**
 * ⭐ ঘণ্টা — ড্রয়ারের ট্যাব আর নিরাপদ polling (মালিকের স্পেক §৯ক; বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১)।
 *
 * ⓘ ট্যাব (সব / না-পড়া / অনুমোদন / কাজ / ব্যবস্থা) কেবল দেখানো-লুকানো — সারিগুলো সার্ভার একবারই এঁকে দেয়, তাই JS বন্ধ
 * থাকলেও সব খবর দেখা যায়।
 *
 * ── ⛔ polling ডিফল্টে বন্ধ ────────────────────────────────────────────
 * মালিক ২১ অক্টোবর ২০২৬ পর্যন্ত চলমান polling স্থগিত রেখেছেন। `data-poll-seconds` শূন্য হলে (সুইচ বন্ধ) কিছুই চলে না —
 * পাতা খোলার সময়ের সংখ্যাটাই থাকে, আগের মতো। চালু হলে কেবল না-পড়া গোনা আনে (একটা ছোট JSON), পাতা লুকানো থাকলে আনে
 * না, আর ভুল হলে চুপচাপ পরের পালায় আবার চেষ্টা করে — ঘণ্টা কখনো পাতা ভাঙে না। ⓘ সার্ভারে প্রতি মিনিটে ৩০ বারের সীমা।
 */
export function notifyBell () {
    return {
        open: false,
        tab: 'all',
        count: 0,
        title: '',

        init () {
            const el = this.$el
            const base = Number(el.dataset.base || 0)
            const seconds = Number(el.dataset.pollSeconds || 0)
            const url = el.dataset.pollUrl || ''

            this.count = Number(el.dataset.count || 0)
            this.title = el.dataset.label || ''

            if (seconds < 15 || url === '') return

            setInterval(() => {
                if (document.hidden) return

                fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then((response) => response.ok ? response.json() : null)
                    .then((data) => {
                        if (data && typeof data.unread === 'number') this.count = base + data.unread
                    })
                    .catch(() => {})
            }, seconds * 1000)
        },

        toggle () {
            this.open = ! this.open

            if (this.open) {
                this.fill()
            }
        },

        /*
         * ⭐ তিন ABOS রূপে তালিকাটা প্রথমবার খুললে আনা — একবারই (মালিকের নমুনা, ২৬ নভেম্বর ২০২৬)। ⓘ নতুন সারিগুলোর Alpine (ট্যাব, দেখানো)
         *   এই উপাদানের ভিতরেই জাগে ([[Alpine.initTree]]); না এলে "আবার চেষ্টা" লেখা আর সব খবরের পাতার লিংক।
         */
        fill () {
            const box = this.$el.closest('[data-notify-bell-root]')?.querySelector('[data-bell-list]')

            if (! box || box.dataset.state === 'loading' || box.dataset.state === 'done') return

            box.dataset.state = 'loading'
            fetch(box.dataset.bellUrl, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then((response) => response.ok ? response.text() : Promise.reject(new Error(String(response.status))))
                .then((html) => {
                    box.innerHTML = html
                    box.dataset.state = 'done'
                    window.Alpine?.initTree(box)
                })
                .catch(() => {
                    box.dataset.state = ''
                    box.querySelector('[data-bell-wait]')?.classList.add('hidden')
                    box.querySelector('[data-bell-failed]')?.classList.remove('hidden')
                })
        },

        close () {
            this.open = false
        },

        pick (tab) {
            this.tab = tab
        },

        picked (tab) {
            return this.tab === tab
        },

        /** এই সারিটা এখনকার ট্যাবে দেখাবে কি — `category` আর পড়া কি না */
        shows (category, unread) {
            if (this.tab === 'all') return true
            if (this.tab === 'unread') return unread

            return this.tab === category
        },

        hasCount () {
            return this.count > 0
        },

        /**
         * বোতামের নাম — সংখ্যাসহ ("নজরে আনার মতো (3)")। ⓘ ব্যাজে যে সংখ্যা চোখে পড়ে, পর্দা-পাঠকের নামেও সেটা থাকে
         * (Lighthouse/axe label-content-name-mismatch, ১ ডিসেম্বর ২০২৬); শূন্যে কেবল নাম।
         */
        label () {
            return this.count > 0 ? `${this.title} (${this.count})` : this.title
        },
    }
}

/**
 * ⭐ এই ব্রাউজারে Web Push চালু/বন্ধ — নিজের সেটিংসের পাতায় (মালিকের স্পেক §৭; বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ২)।
 *
 * ⓘ অনুমতি ব্রাউজার নিজে চায়; "না" বললে কিছুই হয় না। VAPID-এর প্রকাশ্য চাবি পাতা থেকে (`data-key`); মাধ্যম সংযুক্ত না
 * থাকলে বোতামটাই আঁকা হয় না। ঠিকানা আর ব্রাউজারের চাবি সার্ভারে যায় CSRF টোকেনসহ।
 */
export function pushToggle () {
    return {
        supported: false,
        subscribed: false,
        busy: false,
        failed: false,

        init () {
            this.supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
            if (! this.supported) return

            navigator.serviceWorker.getRegistration('/notification-sw.js')
                .then((reg) => reg ? reg.pushManager.getSubscription() : null)
                .then((sub) => { this.subscribed = sub !== null })
                .catch(() => {})
        },

        isOn () {
            return this.subscribed
        },

        canUse () {
            return this.supported
        },

        toggle () {
            if (this.busy) return
            this.busy = true
            this.failed = false

            const done = () => { this.busy = false }
            const fail = () => { this.failed = true; this.busy = false }

            if (this.subscribed) {
                this.leave().then(done, fail)
            } else {
                this.join().then(done, fail)
            }
        },

        join () {
            const el = this.$el
            const key = el.dataset.key || ''

            return Notification.requestPermission().then((answer) => {
                if (answer !== 'granted') throw new Error('denied')

                return navigator.serviceWorker.register('/notification-sw.js')
            }).then((reg) => reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlKey(key),
            })).then((sub) => send(el.dataset.subscribeUrl, el, sub.toJSON()))
                .then(() => { this.subscribed = true })
        },

        leave () {
            const el = this.$el

            return navigator.serviceWorker.getRegistration('/notification-sw.js')
                .then((reg) => reg ? reg.pushManager.getSubscription() : null)
                .then((sub) => {
                    if (! sub) return null
                    const endpoint = sub.endpoint

                    return sub.unsubscribe().then(() => send(el.dataset.unsubscribeUrl, el, { endpoint }))
                })
                .then(() => { this.subscribed = false })
        },
    }
}

function urlKey (base64) {
    const padded = (base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')
    const raw = atob(padded)

    return Uint8Array.from(raw, (c) => c.charCodeAt(0))
}

function send (url, el, body) {
    const token = el.querySelector('input[name="_token"]')?.value ?? ''

    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        // ⓘ ফেরত-পাঠানো (redirect) মানে সার্ভার রাজি হয়নি — অনুসরণ করলে পরের পাতার ২০০ সফল দেখাত
        redirect: 'manual',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(body),
    }).then((response) => {
        if (! response.ok) throw new Error('refused')

        return response
    })
}

/*
 * ⭐ নিচের চলন্ত ঘোষণা — থামানো/চালানোর বোতাম আর চলার গতি (মালিক, ২১ অক্টোবর ২০২৬, fe-র মাধ্যমে: *"জরুরি সতর্কতা উপরে
 * স্থির, ঘোষণা নিচে চলন্ত"*; [[shell.statusbar]])।
 *
 * ⓘ চলাটা CSS-এর (`abos-ticker`, app.css) — JS ছাড়াও চলে, মাউস রাখলে বা Tab-এ ফোকাস এলে থামে, আর যিনি চলন্ত জিনিস বন্ধ
 * রেখেছেন তাঁর পর্দায় নড়েই না (`motion-safe:`)। এই কম্পোনেন্ট কেবল দুইটা কাজ করে:
 *   • ⏸/▶ — WCAG 2.2.2: নড়া লেখা থামানোর একটা পথ, আর বাছাইটা এই ব্রাউজারে মনে থাকে। ⓘ মনে রাখাটা সুবিধা, নিয়ম নয় —
 *     localStorage না পেলে (গোপন জানালা, আটকানো সাইট-ডেটা) চুপচাপ চলন্তই থাকে, পাতা ভাঙে না।
 *   • গতি লেখার দৈর্ঘ্য ধরে — সেকেন্ডে ~৪০px। ⛔ বাঁধা ৩০ সেকেন্ডে লম্বা ঘোষণা দৌড়াত আর ছোটটা হামাগুড়ি দিত; ধীর আর
 *     সমান গতিই পড়া যায়।
 */
export const TICKER_KEY = 'abos.ticker.paused'
export const TICKER_SPEED = 40

/** এক কপির চওড়া (px) থেকে এক পাক কত সেকেন্ড — কখনো ২০-এর কম নয়, ছোট লেখা যেন ছুটে না পালায় */
export function tickerSeconds (width) {
    return Math.max(20, Math.round(width / TICKER_SPEED))
}

function tickerRemembered () {
    try {
        return window.localStorage.getItem(TICKER_KEY) === '1'
    } catch {
        return false
    }
}

function tickerRemember (paused) {
    try {
        if (paused) {
            window.localStorage.setItem(TICKER_KEY, '1')
        } else {
            window.localStorage.removeItem(TICKER_KEY)
        }
    } catch {
        // ⓘ মনে না থাকলেও বোতামটা এই পাতায় কাজ করে
    }
}

export function noticeTicker () {
    return {
        paused: false,
        pauseLabel: '',
        playLabel: '',

        init () {
            const el = this.$el

            this.pauseLabel = el.dataset.pauseLabel || ''
            this.playLabel = el.dataset.playLabel || ''
            this.paused = tickerRemembered()

            const copy = el.querySelector('[data-ticker-copy]')
            const width = copy ? copy.offsetWidth : 0

            if (width > 0) {
                el.style.setProperty('--ticker-duration', tickerSeconds(width) + 's')
            }
        },

        toggle () {
            this.paused = ! this.paused
            tickerRemember(this.paused)
        },

        /** `data-state` — CSS এটা দেখে চলা থামায় */
        get state () {
            return this.paused ? 'paused' : 'running'
        },

        get running () {
            return ! this.paused
        },

        /** বোতামের নাম — এখন চাপলে কী হবে */
        get label () {
            return this.paused ? this.playLabel : this.pauseLabel
        },
    }
}

/**
 * ⓘ "+ তৈরি করুন"-এর তালিকা — ফোনের নিচের বারের ＋ পরের টিকে খোলে (`open-create-menu`, [[shell.bottom-nav]])।
 * ⛔ আগে পাতায় `setTimeout(() => open = true)` লেখা ছিল — CSP-Alpine তীর-ফাংশন পড়তে পারে না, তাই ＋ চাপলে কিছুই হত না
 * ([[csp-expressions.test.js]], ৭ নভেম্বর ২০২৬)।
 */
export function createMenu () {
    return {
        open: false,
        q: '',
        // ⭐ বাকি সব তৈরির পাতা, মডিউল ধরে — প্রথমবার খুললে আনা (মালিক, ৩১ ডিসেম্বর ২০২৬)
        modules: [],
        failed: false,
        loaded: false,
        openSoon () {
            setTimeout(() => this.show())
        },
        toggle () {
            if (this.open) this.open = false
            else this.show()
        },
        closeOutside (event) {
            // ⓘ বোতামটা নিজেই খোলে-বন্ধ করে — তার চাপ এখানেও গুনলে একই চাপে বন্ধ হয়ে আবার খুলত
            if (! this.$root.querySelector('button')?.contains(event.target)) this.open = false
        },
        show () {
            this.open = true
            this.q = ''
            return this.load()
        },
        async load () {
            if (this.loaded) return
            this.loaded = true
            this.failed = false
            try {
                const res = await fetch(this.$root.dataset.createUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                if (! res.ok) throw new Error(String(res.status))
                this.modules = (await res.json()).modules ?? []
            } catch {
                this.loaded = false
                this.failed = true
            }
        },
        shows (label) {
            const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean)
            const name = String(label).toLowerCase()
            return words.every((word) => name.includes(word))
        },
        // ⓘ মডিউলের নাম লিখলে তার সব সারি নয় — সারির নামেই খোঁজা, তাই খালি শিরোনাম পড়ে থাকে না
        moduleShows (module) {
            return module.rows.some((row) => this.shows(row.label))
        },
        get nothingFound () {
            if (this.q.trim() === '' || this.failed) return false
            return ! this.modules.some((module) => this.moduleShows(module))
                && ! [...this.$root.querySelectorAll('[data-create-name]')].some((row) => this.shows(row.dataset.createName))
        },
    }
}
