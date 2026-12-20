/*
 * ⭐ বানান ভুলেও কাছাকাছি — "আপনি কি এটা খুঁজছিলেন?" (মালিক, ২১ ডিসেম্বর ২০২৬: "স্পেলিং মিস্টেক হইলেও … কাছাকাছি প্রোডাক্টগুলো
 * … সাজেস্ট করে বাইর করে দেওয়ার কথা")। কাউন্টার আর ক্রয় কাউন্টার দুই জায়গায় একই নিয়ম।
 *
 * ⓘ লেখার প্রতিটা শব্দ নামের সবচেয়ে কাছের শব্দের সাথে মেলানো (Levenshtein, শব্দের দৈর্ঘ্যের অনুপাতে); গড় মিল ০.৬-এর বেশি হলে পরামর্শ।
 *   বাংলা-ইংরেজি দুটোই চলে — অক্ষর ধরে মাপা।
 */

/** দুই লেখার দূরত্ব — কতটা অক্ষর বদলালে এক হয় */
export function distance (a, b) {
    if (a === b) return 0
    if (a.length === 0) return b.length
    if (b.length === 0) return a.length
    let prev = Array.from({ length: b.length + 1 }, (_, i) => i)
    for (let i = 1; i <= a.length; i++) {
        const cur = [i]
        for (let j = 1; j <= b.length; j++) {
            cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1))
        }
        prev = cur
    }

    return prev[b.length]
}

const words = (s) => String(s || '').toLowerCase().split(/[\s\-_/(),.]+/).filter((w) => w.length > 0)

/** একটা নাম লেখার সাথে কতটা মেলে — ০ থেকে ১ */
export function closeness (term, name) {
    const typed = words(term)
    const have = words(name)
    if (typed.length === 0 || have.length === 0) return 0
    let sum = 0
    for (const t of typed) {
        let best = 0
        for (const h of have) {
            // ⓘ শুরুটা মিললে (লেখা অর্ধেক) — পুরো মিল ধরা
            if (h.startsWith(t) && t.length >= 2) { best = 1; break }
            const d = distance(t, h.slice(0, Math.max(t.length, Math.min(h.length, t.length + 2))))
            best = Math.max(best, 1 - d / Math.max(t.length, 1))
        }
        sum += best
    }

    return sum / typed.length
}

/**
 * কাছাকাছি কয়েকটা — সবচেয়ে কাছেরটা আগে।
 *
 * @template T
 * @param {T[]} items
 * @param {string} term
 * @param {(item: T) => string} nameOf
 * @returns {T[]}
 */
export function nearest (items, term, nameOf, n = 5, floor = 0.6) {
    const t = String(term || '').trim()
    if (t.length < 3) return []

    return items
        .map((item) => [item, closeness(t, nameOf(item))])
        .filter(([, score]) => score >= floor)
        .sort((a, b) => b[1] - a[1])
        .slice(0, n)
        .map(([item]) => item)
}
