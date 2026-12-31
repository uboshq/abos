/*
 * ⭐ কাউন্টারের কোড কেবল কাউন্টারের পাতায় — D-01, ৩০ ডিসেম্বর ২০২৬।
 *
 * ⛔ আগে POS, সরাসরি বিক্রয় আর ক্রয়ের প্রায় পাঁচ লাখ অক্ষর `app.js`-এর ভিতরে ছিল, তাই ছুটির তালিকা খুলতেও ফোন পুরোটা নামাত।
 * ⓘ পাতা চায় `<x-page-js name="counter" />` দিয়ে; খোলস এটা `app.js`-এর **আগে** বসায়। মডিউল স্ক্রিপ্ট লেখার ক্রমেই চলে, তাই
 *   `Alpine.start()`-এর সময় নামগুলো বসে গেছে ([[layouts/app]], [[EveryCounterPageBringsItsCodeTest]])।
 * ⛔ এখানে Alpine আনা নয় — দ্বিতীয় Alpine মানে দুই জায়গায় চলা; `app.js`-এর একটাই (`window.Alpine`)।
 */
import directSale from './counter/direct-sale.js'
import directPurchase from './counter/direct-purchase.js'
import purchaseCounter from './counter/purchase-counter.js'
import openingCart from './counter/opening-cart.js'
import priceChange from './counter/price-change.js'
import counterLock from './counter/lock.js'
import siEntry from './sales-intel/entry.js'
import { pos } from './pos.js'

export const COUNTER_PARTS = { directSale, directPurchase, purchaseCounter, openingCart, priceChange, counterLock, siEntry, pos }

document.addEventListener('alpine:init', () => {
    for (const [name, part] of Object.entries(COUNTER_PARTS)) window.Alpine.data(name, part)
})
