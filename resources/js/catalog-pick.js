/*
 * ⭐ ক্যাটালগ — "সব বাছুন", তারপর দু-একটার টিক তুলে বাদ (মালিক, ১৬ ডিসেম্বর ২০২৬)।
 * সব বাছা থাকলে ফর্ম পাঠায় `all=1` + ছাঁকনি + টিক-তোলাগুলো `except[]`; সার্ভার বাকিটা খোঁজে (অন্য পাতার মডেলসহ)।
 */
export function initCatalogPick (root = document) {
    const form = root.querySelector('[data-catalog-pick]')
    if (! form) return
    const all = form.querySelector('[data-catalog-select-all]')
    const flag = form.querySelector('[data-catalog-all-flag]')
    const counter = form.querySelector('[data-catalog-picked-count]')
    const boxes = () => [...form.querySelectorAll('input[name="models[]"]')]
    const total = Number(all?.dataset.total ?? 0)
    const tpl = form.dataset.pickedText ?? ''

    const show = () => {
        if (! counter) return
        const off = boxes().filter((b) => ! b.checked).length
        const n = flag.value === '1' ? Math.max(0, total - off) : boxes().filter((b) => b.checked).length
        counter.textContent = n > 0 ? tpl.replace(':count', String(n)) : ''
    }

    all?.addEventListener('change', () => {
        flag.value = all.checked ? '1' : '0'
        boxes().forEach((b) => { b.checked = all.checked })
        show()
    })
    form.addEventListener('change', (ev) => { if (ev.target.name === 'models[]') show() })
    form.addEventListener('submit', () => {
        form.querySelectorAll('[data-catalog-except]').forEach((e) => e.remove())
        if (flag.value !== '1') return
        boxes().forEach((b) => {
            if (! b.checked) {
                const e = document.createElement('input')
                e.type = 'hidden'; e.name = 'except[]'; e.value = b.value; e.dataset.catalogExcept = ''
                form.append(e)
            }
            b.disabled = true
        })
        // ⓘ ফিরে এলে (bfcache) টিকগুলো আবার চালু
        window.addEventListener('pageshow', () => boxes().forEach((b) => { b.disabled = false }), { once: true })
    })
}
