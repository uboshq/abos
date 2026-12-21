/*
 * ⭐ ছাপা এই পাতাতেই — নতুন ট্যাব নয় (মালিক, ২১ ডিসেম্বর ২০২৬: "প্রিন্টে চাপ দেবো, ডাইরেক্ট প্রিন্টারে … আলাদা ট্যাবও ওপেন হওয়ার
 * দরকার নেই")। ছাপার পাতা আড়ালের একটা ফ্রেমে খোলে, আর ছাপার ডায়ালগ সাথে সাথে আসে; ছাপা বা বাতিল — বন্ধ করার কিছু থাকে না।
 *
 * ── কোথায় ───────────────────────────────────────────────────────────
 * ① কাউন্টার ফিরে এলে ছাপার ঠিকানা (`[data-print-tab-url]`, [[x-ui.print-ready]]) — আগে নতুন ট্যাবে যেত ([[print-tab.js]])।
 * ② নতুন ট্যাবে খোলা যেকোনো ছাপার লিংক (`target="_blank"` আর ঠিকানায় `/print`, বা `data-print*`/`data-*-print` চিহ্ন)।
 *
 * ⓘ ছাপার পাতা নিজে ছাপে ([[actions.js]] `data-print-on-load`) — তাহলে ফ্রেম দ্বিতীয়বার ডাকে না; PDF হলে ফ্রেমই ডাকে।
 * ⛔ ফ্রেমে না চললে (ভিন্ন ঠিকানা, ব্রাউজার আটকাল) আগের মতো নতুন ট্যাব — ছাপা কোনোভাবেই আটকে থাকে না।
 * ⓘ পুরোপুরি এক চাপে (ডায়ালগ ছাড়া) ছাপতে কাউন্টারের Chrome `--kiosk-printing` দিয়ে চালু করতে হয় — ওটা ব্রাউজারের নিয়ম।
 */

import { formUrl } from './list-swap.js'

const FRAME = 'iframe[data-print-frame]'

/** এই লিংকটা কি ছাপার — নতুন ট্যাবে খোলে, আর ঠিকানা বা চিহ্ন বলে ছাপা */
export function isPrintLink (a) {
    if (!a || !a.getAttribute || (a.getAttribute('target') || '') !== '_blank' || a.hasAttribute('download')) return false
    if (a.hasAttribute('data-no-print-frame')) return false
    if ([...a.attributes].some((at) => at.name === 'data-print' || at.name === 'data-print-view' || (at.name.startsWith('data-') && at.name.endsWith('-print')))) return true

    try {
        const url = new URL(a.getAttribute('href') || '', a.ownerDocument.defaultView.location.href)
        if (url.origin !== a.ownerDocument.defaultView.location.origin) return false

        return /\/print(\/|$)/.test(url.pathname)
    } catch {
        return false
    }
}

/**
 * ছাপার পাতা আড়ালের ফ্রেমে — ফেরত দেয় ফ্রেমটা।
 *
 * ⛔ মালিক, ২১ ডিসেম্বর ২০২৬ রাত: "বিল করার পরে প্রিন্ট অটো আসার কথা, আসছে না"। ঠিকানাটা সরাসরি ফ্রেমে দিলে Chrome-এর PDF
 *   দেখার যন্ত্র ফ্রেমের `load`-এর পরে নিজে তৈরি হয় — তখনই print() ডাকলে ছাপা আসে না বা খালি পাতা। ⭐ এখন: আগে PDF-টা নিজে আনা
 *   (blob), ফ্রেমে blob, লোড হলে একটু থেমে ছাপা — print-js-এর পরখ করা পথ। ⛔ কোথাও ভুল হলে (নেট, লগইন ফুরানো, ব্রাউজার আটকাল)
 *   নতুন ট্যাবে খোলে — বিল ছাপা কখনো আটকে থাকে না।
 */
export function printInFrame (url, doc = document) {
    const win = doc.defaultView
    doc.querySelector(FRAME)?.remove()

    const frame = doc.createElement('iframe')
    frame.setAttribute('data-print-frame', '')
    frame.setAttribute('data-print-src', url)
    frame.setAttribute('aria-hidden', 'true')
    frame.tabIndex = -1
    Object.assign(frame.style, { position: 'fixed', right: '0', bottom: '0', width: '1px', height: '1px', border: '0', opacity: '0', pointerEvents: 'none' })
    doc.body.appendChild(frame)

    const fallback = () => {
        try {
            win.open(url, '_blank')
        } catch {
            // ⓘ কিছুই করার নেই — লিংক পাতায় থাকে
        }
    }

    const printNow = () => {
        let inner = null
        try {
            inner = frame.contentDocument
        } catch {
            inner = null
        }
        // ⓘ পাতা নিজেই ছাপে — দ্বিতীয়বার নয়
        if (inner && inner.querySelector && inner.querySelector('[data-print-on-load]')) return
        try {
            frame.contentWindow.focus()
            frame.contentWindow.print()
        } catch {
            fallback()
        }
    }

    const load = (src, isPdf) => {
        frame.addEventListener('load', () => {
            // ⓘ PDF দেখার যন্ত্র লোডের পরে তৈরি হয় — একটু অপেক্ষা
            win.setTimeout(printNow, isPdf ? 700 : 50)
        }, { once: true })
        frame.src = src
    }

    if (typeof win.fetch !== 'function' || typeof win.URL?.createObjectURL !== 'function') {
        load(url, false)

        return frame
    }

    win.fetch(url, { credentials: 'same-origin' }).then(async (res) => {
        const type = (res.headers.get('content-type') || '').toLowerCase()
        if (!res.ok || res.redirected) throw new Error('not printable')
        if (type.includes('pdf')) {
            const blob = await res.blob()
            load(win.URL.createObjectURL(blob), true)
        } else {
            load(url, false)
        }
    }).catch(() => {
        frame.remove()
        fallback()
    })

    return frame
}

/** ① কাউন্টার ফিরে এলে — ছাপার ঠিকানা থাকলে এই পাতাতেই ছাপা */
export function handPrintToFrame (root = document) {
    const mark = root.querySelector('[data-print-tab-url]')
    const url = mark?.getAttribute('data-print-tab-url') ?? ''
    if (url === '') return null

    mark.setAttribute('data-print-opened', '1')

    return printInFrame(url, root.ownerDocument ?? root)
}

/** ② ছাপার লিংক — নতুন ট্যাবের বদলে এই পাতাতেই */
export function listenForPrintLinks (root = document) {
    root.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
        const a = event.target?.closest?.('a[href]')
        if (!isPrintLink(a)) return

        event.preventDefault()
        printInFrame(a.href, a.ownerDocument)
    })
}

/** এই জমাটা কি ছাপা — নতুন ট্যাবের GET ফর্ম, ঠিকানায় `/print`; PDF নামানো নয় */
export function isPrintSubmit (form, submitter = null) {
    if (!form || (form.getAttribute('target') || '') !== '_blank') return false
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.hasAttribute('data-no-print-frame')) return false
    const words = `${submitter?.getAttribute?.('name') || ''} ${submitter?.getAttribute?.('value') || ''} ${submitter?.textContent || ''}`.toLowerCase()
    if (/download|pdf|excel|csv/.test(words)) return false

    try {
        const url = new URL(form.getAttribute('action') || '', form.ownerDocument.defaultView.location.href)

        return url.origin === form.ownerDocument.defaultView.location.origin && /\/print(\/|$)/.test(url.pathname)
    } catch {
        return false
    }
}

/** ③ ছাপার মেনু (A4 · A5 · ৮০mm …) — নতুন ট্যাবের ফর্ম, এখন এই পাতাতেই */
export function listenForPrintForms (root = document) {
    root.addEventListener('submit', (event) => {
        const form = event.target
        if (event.defaultPrevented || !isPrintSubmit(form, event.submitter ?? null)) return

        event.preventDefault()
        printInFrame(formUrl(form, event.submitter ?? null), form.ownerDocument)
    })
}
