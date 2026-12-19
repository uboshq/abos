/*
 * ⭐ তালিকা বদলালেই যাওয়া — `select[data-go]` নিজের ফর্ম জমা দেয় (ছাপার নিয়ন্ত্রণের "কার জন্য": কোম্পানি · শাখা; ২০ ডিসেম্বর ২০২৬)।
 * ⓘ Alpine নয়, পাতাজুড়ে একটাই শ্রোতা — CSP-তে কোনো লেখা-কোড নেই; স্ক্রিপ্ট না চললে ফর্মের নিজের "যান" বোতাম (noscript)।
 */

/** এই বদলে ফর্ম জমা হবে কি না — কেবল `data-go` চিহ্নের, ফর্মের ভিতরের, বন্ধ নয় এমন তালিকা */
export function goesOnChange (el) {
    return !! el && el.tagName === 'SELECT' && el.hasAttribute('data-go') && ! el.disabled && !! el.form
}

/** পাতায় একবার বসানো */
export function watchGoSelects (doc = document) {
    doc.addEventListener('change', (event) => {
        const el = event.target
        if (! goesOnChange(el)) return
        if (typeof el.form.requestSubmit === 'function') el.form.requestSubmit()
        else el.form.submit()
    })
}
