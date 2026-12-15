/*
 * ⭐ ভুল ঘর ঠিক করলেই তার লাল লেখা সরে যায় — আবার পাঠানোর অপেক্ষা নয়
 *   (মালিক, ১৫ ডিসেম্বর ২০২৬: "একক দেওয়ার পরেও এটা দেখায়")।
 * ⓘ ঘরের নিচের `{id}-error`, লাল দাগ, আর উপরের তালিকায় সেই ঘরের সারি (`data-error-for`); তালিকা খালি হলে পুরো বাক্সটাই লুকায়।
 */
export function initClearFixedError (root = document) {
    const clear = (ev) => {
        const el = ev.target
        if (! (el instanceof HTMLElement) || el.getAttribute('aria-invalid') !== 'true') return
        if ('value' in el && String(el.value).trim() === '') return
        el.removeAttribute('aria-invalid')
        if (el.classList.contains('border-(--color-danger)')) {
            el.classList.replace('border-(--color-danger)', 'border-(--color-border)')
        }
        if (el.id) root.getElementById?.(`${el.id}-error`)?.remove()
        const name = el.getAttribute('name')
        if (! name) return
        const form = el.closest('form') ?? root
        form.querySelectorAll('[data-error-for]').forEach((li) => { if (li.dataset.errorFor === name) li.remove() })
        form.querySelectorAll('[data-error-summary]').forEach((box) => { if (! box.querySelector('[data-error-for]')) box.hidden = true })
    }
    root.addEventListener('change', clear)
    root.addEventListener('input', clear)
}
