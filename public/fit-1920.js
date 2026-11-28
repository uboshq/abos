/*
 * ⭐ ১৯২০-এর এক মাপ (মালিক, ২৮ নভেম্বর ২০২৬: "একটা মাপে রাখবা স্ক্রিনটা")।
 * পাতা সবসময় ১৯২০×১০০০-এ সাজানো; জানালার মাপে পুরোটা একসাথে বড়-ছোট (zoom)। ১২৮০-এর নিচে আগের মতো ফোনের নকশা।
 * ⓘ Vite-এর বান্ডলে নয়: ওটা module (defer) — এটা <head>-এ ব্লক করে চলে, যাতে প্রথম আঁকাতেই ঠিক মাপ।
 * ⓘ পাতার ভেতরে inline নয়: কাউন্টারে শূন্য inline স্ক্রিপ্ট (TheCounterOpensWithoutItsScriptInsideTest)।
 */
(function () {
    var r = document.documentElement
    if (! r.hasAttribute('data-fit-1920')) return
    function fit () {
        var w = window.innerWidth
        if (w < 1280) {
            r.style.zoom = ''
            r.style.removeProperty('--fit-vh')
            r.style.removeProperty('--fit-vw')
            r.removeAttribute('data-fit-on')
            return
        }
        var z = Math.min(w / 1920, window.innerHeight / 1000)
        r.style.zoom = String(z)
        r.style.setProperty('--fit-vh', (window.innerHeight / z / 100) + 'px')
        r.style.setProperty('--fit-vw', (w / z / 100) + 'px')
        r.setAttribute('data-fit-on', '')
    }
    fit()
    window.addEventListener('resize', fit)
})()
