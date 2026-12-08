/*
 * `window.fence` — Chrome-এর "Fenced Frame API is deprecated" সতর্কতা থামানো।
 *
 * ── কেন (৮ ডিসেম্বর ২০২৬, Lighthouse CI) ─────────────────────────────────
 * প্রতিটা পাতায় best-practices ০.৮১, একটাই কারণে: `deprecations`।
 * উৎস আমাদের কোড নয় — `@alpinejs/csp` শুরুতে `globalThis`-এর প্রতিটা নাম
 * একবার পড়ে (styleMedia আর sharedStorage বাদে), যাতে এক্সপ্রেশন কোনো
 * বৈশ্বিক বস্তু ফেরত দিতে না পারে। Chrome 158-এ মেপে দেখা: ৯৯০টা নামের মধ্যে
 * কেবল `fence` getter পড়লেই সতর্কতা আসে (Fence, FencedFrameConfig,
 * HTMLFencedFrameElement পড়লে আসে না)। 3.17.6-এও লুপটা একই।
 *
 * ── কী করে ───────────────────────────────────────────────────────────────
 * পাতাটা fenced frame-এর ভিতরে না থাকলে `window.fence`-এর মান এমনিতেই
 * `null`। আমাদের কোনো পাতা fenced frame-এ খোলে না। তাই getter-টাকে সেই
 * একই মান `null` দিয়ে বদলানো হয় — getter **না ডেকে** (descriptor দেখে),
 * কারণ ডাকলেই সতর্কতা আসত।
 * ⛔ এই মডিউল Alpine-এর আগে import হতে হবে (app.js-এর প্রথম লাইন)।
 */
export function quietFence (global = globalThis) {
    const own = Object.getOwnPropertyDescriptor(global, 'fence')

    if (! own || ! own.get || ! own.configurable) {
        return false
    }

    Object.defineProperty(global, 'fence', {
        value: null,
        writable: false,
        enumerable: own.enumerable,
        configurable: true,
    })

    return true
}

quietFence()
