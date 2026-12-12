/**
 * ⭐ ক্রেতার ডিসপ্লে — POS কাউন্টার নিজের কার্ট `abos:cart` ঘটনায় জানায় (মালিকের "ওকে", 12 Dec 2026; CO-র fe/retail-shell
 * ডিসপ্লে এই ঘটনা শুনে `pos-display-push` ঠিকানায় পাঠায়)।
 *
 * state = { phase: 'sale'|'paid'|'idle', bill_no, customer:{name,tier},
 *           lines:[{name, detail, colour:{name,swatch}|null, qty, unit_price, discount, amount, fresh}],
 *           totals:{pieces,gross,discount,points,payable}, points:{earn,balance}, qr, paid:{parts:[{label,amount}], change} }
 * ⓘ টাকা দুই ঘরে, সংখ্যা হিসেবে। কেবল দেখানোর — বিলের আসল অঙ্ক সার্ভারে।
 */

const money = (v) => Math.round((Number(v) || 0) * 100) / 100

/** কার্ট থেকে ডিসপ্লের অবস্থা — `c` = pos() কম্পোনেন্ট (lines, lineBase, lineTotal, total, pointsTaka, pointsInfo) */
export function cartState(c, customerName = '') {
    const lines = c.lines.map((l, i) => {
        const gross = money(c.lineBase(l))
        const amount = money(c.lineTotal(l))
        return {
            name: String(l.name || ''),
            detail: String(l.code || ''),
            colour: l.colour && l.colour.name ? { name: String(l.colour.name), swatch: l.colour.swatch || null } : null,
            qty: Number(l.qty) || 0,
            unit_price: money(l.rate),
            discount: money(gross - amount),
            amount,
            fresh: i === c.lines.length - 1,
        }
    })
    const gross = money(lines.reduce((s, l) => s + l.qty * l.unit_price, 0))
    const lineDiscount = money(lines.reduce((s, l) => s + l.discount, 0))
    const info = c.pointsInfo || null

    return {
        phase: lines.length > 0 ? 'sale' : 'idle',
        bill_no: '',
        customer: { name: String(customerName || ''), tier: info && info.tier ? String(info.tier) : '' },
        lines,
        totals: {
            pieces: lines.reduce((s, l) => s + l.qty, 0),
            gross,
            discount: lineDiscount,
            points: money(c.pointsTaka),
            payable: money(c.total),
        },
        points: { earn: info ? Number(info.earn) || 0 : 0, balance: info ? Number(info.points) || 0 : 0 },
        qr: '',
        paid: { parts: [], change: 0 },
    }
}

/** বিক্রি শেষে সার্ভারের পাঠানো তথ্য ([[PosController::checkout()]] → `display_paid`) থেকে "পরিশোধ" অবস্থা */
export function paidState(paid) {
    return {
        phase: 'paid',
        bill_no: String(paid.bill_no || ''),
        customer: { name: String(paid.customer || ''), tier: '' },
        lines: [],
        totals: { pieces: Number(paid.pieces) || 0, gross: money(paid.payable), discount: 0, points: 0, payable: money(paid.payable) },
        points: { earn: Number(paid.earn) || 0, balance: Number(paid.balance) || 0 },
        qr: '',
        paid: {
            parts: (paid.parts || []).map((p) => ({ label: String(p.label || ''), amount: money(p.amount) })),
            change: money(paid.change),
        },
    }
}

/** ঘটনাটা পাঠানো — একই অবস্থা দুবার নয় (প্রতিটা টাইপে ঘটনা না ছোটে) */
export function emitCart(state, win = window, last = { key: '' }) {
    const key = JSON.stringify(state)
    if (key === last.key) {
        return false
    }
    last.key = key
    win.dispatchEvent(new win.CustomEvent('abos:cart', { detail: state }))
    return true
}

/** পাতায় রাখা বিক্রি-শেষের তথ্য (`<script type="application/json" id="pos-display-paid">`) — না থাকলে null */
export function paidOnPage(doc = document) {
    const el = doc.getElementById('pos-display-paid')
    if (!el) {
        return null
    }
    try {
        const data = JSON.parse(el.textContent || 'null')
        return data && typeof data === 'object' ? data : null
    } catch {
        return null
    }
}
