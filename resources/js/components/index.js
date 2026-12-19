import * as shell from './shell.js'
import * as money from './money.js'
import * as forms from './forms.js'
import * as screens from './screens.js'
import * as pos from '../pos.js'
import * as documents from './documents.js'
import { registerMoneyDisplay } from '../money-display.js'
import { registerMoneyKeys } from '../money-keys.js'
import * as collection from './collection.js'
import { railFit } from '../rail-fit.js'
// ⓘ কোপাইলটের দ্রুত জিজ্ঞাসা — কেবল কম্পোনেন্টটা; pairsOf/sayOf সাহায্যকারী, x-data নয়
import { copilotQuick } from './copilot.js'
// ⭐ the full-screen Copilot page — only the component; shape/plainOf/pairUp are helpers, not x-data
import { copilotPage } from './copilot-page.js'
// ⭐ "ABOS" রূপের মডিউল-তালিকা — কেবল কম্পোনেন্টটা ([[chrome/rose.blade.php]])
import { modulePicker } from '../module-picker.js'
// ⭐ নোট আর স্টক ছাড়া ভাউচারের সারির ছক — কেবল কম্পোনেন্টটা; money/figures/plain সাহায্যকারী, x-data নয় (নকশা v5)
import { tradeLines } from './trade-lines.js'
// ⓘ দিনের হাজিরার খাতা — খোঁজা আর বিভাগ পাতার ভিতরেই, না-সংরক্ষিত লেখা হারায় না
import { daySheet } from './day-sheet.js'
// ⭐ সার্ভিস S6 — সাইটে গ্রাহকের সই আর ফোনের অবস্থান
import { signaturePad, sharePlace } from './signature-pad.js'
// ⭐ বিউটি — প্যাকেজ আর সদস্যপদের সারি (যত খুশি সারি)
import { planLines } from './plan-lines.js'

/*
 * প্রতিটা নামওয়ালা কম্পোনেন্ট এক জায়গায় নিবন্ধিত — ব্লেড কেবল নামটা ডাকে।
 *
 * ⓘ ফাইলের প্রতিটা রপ্তানি করা ফাংশন তার নিজের নামেই নিবন্ধিত হয়
 * (`commandCenter` → `x-data="commandCenter(…)"`)। ⚠️ তাই সহায়ক ফাংশন
 * (যেমন `countNotes`) রপ্তানি করলেও ক্ষতি নেই — কেউ ডাকে না, আর পরীক্ষা
 * ওটাকে সরাসরি পায়।
 */
// ⓘ rail-fit.js-এর সাহায্যকারীগুলো (hideOrder, fitRail…) x-data নয় — তাই কেবল কম্পোনেন্টটা
const modules = [shell, money, forms, screens, pos, documents, collection, { railFit }, { copilotQuick }, { copilotPage }, { modulePicker }, { tradeLines }, { daySheet }, { signaturePad, sharePlace }, { planLines }]

/*
 * ব্রাউজারের কয়েকটা ফাংশন, পর্দা থেকে ডাকার মতো করে।
 *
 * ⛔ CSP-Alpine কম্পোনেন্টের বাইরের কোনো নাম দেখে না — `String(x)`,
 * `Number(x)`, `Math.abs(x)` সবই "Undefined variable"। আর বৈশ্বিক
 * ফাংশনটা সরাসরি ফেরত দিলেও চলে না: ও মানটাকেই চেনে আর আটকায়
 * ("Accessing global variables is prohibited")।
 *
 * ⓘ তাই প্রতিটা একটা নতুন মোড়ক — `$str(row.id)`, `$abs(gap)`। নাম ছোট,
 * কারণ এগুলো পর্দার এক্সপ্রেশনের ভিতরে বসে।
 */
export const magics = {
    str: (v) => String(v),
    num: (v) => Number(v),
    abs: (v) => Math.abs(v),
    round: (v) => Math.round(v),
    max: (...v) => Math.max(...v),
    min: (...v) => Math.min(...v),
    fixed: (v, digits = 2) => Number(v).toFixed(digits),
    reload: () => window.location.reload(),
}

/*
 * কীবোর্ডের শর্টকাট আর ফোকাস — `$refs.paid?.focus()` লেখার বদলে।
 *
 * ⓘ `?.` CSP-Alpine পড়ে না, আর `$nextTick(() => …)`-ও না। ⚠️ তাই তিনটা
 * মোড়ক, আর তিনটাই চুপচাপ কিছু না করে যদি ঘরটা পর্দায় না থাকে — ঠিক
 * যেমন `?.` করত:
 *
 *   $focus($refs.paid)        এখনই ফোকাস
 *   $focus('[name=customer]') নির্বাচক দিয়েও
 *   $press($refs.hold)        বোতামটা চাপা
 *   $focusSoon()              এই ঘরটা, পরের টিকে (x-effect/x-init থেকে)
 *   $focusSoon('search')      এই কম্পোনেন্টের `x-ref="search"`, পরের টিকে
 */
const find = (target) => typeof target === 'string' ? document.querySelector(target) : target

export function registerComponents (Alpine) {
    for (const [name, fn] of Object.entries(magics)) {
        Alpine.magic(name, () => fn)
    }

    Alpine.magic('focus', () => (target) => find(target)?.focus())
    Alpine.magic('press', () => (target) => find(target)?.click())
    Alpine.magic('focusSoon', (el) => (ref) => Alpine.nextTick(() => {
        const node = ref === undefined ? el : Alpine.$data(el).$refs?.[ref]

        node?.focus()
    }))

    // ⭐ টাকার ঘর — দেখায় লাখ-কমায়, পাঠায় কাঁচা অঙ্ক ([[registerMoneyDisplay]], x-ui.field type="money")
    registerMoneyDisplay(Alpine)
    // ⭐ টাকার পর্দায় Enter কিছু পাঠায় না, Ctrl+Enter মূল বোতাম ([[registerMoneyKeys]], ফর্মে x-money-keys)
    registerMoneyKeys(Alpine)

    for (const module of modules) {
        for (const [name, factory] of Object.entries(module)) {
            if (typeof factory === 'function') {
                Alpine.data(name, factory)
            }
        }
    }
}
