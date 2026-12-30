/*
 * পর্দার নিজস্ব স্ক্রিপ্টগুলো — আগে ব্লেডের `<script @nonce>`-এ ছিল।
 *
 * ── ⛔ কেন ওখানে থাকা আর চলে না, ১৯ সেপ্টেম্বর ২০২৬ ────────────────────
 * ব্লেড একটা বৈশ্বিক ফাংশন লিখত (`function journalForm()`), আর পর্দা
 * ডাকত `x-data="journalForm()"`। ⓘ সাধারণ Alpine `with`-এর ভিতরে চালায়,
 * তাই বৈশ্বিক নামও পেত। ⚠️ CSP-Alpine কেবল কম্পোনেন্টের নাম দেখে —
 * `journalForm` তার কাছে "Undefined variable"। তাই প্রতিটা এখন
 * `Alpine.data()`-এ নিবন্ধিত, আর ব্লেডের যা লাগত (অনুবাদ, ঠিকানা) সেটা
 * আসে প্যারামিটারে।
 *
 * ⓘ ভিতরের যুক্তি হুবহু সরানো — মন্তব্যসহ।
 */

import { taka } from './money.js'


/*
 * নোট গোনার হিসাব।
 *
 * ── আগে এটা কাজ করত না, আর নীরবেই করত না ────────────────────
 * প্রতিটা ঘরে @input="recount()" ছিল, আর recount() ভেতরে
 * this.$el.querySelectorAll('input[data-note]') দিয়ে ঘরগুলো
 * খুঁজত। কিন্তু হ্যান্ডলারের ভেতরে $el মানে **যে ঘরে টাইপ করা
 * হয়েছে সেই ঘরটা**, কম্পোনেন্টের গোড়া নয় — আর একটা input-এর
 * ভেতরে কোনো input থাকে না। তাই তালিকাটা সবসময় খালি আসত,
 * total সবসময় ০ থাকত, আর Save বোতামটা (total <= 0 হলে
 * নিষ্ক্রিয়) কখনো সক্রিয় হত না।
 *
 * কনসোলে কোনো এরর ছিল না — তাই টেস্টও কিছু বলত না, আর
 * "দিনশেষে গণনা" ও "নগদ মিলকরণ" দুইটা ফিচারই ব্যবহারের
 * অযোগ্য ছিল, অথচ পর্দাটা দেখতে ঠিকই লাগত।
 *
 * এখন DOM ঘাঁটা হয় না। ঘরগুলো x-model দিয়ে counts-এ বাঁধা,
 * আর যোগফল counts থেকেই গোনা — তাই একই ভুল আর ঘটতে পারে না।
 */
export function cashCount({ zeroConfirm = '' } = {}) {
    return {
        busy: false,
        counts: {},
        lineOf(note) {
            return note * (this.counts[note] || 0);
        },
        get total() {
            return Object.entries(this.counts).reduce(
                (sum, [note, qty]) => sum + Number(note) * (Number(qty) || 0), 0,
            );
        },
        get pieces() {
            return Object.values(this.counts).reduce(
                (sum, qty) => sum + (Number(qty) || 0), 0,
            );
        },
        format(n) {
            return taka(n);
        },
        /*
         * খালি ড্রয়ারও গোনা যায় — কিন্তু জিজ্ঞেস করে।
         *
         * শূন্য গণনা একটা সত্যিকারের ঘটনা (ড্রয়ার খালি), আর
         * সেটা আটকে দিলে ওই দিনটার মিলকরণই করা যেত না। কিন্তু
         * ফাঁকা ফর্ম ভুল করে পাঠালে বইয়ের পুরো টাকাটা
         * "ঘাটতি" হয়ে সমন্বয়ে বসে যেত — তাই একবার জিজ্ঞেস।
         */
        guard(event) {
            if (this.busy) { event.preventDefault(); return; }

            if (this.total <= 0 && ! window.confirm(zeroConfirm)) {
                event.preventDefault();
                return;
            }

            this.busy = true;
        },
        /*
         * ভুল সংশোধনের পর ফর্মটা ফিরে এলে (old input) ঘরগুলোয়
         * সংখ্যা লেখা থাকে; x-model খালি counts দেখে সেগুলো
         * মুছে দিত, তাই আগে একবার পড়ে নেওয়া হয়।
         */
        init() {
            this.$root.querySelectorAll('input[data-note]').forEach((input) => {
                this.counts[input.dataset.note] = parseInt(input.value, 10) || 0;
            });
        },
    };
}

export function journalForm() {
    return {
        busy: false,
        debit: 0,
        credit: 0,
        // শূন্য-শূন্যও "মিলছে" নয়: একটা খালি জাবেদা সেভ করতে
        // দিলে লেজারে কিছুই বসত না অথচ নম্বরটা খরচ হয়ে যেত
        get balanced() {
            return this.debit > 0 && Math.abs(this.debit - this.credit) < 0.005;
        },
        // কিছু টাইপ হয়েছে কি না — ভুলের বার্তা তার আগে নয়
        get touched() {
            return this.debit > 0 || this.credit > 0;
        },
        format(n) {
            return taka(n);
        },
        /*
         * $root, $el নয় — আর এই এক অক্ষরেই ফিচারটা মরে ছিল।
         *
         * @input="recount()" থেকে ডাকা হলে Alpine-এর $el মানে
         * **যে ঘরে টাইপ করা হয়েছে সেই input-টা**, কম্পোনেন্টের
         * গোড়া নয়। একটা input-এর ভেতরে আর কোনো input থাকে না,
         * তাই তালিকাটা সবসময় খালি আসত, debit ও credit দুইটাই
         * ০ থাকত, balanced কখনো true হত না — আর "Save and post"
         * বোতামটা balanced দেখে নিষ্ক্রিয় থাকে।
         *
         * ফল: **কোনো জাবেদা কখনো সেভ করা যেত না।** কনসোলে এরর
         * নেই, পর্দা দেখতে নিখুঁত, শুধু বোতামে ক্লিক করা যায় না।
         * নগদ গণনার পর্দায় হুবহু একই ভুল ছিল — একই দিনে ধরা
         * পড়েছে দুইটাই।
         *
         * $root কম্পোনেন্টের গোড়া, যেখান থেকেই ডাকা হোক।
         */
        recount() {
            const sum = (sel) => [...this.$root.querySelectorAll(sel)]
                .reduce((t, i) => t + amountOf(i.value), 0);
            this.debit = sum('input[name$="[debit]"]');
            this.credit = sum('input[name$="[credit]"]');
            this.syncKind();
            this.checkLines();
            this.askLedger();
        },

        /*
         * ── ⭐ সারি যোগ, কপি, উল্টানো, মোছা — জাবেদার আন্তর্জাতিক নকশা (মালিক "ok", ২ ডিসেম্বর ২০২৬) ──
         * ⛔ আগে নতুন জাবেদায় ঠিক ৫টা সারি, আর ছয় নম্বর দেওয়ার বোতামই ছিল না। এখন নতুন সারি আসে পাতার ছাঁচ থেকে
         * (`<template data-jv-row>`, [[partials/journal-line]]) — সার্ভারের সারির হুবহু একই, কেবল সূচক `__I__`-এর জায়গায়।
         * ⓘ সূচক কেবল বাড়ে, কখনো ফেরে না: মোছা সারির নম্বর আবার দিলে দুইটা সারি একই নাম পেত আর একটা হারাত।
         */
        next: 0,
        filled: 0,
        empty: 0,
        oneSide: true,
        accountsSet: true,
        effect: [],
        effectAsked: false,
        periodOpen: true,
        ruleMessage: '',
        askTimer: null,

        init() {
            this.next = this.$root.querySelectorAll('[data-jv-line]').length;
            this.$root.querySelectorAll('[data-jv-amount]').forEach((i) => { i.value = moneyText(amountOf(i.value)); });
            this.recount();
        },
        lines() {
            return this.$root.querySelector('[data-jv-lines]');
        },
        makeRow() {
            const shape = this.$root.querySelector('script[data-jv-row]');
            const at = this.next++;
            const holder = document.createElement('tbody');
            holder.innerHTML = shape.textContent.replaceAll('__I__', String(at)).replaceAll('__N__', String(at + 1));

            return holder.firstElementChild;
        },
        addRows(event) {
            const count = parseInt(event?.currentTarget?.dataset?.count || '1', 10) || 1;
            for (let k = 0; k < count; k++) this.lines().appendChild(this.makeRow());
            this.renumber();
            this.recount();
        },
        keyAdd(event) {
            if (!event.altKey || (event.key !== 'n' && event.key !== 'N')) return;
            event.preventDefault();
            this.lines().appendChild(this.makeRow());
            this.renumber();
        },
        rowAction(event) {
            const button = event.target.closest('[data-row-act]');
            if (!button) return;

            const row = button.closest('[data-jv-line]');
            button.closest('details')?.removeAttribute('open');
            const act = button.dataset.rowAct;

            if (act === 'above') row.before(this.makeRow());
            if (act === 'dup') this.copyRow(row);
            if (act === 'flip') this.flipRow(row);
            if (act === 'del') {
                row.remove();
                if (!this.lines().querySelector('[data-jv-line]')) this.lines().appendChild(this.makeRow());
            }

            this.renumber();
            this.recount();
        },
        copyRow(row) {
            const copy = this.makeRow();
            row.after(copy);
            ['[data-jv-narration]', '[data-jv-cost]', '[data-jv-amount="debit"]', '[data-jv-amount="credit"]'].forEach((sel) => {
                const from = row.querySelector(sel);
                const to = copy.querySelector(sel);
                if (from && to) to.value = from.value;
            });
            // ⓘ খাত আর পক্ষ খোঁজার ঘরে — বাইরে থেকে মান বসানোর ঘটনা ([[partySearch.setFromOutside()]]); কম্পোনেন্ট চালু হওয়ার পরে
            const picks = [...row.querySelectorAll('[x-data^="partySearch"] input[type=hidden]')].map((i) => i.value);
            this.$nextTick(() => {
                copy.querySelectorAll('[x-data^="partySearch"]').forEach((root, k) => {
                    if (picks[k]) root.dispatchEvent(new CustomEvent('party-search-set', { detail: { value: picks[k] } }));
                });
                this.recount();
            });
        },
        flipRow(row) {
            const d = row.querySelector('[data-jv-amount="debit"]');
            const c = row.querySelector('[data-jv-amount="credit"]');
            [d.value, c.value] = [c.value, d.value];
        },
        renumber() {
            this.$root.querySelectorAll('[data-jv-line] [data-jv-no]').forEach((cell, k) => { cell.textContent = String(k + 1); });
        },

        /* ⭐ পার্থক্য শেষ সারিতে — খাত বাছা অথচ অঙ্ক খালি শেষ সারিটায়, না থাকলে নতুন সারিতে (SAP-এর মতো) */
        fillDifference() {
            const gap = Math.round((this.debit - this.credit) * 100) / 100;
            if (gap === 0) return;

            const rows = [...this.$root.querySelectorAll('[data-jv-line]')];
            const empty = (r) => amountOf(r.querySelector('[data-jv-amount="debit"]').value) === 0
                && amountOf(r.querySelector('[data-jv-amount="credit"]').value) === 0;
            let target = rows.reverse().find((r) => empty(r) && r.querySelector('input[name$="[account_id]"]')?.value);
            target ??= rows.find(empty);
            if (!target) {
                target = this.makeRow();
                this.lines().appendChild(target);
                this.renumber();
            }

            target.querySelector(`[data-jv-amount="${gap > 0 ? 'credit' : 'debit'}"]`).value = moneyText(Math.abs(gap));
            this.recount();
        },

        /* ⓘ ঘর ছাড়লে কমা আর দুই দশমিক; ঋণাত্মক চলে না */
        tidyAmount(event) {
            const input = event.target;
            if (!input.matches?.('[data-jv-amount]')) return;
            input.value = moneyText(amountOf(input.value));
            this.recount();
        },

        /* ⓘ পাঠানোর আগে কমা ওঠে — সার্ভার সংখ্যা চায় */
        submit(event) {
            if (this.busy) {
                event.preventDefault();

                return;
            }
            this.$root.querySelectorAll('[data-jv-amount]').forEach((i) => { i.value = i.value.replace(/,/g, ''); });
            this.busy = true;
        },

        /* ── পোস্টের আগের যাচাই — পর্দায় যা জানা যায় ── */
        checkLines() {
            let filled = 0;
            let empty = 0;
            let oneSide = true;
            let accountsSet = true;
            this.$root.querySelectorAll('[data-jv-line]').forEach((r) => {
                const d = amountOf(r.querySelector('[data-jv-amount="debit"]')?.value);
                const c = amountOf(r.querySelector('[data-jv-amount="credit"]')?.value);
                const account = r.querySelector('input[name$="[account_id]"]')?.value;
                if (d > 0 && c > 0) oneSide = false;
                if ((d > 0 || c > 0) && !account) accountsSet = false;
                if (account && (d > 0 || c > 0)) filled++;
                else empty++;
                r.toggleAttribute('data-jv-both', d > 0 && c > 0);
            });
            this.filled = filled;
            this.empty = empty;
            this.oneSide = oneSide;
            this.accountsSet = accountsSet;
        },
        get shortText() {
            const gap = this.debit - this.credit;

            return gap === 0 ? '' : taka(Math.abs(gap));
        },
        get shortSide() {
            return this.debit > this.credit ? 'credit' : 'debit';
        },
        get allClear() {
            return this.balanced && this.oneSide && this.accountsSet && this.periodOpen && this.ruleMessage === '';
        },
        // ⓘ CSP-র Alpine লম্বা কথা বোঝে না — পর্দার প্রতিটা লেখা এখানে গড়া, ছাঁচ ফর্মের data-*-এ ([[journal-form]])
        get countText() {
            return (this.$root.dataset.countTpl || '').replace('§F', String(this.filled)).replace('§E', String(this.empty));
        },
        get shortLine() {
            const side = this.shortSide === 'credit' ? this.$root.dataset.wordCredit : this.$root.dataset.wordDebit;

            return (this.$root.dataset.shortTpl || '').replace('§A', this.shortText).replace('§S', side || '');
        },
        get diffLine() {
            return `${this.$root.dataset.diffWord || ''} ${this.shortText}`;
        },
        get gapState() {
            if (this.balanced) return 'ok';

            return this.touched ? 'bad' : 'idle';
        },
        get gapText() {
            if (this.balanced) return '✓';

            return this.shortText || '—';
        },
        get rulesOk() {
            return this.ruleMessage === '';
        },
        get hasEffect() {
            return this.effect.length > 0;
        },

        /* ⭐ জাবেদার ধরন — সাধারণ · মাসশেষের সমন্বয় (is_adjusting) · উল্টো দাখিলা (reverse_on)।
           ⓘ উল্টো দাখিলা না হলে তারিখের ঘর বন্ধ থাকে, তাই পাঠানোই হয় না — পুরনো তারিখ চুপচাপ থেকে গেলে জাবেদা নিজে উল্টে যেত */
        syncKind() {
            const picked = this.$root.querySelector('input[name="jv_kind"]:checked')?.value || 'n';
            const flag = this.$root.querySelector('input[type=hidden][name="is_adjusting"]');
            if (flag) flag.value = picked === 'a' ? '1' : '0';
            const box = this.$root.querySelector('[data-jv-reverse]');
            if (box) {
                box.hidden = picked !== 'r';
                box.querySelectorAll('input').forEach((i) => { i.disabled = picked !== 'r'; });
            }
            this.$root.querySelectorAll('[data-jv-kind-option]').forEach((o) => o.toggleAttribute('data-on', o.dataset.jvKindOption === picked));
        },

        /* ── সার্ভারকে জিজ্ঞাসা: খাতের নিয়ম, মাস খোলা কি না, আর পোস্ট হলে জের ([[VoucherController::simulate()]]) ── */
        askLedger() {
            const url = this.$root.dataset.simulate;
            if (!url) return;
            clearTimeout(this.askTimer);
            this.askTimer = setTimeout(() => this.fetchLedger(url), 450);
        },
        async fetchLedger(url) {
            const body = new FormData(this.$root);
            body.set('type', 'journal');
            body.delete('_method');
            body.forEach((v, k) => { if (/\[(debit|credit)\]$/.test(k)) body.set(k, String(v).replace(/,/g, '')); });
            // ⓘ খালি সারি সার্ভারে যায় না — সেভের মতোই; পাঠালে সার্ভার বলত "একটা সারির খাত পাওয়া যাচ্ছে না" (demo-তে ধরা, ২ ডিসেম্বর)
            const blank = new Set();
            this.$root.querySelectorAll('[data-jv-line]').forEach((r) => {
                const name = r.querySelector('[data-jv-amount="debit"]')?.name || '';
                const at = (name.match(/^lines\[(\d+)\]/) || [])[1];
                const account = r.querySelector('input[name$="[account_id]"]')?.value;
                const d = amountOf(r.querySelector('[data-jv-amount="debit"]')?.value);
                const c = amountOf(r.querySelector('[data-jv-amount="credit"]')?.value);
                if (at !== undefined && !account && d === 0 && c === 0) blank.add(`lines[${at}]`);
            });
            [...body.keys()].forEach((k) => { if (blank.has(k.replace(/\[[^\]]+\]$/, ''))) body.delete(k); });
            try {
                const res = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                this.effect = data.effect || [];
                this.effectAsked = true;
                this.periodOpen = data.period_open !== false;
                this.ruleMessage = data.message || '';
                const before = {};
                this.effect.forEach((e) => { before[e.account_id] = e; });
                this.$root.querySelectorAll('[data-jv-line]').forEach((r) => {
                    const id = r.querySelector('input[name$="[account_id]"]')?.value;
                    const hint = r.querySelector('[data-jv-hint]');
                    if (hint) hint.textContent = id && before[id] ? `${this.$root.dataset.nowWord} ${before[id].before} ${this.sideWord(before[id].before_side)}` : '';
                });
            } catch {
                // ⓘ জাল না থাকলে পর্দা চুপ — সেভের সময় সার্ভার নিজেই সব যাচাই করে
            }
        },
        sideWord(side) {
            return side === 'credit' ? this.$root.dataset.crWord : this.$root.dataset.drWord;
        },
    };
}

/* ⓘ "45,000.00" → 45000; খালি বা ভুল লেখা → 0; ঋণাত্মক → ধনাত্মক */
function amountOf(text) {
    const n = Math.abs(parseFloat(String(text ?? '').replace(/,/g, '')) || 0);

    return Math.round(n * 100) / 100;
}

function moneyText(n) {
    return n ? n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
}

export function anchorNav() {
    return {
        items: [],
        active: null,

        /* পাতার অংশগুলো — যাদের নিজের একটা <h2> আছে। */
        collect() {
            const main = document.querySelector('main') || document.body;
            const found = [];

            main.querySelectorAll('section').forEach((section, i) => {
                const heading = section.querySelector('h2');
                if (!heading) return;

                const label = heading.textContent.trim();
                if (label === '') return;

                /* নিজের id না থাকলে একটা বসানো হয়। ক্রমটাও
                   নামের সাথে রাখা হয়, কারণ দুইটা অংশের নাম
                   এক হলে দুইটা এক id পেত আর দ্বিতীয়টায়
                   কোনোদিন যাওয়া যেত না। */
                if (!section.id) section.id = 'sec-' + i;

                found.push({ id: section.id, label });
            });

            this.items = found;
            this.active = found.length ? found[0].id : null;

            if (found.length > 1) this.watch(found);
        },

        /* কোন অংশটা এখন চোখের সামনে। */
        watch(found) {
            if (!('IntersectionObserver' in window)) return;

            const seen = new IntersectionObserver((entries) => {
                entries
                    .filter((e) => e.isIntersecting)
                    .forEach((e) => { this.active = e.target.id; });
            }, { rootMargin: '-20% 0px -70% 0px' });

            found.forEach((f) => {
                const el = document.getElementById(f.id);
                if (el) seen.observe(el);
            });
        },

        go(id) {
            const el = document.getElementById(id);
            if (!el) return;

            /* `scrollIntoView` পটিটার নিচে অংশটাকে লুকিয়ে
               ফেলত — পটিটা sticky, তাই তার উচ্চতাটা বাদ
               দিয়ে নামতে হয়। */
            const bar = document.querySelector('[data-anchor-nav]');
            const gap = (bar ? bar.getBoundingClientRect().height : 0) + 8;

            window.scrollTo({
                top: el.getBoundingClientRect().top + window.scrollY - gap,
                behavior: 'smooth',
            });

            this.active = id;
        },
    };
}

export function recipeForm({ lines = [] } = {}) {
    return {
        lines,

        init() {
            /* প্রতিটা সারির একটা স্থায়ী চাবি — নাহলে একটা
               সারি মুছলে Alpine বাকিগুলো নতুন করে আঁকত আর
               বাছাই করা পণ্যগুলো এক ঘর সরে যেত। */
            this.lines = this.lines.map((l) => ({ ...l, key: this.nextKey() }));

            if (this.lines.length === 0) this.addLine();
        },

        nextKey() {
            this._key = (this._key || 0) + 1;
            return this._key;
        },

        addLine() {
            this.lines.push({ product_id: '', qty: '', waste_pct: '0', key: this.nextKey() });
        },

        /* গুদাম থেকে যতটা বেরোবে — ভাগ, গুণ নয়। */
        gross(line) {
            const qty = parseFloat(line.qty);
            const waste = parseFloat(line.waste_pct);

            if (!isFinite(qty) || qty <= 0) return '—';
            if (!isFinite(waste) || waste <= 0 || waste >= 100) return qty.toFixed(4);

            return (qty / ((100 - waste) / 100)).toFixed(4);
        },
    };
}

/*
 * ⭐ BOM-এর ফর্ম — কাঁচামাল/উপজাতের সারি (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬)।
 * ⓘ অপচয় এখানে গুণ — BomLine::grossQty() যা করে হুবহু তাই: qty × (1 + অপচয়% ÷ 100)। উপজাতে অপচয় খাটে না।
 */
export function bomForm({ lines = [], steps = [] } = {}) {
    return {
        lines,
        steps,

        init() {
            this.lines = this.lines.map((l) => ({ ...l, key: this.nextKey() }));
            this.steps = this.steps.map((s) => ({ ...s, key: this.nextKey() }));

            if (this.lines.length === 0) this.addLine();
        },

        nextKey() {
            this._key = (this._key || 0) + 1;
            return this._key;
        },

        addLine() {
            this.lines.push({
                product_id: '', kind: 'input', qty: '', scrap_percent: '0', substitute_product_id: '', substitute_ratio: '1', key: this.nextKey(),
            });
        },

        removeLine(i) {
            this.lines.splice(i, 1);
        },

        /* ধাপ ৪ — কাজের জায়গার ধাপ */
        addStep() {
            this.steps.push({ work_center_id: '', name: '', minutes: '', setup_minutes: '0', key: this.nextKey() });
        },

        removeStep(i) {
            this.steps.splice(i, 1);
        },

        gross(line) {
            const qty = parseFloat(line.qty);
            const scrap = parseFloat(line.scrap_percent);

            if (!isFinite(qty) || qty <= 0) return '—';
            if (line.kind !== 'input' || !isFinite(scrap) || scrap <= 0) return qty.toFixed(4);

            return (qty * (1 + scrap / 100)).toFixed(4);
        },
    };
}

/*
 * ⭐ নিজে থেকে নতুন — ডেলিভারি ট্র্যাকিং, মালিকের আদেশ, ২ অক্টোবর ২০২৬ ("প্রতি ৩০ সেকেন্ডে")।
 *
 *   <div x-data="liveRefresh({ url: '…', seconds: 30 })" data-live> … </div>
 *
 * ⓘ পুরো পাতা নয়, কেবল এই ঘরটা — একই ঠিকানা আবার এনে তার `[data-live]`-এর ভেতরটা বসায়। তাই খোঁজার ঘরে
 * লেখা থাকে, পপ-আপ খোলাই থাকে। ⚠️ ঠিকানাটা হাতে দেওয়া, `location` নয়: পপ-আপের ভেতরে পাতার ঠিকানা
 * তালিকার, সময়রেখার নয়।
 * ⛔ ট্যাব লুকানো থাকলে বা কেউ এই ঘরের ভেতরে লিখছেন — আনা হয় না; ভুল হলে চুপ, পরের বার আবার।
 */
export function liveRefresh({ url = '', seconds = 30 } = {}) {
    return {
        timer: null,
        init() {
            this.timer = setInterval(() => this.pull(), Math.max(5, seconds) * 1000)
        },
        destroy() {
            clearInterval(this.timer)
        },
        async pull() {
            if (document.hidden || !url) return
            const active = document.activeElement
            if (active && this.$el.contains(active) && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)) return
            try {
                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                if (!response.ok) return
                const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-live]')
                if (fresh) this.$el.innerHTML = fresh.innerHTML
            } catch {
                // সংযোগ নেই — পুরনোটা থাকুক, পরের বার আবার
            }
        },
    }
}

/*
 * ⭐ অনুমোদনের নিয়ম — খোলা নিয়মের কার্ড, "পরখ করুন" আর শর্তের ঘরের তালিকা (অনুমোদন পর্দা ভাগ ৩, দফা ১৭)।
 *
 * ⓘ ঘরের তালিকা আর লেখাগুলো গোড়ার `data-fields` / `data-words`-এ (JSON) — ⛔ CSP-Alpine এক্সপ্রেশনে `JSON`, `Object` চেনে না।
 *
 * ⭐ "এই কাগজ যাবে" — ইঞ্জিনের একই নিয়ম ([[ApprovalFlow::stepsAt()]]): নিয়মের সীমার নিচে হলে নিয়মই ধরে না; নইলে প্রতিটা স্তর থাকে,
 * কেবল যে স্তরের "কত টাকা থেকে" অঙ্কের চেয়ে বড় সেটা বাদ (ধূসর, আর প্রথমটার কারণ লেখা)। কার্ড থেকে পড়া, সংরক্ষণের আগেই।
 */
export function flowRule({ pair = '', shown = 1, more = null } = {}) {
    return {
        pair,
        shown,
        // ⓘ কোন ধাপের "আরও" পট্টি খোলা — একবারে একটা; ভুল ফিরলে সেই ধাপেরটা খোলা আসে
        moreOf: more,
        toggleMore(index) {
            this.moreOf = this.moreOf === index ? null : index
            // ⓘ পট্টিটা নিয়মের বাক্সের নিচে (পরিকল্পনার মতো) — খুললে সেটা চোখের সামনে আনা। ⚠️ `document`, `$root` নয়: বোতামটা কার্ডের
            // নিজের x-data-র ভেতরে, সেখানে `$root` মানে কার্ড, আর পট্টি কার্ডের বাইরে
            if (this.moreOf !== null) {
                this.$nextTick(() => document.querySelector(`[data-step-panel="${index}"]`)?.scrollIntoView({ block: 'center' }))
            }
        },
        tryAmount: '',
        fields: {},
        words: {},
        // ⓘ কার্ডের ঘর Alpine-এর নয় — কিছু লিখলেই এটা বাড়ে, আর "এই কাগজ যাবে" আবার গোনে
        tick: 0,
        touch() {
            this.tick++
        },
        init() {
            this.fields = JSON.parse(this.$root.dataset.fields || '{}')
            this.words = JSON.parse(this.$root.dataset.words || '{}')
        },
        get module() {
            return this.pair.split('|')[0] || ''
        },
        get action() {
            return this.pair.split('|')[1] || ''
        },
        get currentFields() {
            return this.fields[this.pair] || {}
        },
        get hasFields() {
            return Object.keys(this.currentFields).length > 0
        },
        more() {
            this.shown++
        },
        chipClass(step) {
            return step.skipped
                ? 'bg-(--color-surface-hover) text-(--color-ink-muted) line-through'
                : 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)'
        },
        get chain() {
            return this.tick >= 0 ? chainOf(this.$root, this.tryAmount, this.words) : { steps: [], note: '' }
        },
    }
}

/*
 * ⓘ আলাদা ফাংশন, যাতে পরীক্ষা সরাসরি পায় — কার্ডগুলো থেকে স্তর, নাম আর "কত টাকা থেকে", তারপর অঙ্ক ধরে কে থাকে কে বাদ।
 * লুকানো (না-খোলা) কার্ড আর অনুমোদনকারী না বাছা কার্ড গোনা হয় না — সার্ভারও ওগুলো ছেঁকে ফেলে।
 */
export function chainOf(root, tryAmount, words = {}) {
    const amount = parseFloat(String(tryAmount).replace(/,/g, ''))
    if (Number.isNaN(amount)) return { steps: [], note: '' }

    const threshold = parseFloat(root.querySelector('[name="threshold_amount"]')?.value || '')
    if (!Number.isNaN(threshold) && amount < threshold) return { steps: [], note: words.notCaught || '' }

    const levels = {}
    root.querySelectorAll('[data-step-card]').forEach((card) => {
        if (card.style.display === 'none') return
        const who = card.querySelector('[data-step-who]')
        if (!who || who.value === '') return
        const level = parseInt(card.querySelector('[data-step-level]')?.value || '1', 10)
        const name = (card.querySelector('[data-step-name]')?.value || '').trim() || who.selectedOptions[0]?.text.trim() || ''
        const from = parseFloat(card.querySelector('[data-step-from]')?.value || '')
        levels[level] ??= { names: [], from: Number.isNaN(from) || level === 1 ? null : from }
        if (!levels[level].names.includes(name)) levels[level].names.push(name)
    })

    const steps = Object.keys(levels).map(Number).sort((a, b) => a - b).map((level) => ({
        level,
        who: levels[level].names.join(' / '),
        from: levels[level].from,
        skipped: levels[level].from !== null && amount < levels[level].from,
    }))

    const first = steps.find((s) => s.skipped)
    const lakh = (n) => new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 }).format(n)
    const note = first ? (words.skips || '').replace(':amount', lakh(first.from)).replace(':who', first.who) : ''

    return { steps, note }
}
