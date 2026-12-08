/*
 * ⭐ পপআপ খোলা-বন্ধ — সার্ভারের পাতায় সাধারণ <dialog> (প্রথম: সেলস ইন্টেলিজেন্সের "নতুন পণ্য", নমুনা v7, ৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `[data-opens="<id>"]` চাপলে সেই dialog showModal() — ফোকাস ভেতরে আটকায়, Esc-এ বন্ধ, পেছনের পাতা inert (ব্রাউজারের নিজের)।
 * ⓘ `[data-closes]` চাপলে নিজের dialog বন্ধ। `dialog[data-open-now]` পাতা খুলতেই খোলে — সার্ভার ভুল ফেরালে লেখা ঘরসহ।
 * ⛔ CSP: inline স্ক্রিপ্ট নয়; একটা handler-এ একটাই কাজ।
 */
export function wireDialogs(root = document) {
    root.addEventListener('click', (event) => {
        const opener = event.target.closest?.('[data-opens]')
        if (opener) {
            const dialog = root.getElementById?.(opener.dataset.opens) ?? document.getElementById(opener.dataset.opens)
            if (dialog && typeof dialog.showModal === 'function' && ! dialog.open) {
                event.preventDefault()
                dialog.showModal()
            }

            return
        }

        const closer = event.target.closest?.('[data-closes]')
        const dialog = closer?.closest('dialog')
        if (dialog) {
            event.preventDefault()
            dialog.close()
        }
    })

    root.querySelectorAll('dialog[data-open-now]').forEach((dialog) => {
        if (typeof dialog.showModal === 'function' && ! dialog.open) {
            dialog.showModal()
        }
    })
}
