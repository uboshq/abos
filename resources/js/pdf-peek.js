/**
 * ⭐ ছাপার নিয়ন্ত্রণ — নমুনা কার্ডে ছুঁলে আসল PDF বড় পপআপে ([[print-control/edit.blade.php]])।
 *
 * ⛔ আগে পপআপের `<iframe x-bind:src>` — Alpine-এর CSP সংস্করণ iframe-এ কোনো expression চালায় না ("Evaluating
 *    expressions on an iframe is prohibited in the CSP build"), তাই পাতা ভুল ছুড়ত আর পপআপ খালি খুলত (ERP অডিট ৭ ডিসেম্বর ২০২৬)।
 *    ⛔ `<object>`-ও চলে না: পাতার CSP `object-src 'none'`।
 * ⭐ এখন: পপআপ দেখানো/লুকানো Alpine-এ (`src`, যেমন ছিল); iframe-এ ঠিকানা বসায় এই সাধারণ স্ক্রিপ্ট — বান্ডলের কোড, CSP-র
 *    expression-নিয়মের বাইরে। কার্ড `data-open-pdf="<url>"`, ফ্রেম `data-pdf-frame`।
 * ⓘ নথিতে একবার শোনা — কার্ড পরে আঁকা হলেও ধরে।
 */
let installed = false

export function pdfPeek(doc = document) {
    if (installed) {
        return
    }
    installed = true

    doc.addEventListener('click', (event) => {
        const card = event.target instanceof Element ? event.target.closest('[data-open-pdf]') : null
        const url = card?.getAttribute('data-open-pdf')
        if (! url) {
            return
        }
        const frame = doc.querySelector('[data-pdf-frame]')
        if (frame && frame.getAttribute('src') !== url) {
            frame.setAttribute('src', url)
        }
    })
}
