/*
 * ⭐ সারির ভুল ঠিক সেই ঘরের নিচে (অডিট B-11, ৩০ ডিসেম্বর ২০২৬; Fiori, Dynamics: একই)।
 *
 * ⛔ আগে দশ সারির কাগজে কারণটা কেবল পাতার উপরে — কোন সারি, মানুষ নিজে খুঁজতেন।
 *
 * ⓘ সারিগুলো Alpine আঁকে, তাই সার্ভার কেবল তালিকা দেয় (`data-row-errors`, `RowErrors`), আর এখানে নাম ধরে ঘর খোঁজা হয়।
 * ⛔ ঘরে মানুষের পাঠানো লেখাটাই না থাকলে দাগ বসে না — ফর্মটা সারি ফেরায়নি, আর অন্য সারিকে দোষ দেওয়া চুপ থাকার চেয়ে খারাপ।
 * ⓘ ঘর বদলালে লেখা সরে ([[clear-fixed-error.js]]-ও লাল দাগ তোলে); কোনো সারি মুছলে সব দাগ সরে, কারণ নিচের সারি উপরে ওঠে।
 */
const NOTE = 'data-row-error-note'

const seen = (el) => el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : el.offsetParent !== null

/** `5` আর `5.0000` একই লেখা; বাকিটা হুবহু */
export function sameValue (a, b) {
    const x = String(a ?? '').trim()
    const y = String(b ?? '').trim()

    return x === y || (x !== '' && y !== '' && Number.isFinite(Number(x)) && Number(x) === Number(y))
}

function read (doc) {
    try {
        const list = JSON.parse(doc.querySelector('[data-row-errors]')?.getAttribute('data-row-errors') ?? '[]')

        return Array.isArray(list) ? list : []
    } catch {
        return []
    }
}

function clearOne (el) {
    const note = el.ownerDocument.getElementById(el.dataset.rowError)
    const ids = (el.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && id !== el.dataset.rowError)

    note?.remove()
    el.removeAttribute('aria-invalid')
    if (ids.length) el.setAttribute('aria-describedby', ids.join(' '))
    else el.removeAttribute('aria-describedby')
    delete el.dataset.rowError
}

export function clearRowErrors (root = document) {
    root.querySelectorAll('[data-row-error]').forEach(clearOne)
}

export function showRowErrors (doc = document, visible = seen) {
    const marked = []

    read(doc).forEach(({ name, was, text }, i) => {
        const el = [...doc.getElementsByName(name)].find((one) => one.closest('form') && visible(one))

        // ⓘ ঘরটা নিজেই ভুল দেখালে দুবার নয়
        if (! el || el.getAttribute('aria-invalid') === 'true' || ! sameValue(el.value, was)) return

        const note = doc.createElement('p')
        note.id = `row-error-${i}`
        note.setAttribute(NOTE, '')
        note.className = 'mt-1 text-2xs text-(--color-danger)'
        note.textContent = text

        const cell = el.closest('td')
        if (cell) cell.append(note)
        else el.after(note)

        el.dataset.rowError = note.id
        el.setAttribute('aria-invalid', 'true')
        el.setAttribute('aria-describedby', `${el.getAttribute('aria-describedby') ?? ''} ${note.id}`.trim())
        marked.push(el)
    })

    if (marked.length === 0) return marked

    const fixed = (ev) => { if (ev.target?.dataset?.rowError) clearOne(ev.target) }
    doc.addEventListener('input', fixed)
    doc.addEventListener('change', fixed)

    const Watcher = doc.defaultView?.MutationObserver ?? globalThis.MutationObserver
    new Set(marked.map((el) => el.closest('tr')?.parentElement).filter(Boolean)).forEach((body) => {
        new Watcher((changes) => {
            if (changes.some((c) => [...c.removedNodes].some((n) => n.nodeName === 'TR'))) clearRowErrors(doc)
        }).observe(body, { childList: true })
    })

    return marked
}
