/*
 * ⭐ পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল না ওঠে (abos-82, ৬ ডিসেম্বর ২০২৬; সমন্বয়কের ok)।
 *
 * app.css-এর `@view-transition { navigation: auto }` প্রতিটা পাতা-বদলে ব্রাউজারকে একটা ফেড
 * বানাতে বলে। নতুন পাতা দেরিতে এলে (ক্যাশ মোছার পরের প্রথম পাতা) Chromium ফেডটা বাদ দেয়,
 * আর তার নিজের `ready` প্রতিশ্রুতি "Transition was skipped" বলে প্রত্যাখ্যাত হয় — কেউ ধরে না,
 * তাই কনসোলে একটা সত্যিকারের ভুল (গেট: "0 console errors")। ফেড বাদ পড়াটা স্বাভাবিক; ভুলটা কেবল
 * না-ধরা প্রত্যাখ্যান। এখানে শুধু সেটা ধরা হয় — আঁকা, ফেড, সময় কিছুই বদলায় না।
 *
 * ⓘ Vite-এর বান্ডলে নয়: ওটা module (defer), আর `pagereveal` প্রথম আঁকার আগেই ঘটে — তখনও
 *   বান্ডল চলেনি। তাই <head>-এ ব্লক করে চলে, fit-1920.js-এর মতো।
 * ⓘ inline নয়: কাউন্টারে শূন্য inline স্ক্রিপ্ট (TheCounterOpensWithoutItsScriptInsideTest)।
 * ⓘ `pageswap` পুরনো পাতার দিক (চলে যাওয়ার সময়), `pagereveal` নতুন পাতার দিক।
 */
(function () {
    function quiet (e) {
        var t = e.viewTransition
        if (! t) return
        var none = function () {}
        if (t.ready) t.ready.catch(none)
        if (t.finished) t.finished.catch(none)
        if (t.updateCallbackDone) t.updateCallbackDone.catch(none)
    }
    window.addEventListener('pagereveal', quiet)
    window.addEventListener('pageswap', quiet)
})()
