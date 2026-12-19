/*
 * ক্রয়ের কাগজে বিক্রয়মূল্য — দাম, markup, margin আর ক্রয়দর।
 *
 * ── কেন এটা আলাদা ফাইলে, Blade-এর ভেতরে নয় ─────────────────────────
 * এই অঙ্কটা একটা গোটা ডিপোর প্রতিটা পণ্যের বিক্রয়মূল্য ঠিক করে। ভুল
 * হলে ত্রুটিবার্তা আসে না — শুধু সারা বছর একটু একটু করে কম দামে বিক্রি
 * হয়, আর বছরশেষে কেউ ধরতে পারে না কেন কম পড়ল।
 *
 * Blade-এর ভেতরে লেখা থাকলে এটার কোনো পরীক্ষা লেখা যেত না। এখানে
 * বিশুদ্ধ ফাংশন, তাই `npm test` ধরতে পারে।
 *
 * ── markup আর margin এক জিনিস নয় ────────────────────────────────────
 * markup মাপা হয় খরচের ওপর, margin দামের ওপর:
 *
 *     ১০০-তে কিনে ১৫০-তে বেচা  →  ৫০% markup,  ৩৩.৩৩% margin
 *
 * যে ডিপো "৪০%" বলতে margin বোঝে আর পায় markup, সে প্রতিটা লাইনেই কম
 * দামে বেচে। তাই দুইটা ঘরই থাকে, দুইটাই জ্যান্ত।
 */

/** টাকা — দুই দশমিক, পয়সার নিচে কিছু নেই। */
const round = (n) => Math.round(n * 100) / 100

/**
 * শতাংশ — চার দশমিক, আর সেটা সাজসজ্জা নয়।
 *
 * ── ⛔ দুই দশমিকে কী ভাঙত, ৬ সেপ্টেম্বর ২০২৬ ────────────────────────
 * মালিক পর্দার একটা হিসাব দেখিয়ে যাচাই করতে বলেছিলেন — ৮৯৭ টাকায় কিনে
 * ৯,০০০-এ বেচা, markup ৯০৩.৩৪%, margin ৯০.০৩%। ⓘ দুইটাই নির্ভুল।
 *
 * ⚠️ কিন্তু ঐ **দেখানো margin-টাই নোঙর হয়ে বসে থাকে**, আর পরে ক্রয়দর
 * বদলালে দাম ওটার উপরেই নতুন করে বসে। মাপা:
 *
 *     margin ৯০.০৩ (গোল করা) · ক্রয়দর ৮৯৭ → ৯০০ হলে   দাম ৯,০২৭.০৮
 *     আসল margin ৯০.০৩৩৩ ধরলে                          দাম ৯,০৩০.০৭
 *                                                       ফারাক ৩ টাকা
 *
 * ⛔ আর উঁচু margin-এ ফারাকটা লাফিয়ে বাড়ে: ৯৯%-এ ৮৯,৭০০ বনাম ৯০,০০০ —
 * **৩০০ টাকা**। ⓘ কারণ সূত্রটা `দাম = খরচ ÷ (1 − margin/100)`, আর হর
 * শূন্যের কাছে গেলে ছোট গোলমাল বিশাল হয়ে ওঠে।
 *
 * ⚠️ এই ফাইলের মাথায় লেখা আশঙ্কাটাই এটা: কোনো ত্রুটিবার্তা আসত না,
 * শুধু দামটা একটু কম বসত — বারবার, নীরবে।
 *
 * ⓘ চার দশমিকই যথেষ্ট: ৯৯% margin-এ ০.০০০১% মানে ৯০,০০০ টাকায় ৯ পয়সা।
 */
const pct = (n) => Math.round(n * 10000) / 10000

/**
 * শতাংশ পর্দায় — পিছনের অপ্রয়োজনীয় শূন্যগুলো ছাঁটা।
 *
 * ⓘ `50.0000` পড়তে বাধা দেয়, `50` দেয় না; আর যেখানে দশমিক সত্যিই
 * দরকার সেখানে সেটা থেকে যায় (`33.3333`)। ⚠️ মানটা ছাঁটাই হয় না,
 * কেবল লেখাটা — `parseFloat` দুইটাকেই একই সংখ্যা পড়ে।
 */
const pctText = (n) => String(pct(n))

const num = (v) => {
    const n = parseFloat(v)

    return Number.isFinite(n) ? n : null
}

/**
 * এক সারির দাম নতুন করে বসানো।
 *
 * @param {{rate: *, sales_price: *, markup: *, margin: *, anchor: string}} row
 * @param {'rate'|'sales_price'|'markup'|'margin'} edited  যে ঘরে এইমাত্র লেখা হল
 * @returns {object} কেবল যেসব ঘর বদলাবে — edited ঘরটা কখনো এতে থাকে না
 *
 * ── কোনটা স্থির থাকে ────────────────────────────────────────────────
 * শেষে কোন ঘরে লেখা হয়েছিল, সেটাই নোঙর (anchor):
 *
 *   markup / margin লেখা  → একটা **নীতি** বলা হয়েছে ("আমি এটা চল্লিশ
 *                            শতাংশে বেচি")। দর বদলালে দাম নতুন করে বসে।
 *   দাম লেখা              → একটা **দাম** বলা হয়েছে, সচরাচর প্যাকেটে ছাপা
 *                            বা ডিলারের সাথে ঠিক করা। দর বদলালেও দামটা
 *                            টেকে, বদলায় markup ও margin।
 *
 * ── আর কিছু না ছোঁয়া পর্যন্ত কিছুই বসে না ───────────────────────────
 * নোঙর খালি থাকলে ফাংশনটা কিছুই ফেরত দেয় না। নইলে কেউ শুধু ক্রয়দরটা
 * লিখলেই একটা বিক্রয়মূল্য ভেসে উঠত যেটা কেউ বেছে নেয়নি — আর সেটাই
 * সেভ হয়ে যেত।
 */
export function reprice(row, edited) {
    const anchor = edited === 'rate' ? row.anchor : edited
    const patch = edited === 'rate' ? {} : { anchor }

    if (! anchor) {
        return patch
    }

    const cost = num(row.rate)

    if (anchor === 'markup' || anchor === 'margin') {
        const pct = num(anchor === 'markup' ? row.markup : row.margin)

        // খরচ শূন্য হলে markup অসীম, আর ১০০% margin মানে খরচ শূন্য —
        // দুইটাই এমন সমীকরণ যার কোনো সমাধান নেই
        if (cost === null || cost <= 0 || pct === null) {
            return patch
        }

        if (anchor === 'margin' && pct >= 100) {
            return patch
        }

        const price = anchor === 'markup'
            ? cost * (1 + pct / 100)
            : cost / (1 - pct / 100)

        if (price <= 0) {
            return patch
        }

        patch.sales_price = round(price).toFixed(2)

        if (edited !== 'markup') patch.markup = pctText(((price - cost) / cost) * 100)
        if (edited !== 'margin') patch.margin = pctText(((price - cost) / price) * 100)

        return patch
    }

    // নোঙর দাম — মানুষের বলা দামটাই টেকে, বাকি দুইটা তার চারপাশে বসে
    const price = num(row.sales_price)

    if (price === null || price <= 0 || cost === null || cost <= 0) {
        return patch
    }

    if (edited !== 'markup') patch.markup = pctText(((price - cost) / cost) * 100)
    if (edited !== 'margin') patch.margin = pctText(((price - cost) / price) * 100)

    return patch
}

/*
 * ⭐ The wholesale price, the same maths (owner, 20 Dec 2026): a purchase row also names a wholesale price with its own
 *   markup and margin. The row keeps them in `wholesale_price`, `wmarkup`, `wmargin` and its own anchor `wanchor` - the
 *   sale price's anchor is never touched. `edited` is 'rate', 'wholesale_price', 'wmarkup' or 'wmargin'.
 */
const WHOLESALE = { rate: 'rate', wholesale_price: 'sales_price', wmarkup: 'markup', wmargin: 'margin' }

export function wreprice(row, edited) {
    const patch = reprice({ rate: row.rate, sales_price: row.wholesale_price, markup: row.wmarkup, margin: row.wmargin, anchor: row.wanchor },
        WHOLESALE[edited] || edited)
    const out = {}

    if ('anchor' in patch) out.wanchor = patch.anchor === 'sales_price' ? 'wholesale_price' : patch.anchor
    if ('sales_price' in patch) out.wholesale_price = patch.sales_price
    if ('markup' in patch) out.wmarkup = patch.markup
    if ('margin' in patch) out.wmargin = patch.margin

    return out
}
