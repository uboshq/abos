/*
 * ⭐ ফেরত দিন — কাউন্টারের বিলের হিসাবের বাক্সে আর বিল শেষের পর্দায় (মালিক, ২০ ডিসেম্বর ২০২৬; Square · Shopify POS · Lightspeed-এর মতো)।
 *
 * ক্রেতা নগদে বেশি দিলে: "নগদ জমা ৳১,০০০", তার নিচে সবচেয়ে বড় লেখায় "ফেরত দিন ৳৩০০"। ভাগে পরিশোধে (কার্ড + নগদ) — নগদের ভাগ
 *   কত লাগত আর নগদে কত দিলেন। ⓘ হিসাব পয়সায় (পূর্ণসংখ্যা) — ভাসমান দশমিকের ০.০১ ভুল নয়।
 * ⓘ সার্ভারের একই নিয়ম ([[PosService::takeChangeFromCash()]]): ফেরত কেবল নগদের ভাগ থেকে; পদ্ধতি ফাঁকা = নগদ (নগদ-ধরন বোতামে নেই)।
 */

const paisa = (v) => Math.round((Number(v) || 0) * 100)

/** নগদের ভাগ কি না — পদ্ধতি ফাঁকা মানে নগদ */
export function isCashPart(part) {
    return String(part?.method_id ?? '') === ''
}

/**
 * নগদ কত লাগত, কত দিলেন, কত ফেরত — টাকায় (দুই ঘর)।
 *
 * @param {{ total: number, paid: string|number, payments: Array<{method_id: string|number, amount: string|number}> }} bill
 * @returns {{ part: number, given: number, change: number, split: boolean }}
 */
export function cashChange({ total, paid, payments = [] }) {
    const total100 = Math.max(0, paisa(total))

    if (!Array.isArray(payments) || payments.length === 0) {
        const given100 = Math.max(0, paisa(paid))

        return { part: total100 / 100, given: given100 / 100, change: Math.max(0, given100 - total100) / 100, split: false }
    }

    const other100 = payments.filter((p) => !isCashPart(p)).reduce((s, p) => s + Math.max(0, paisa(p.amount)), 0)
    const given100 = payments.filter(isCashPart).reduce((s, p) => s + Math.max(0, paisa(p.amount)), 0)
    const part100 = Math.max(0, total100 - other100)

    return { part: part100 / 100, given: given100 / 100, change: Math.max(0, given100 - part100) / 100, split: other100 > 0 }
}

/**
 * ভাগে পরিশোধের নগদ ভাগ — বাকিটা নগদে লাগত `rest`, ক্রেতা দিলেন `handed` (খালি = ঠিক টাকা)। কম দিলে লাগতটাই — কম নয়।
 */
export function cashPartFor(rest, handed) {
    const rest100 = Math.max(0, paisa(rest))
    const handed100 = String(handed ?? '').trim() === '' ? rest100 : Math.max(0, paisa(handed))

    return Math.max(rest100, handed100) / 100
}

/** বিল শেষের পর্দা দেখাবে কি না — ফেরত থাকলে তবেই (নইলে আগের মতো) */
export function doneWithChange(paid) {
    return paid !== null && typeof paid === 'object' && paisa(paid.change) > 0
}
