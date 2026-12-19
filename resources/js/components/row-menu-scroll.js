/**
 * ⓘ খোলা মেনু বন্ধ হবে কি না একটা scroll ইভেন্টে — পাতা সত্যিই সরলে বা মেনুর বাইরের কোনো ঘর স্ক্রল হলে হ্যাঁ; মেনুর নিজের ভিতরের
 *   স্ক্রলে না; আর পাতার (document) ইভেন্টে জায়গা না বদলালে না — ফোনে মেনু দেখা দেওয়ার মুহূর্তেই একটা নড়াচড়াহীন scroll ইভেন্ট আসে,
 *   আর তাতে মেনু খুলেই বন্ধ হয়ে যেত (মালিক, MRG, ২০ ডিসেম্বর ২০২৬: ৩৯০×৮৪৪-এ ⋮ চাপলে কিছুই খুলত না — সব তালিকায়)।
 */
export function closesOnScroll ({ target, inMenu, openedAt, now }) {
    if (inMenu) return false
    if (target === 'page') return Math.abs(now - openedAt) > 2

    return true
}
