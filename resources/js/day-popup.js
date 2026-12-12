/*
 * ⭐ দিন-বন্ধের পপআপ ([[shell/day-check.blade.php]]) — Esc আর ঢাকা-পড়া ফোকাস।
 *
 * ⓘ আগে পপআপের নিচে ইনলাইন <script> ছিল; কাউন্টারের পাতায় কোনো ইনলাইন স্ক্রিপ্ট চলে না
 *   ([[TheCounterOpensWithoutItsScriptInsideTest]]), তাই যুক্তিটা এখানে — কাজ হুবহু আগের মতো।
 *
 * - Esc → পপআপ সরে যায় (অন্য কেউ Esc আগেই ধরে থাকলে — মেনু বন্ধ ইত্যাদি — `defaultPrevented`, তখন নয়)।
 *   ফোকাস পপআপের ভিতরেই থাকলে পাতার মূল অংশে ফেরে, হারিয়ে যায় না।
 * - কীবোর্ডে Tab করে পপআপের নিচে ঢাকা কোনো লিংক/বোতামে গেলে পপআপ নিজেই সরে যায় — ফোকাস যেখানে গেছে সেখানেই থাকে
 *   (WCAG 2.4.11; demo ৩৭৫px-এ KPI লিংকগুলো পুরো ঢাকা পড়ত, Abos team smoke ১০ ডিসেম্বর ২০২৬)।
 * ⓘ পপআপ না থাকলে কিছুই করে না; স্ক্রিপ্ট না চললে পপআপ আগের মতোই, ফর্মগুলো কাজ করে।
 */

function openPopup(doc) {
    const popup = doc.querySelector('dialog[data-day-popup]')
    return popup && popup.open ? popup : null
}

function dismiss(popup) {
    popup.close()
    popup.hidden = true
}

export function dayPopupKeys(doc = document) {
    doc.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || event.defaultPrevented) return
        const popup = openPopup(doc)
        if (!popup) return
        const inside = popup.contains(doc.activeElement)
        dismiss(popup)
        if (inside) {
            const main = doc.getElementById('main') || doc.body
            if (!main.hasAttribute('tabindex')) main.setAttribute('tabindex', '-1')
            main.focus({ preventScroll: true })
        }
    })

    doc.addEventListener('focusin', (event) => {
        const popup = openPopup(doc)
        if (!popup || popup.contains(event.target)) return
        const card = popup.querySelector(':scope > section')
        if (!card || !event.target.getBoundingClientRect) return
        const a = card.getBoundingClientRect()
        const b = event.target.getBoundingClientRect()
        const overlaps = b.right > a.left && b.left < a.right && b.bottom > a.top && b.top < a.bottom
        if (overlaps) dismiss(popup)
    })
}
