/*
 * ⭐ নতুন কিছু বানানোর পাতা খুললে কার্সর প্রথম ঘরে (অডিট B-12, ৩০ ডিসেম্বর ২০২৬; Fiori, Dynamics: একই)।
 *
 * ⛔ আগে প্রতিবার মাউসে প্রথম ঘরটা চাপতে হত, তবেই লেখা শুরু।
 *
 * ⓘ বসে না: ফোন বা ট্যাবলেটে (কিবোর্ড উঠে পর্দার অর্ধেক ঢাকে), পাতা নিজে কোথাও কার্সর বসিয়ে থাকলে, ভুলসহ ফেরা পাতায়
 *   (আগে ভুলের কারণটা পড়া), কাউন্টারে (নিজের নিয়ম আছে), আর `data-no-first-field` দেওয়া ফর্মে।
 * ⓘ তালিকার ঘর (`select`) শুধু বাছা হয়, খোলে না; তারিখের ঘর বাদ — ওটা প্রায় সবসময় আজকের তারিখে ভরা।
 */
const SKIP_TYPES = new Set(['hidden', 'submit', 'button', 'reset', 'image', 'file', 'checkbox', 'radio', 'date', 'range', 'color'])

const seen = (el) => el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : el.offsetParent !== null

/** খোঁজা যায় এমন পক্ষের বোতাম ([[party-search.js]]) — ওটাও একটা ঘর, তাই ডিঙিয়ে পরেরটায় যাওয়া নয় */
const PARTY = 'button[x-ref="trigger"]'

/** ফর্মের প্রথম লেখার ঘর — চালু, দেখা যায়, খালি; না থাকলে নাল */
export function firstField (form, visible = seen) {
    return [...form.elements].find((el) => (el.matches(PARTY) && ! el.disabled && visible(el)) || (['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)
        && ! SKIP_TYPES.has(String(el.type || '').toLowerCase())
        && ! el.disabled && ! el.readOnly && el.tabIndex >= 0
        && ! el.closest('[x-data^="abosDate"], [data-abos-date], dialog, [data-filter-panel]')
        && String(el.value ?? '').trim() === ''
        && visible(el))) ?? null
}

/** পাতাটা কি নতুন কিছু বানানোর — ঠিকানার শেষে `/create` */
export function isNewPage (path) {
    return /\/create\/?$/.test(path)
}

export function focusFirstField (doc = document, win = window, visible = seen) {
    if (! isNewPage(win.location.pathname) || ! win.matchMedia?.('(hover: hover) and (pointer: fine)')?.matches) {
        return null
    }

    const main = doc.querySelector('main')
    if (! main || (doc.activeElement && doc.activeElement !== doc.body)
        || main.closest('[data-counter-wrap]') || main.querySelector('[autofocus], [aria-invalid="true"], [role="alert"], [data-counter-wrap]')) {
        return null
    }

    const form = [...main.querySelectorAll('form')].find((f) => String(f.getAttribute('method') || 'get').toLowerCase() === 'post'
        && ! f.matches('[data-no-first-field]') && firstField(f, visible) !== null)
    const field = form ? firstField(form, visible) : null

    field?.focus({ preventScroll: true })

    return field
}
