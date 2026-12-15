/*
 * ⭐ `data-submit-on-change` — টিক দিলেই ফর্ম পাঠায় (ক্যাটালগের ক্যাটাগরি; মালিক, ১৬ ডিসেম্বর ২০২৬: "কিছু চেঞ্জ হচ্ছে না")।
 * ⓘ `form="…"` দেওয়া ঘরেও `el.form` ঠিক ফর্মটাই দেয়।
 */
export function initSubmitOnChange (root = document) {
    root.addEventListener('change', (ev) => {
        const el = ev.target
        if (el instanceof HTMLElement && el.matches('[data-submit-on-change]') && el.form) el.form.requestSubmit()
    })
}
