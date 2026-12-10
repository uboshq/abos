/*
 * ⭐ কাউন্টার খোলা — নোট ধরে গোনার যোগফল হাতে-হাতে (মালিকের ok করা নমুনার পর্দা ১, ৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কেবল গোনা অঙ্ক যোগ করে দেখায় — সিস্টেম কত আশা করছে তা পর্দায় কখনো আসে না (blind count), মেলানো হয় সার্ভারে
 *   ([[CounterDesk::open()]])। ⓘ অঙ্ক টাকায়, পূর্ণসংখ্যায় — নোট গোনায় পয়সা নেই।
 * ⓘ সংখ্যা ইংরেজি অঙ্কে, হাজারে কমা (মালিকের নিয়ম)।
 */
const taka = (n) => '৳' + Math.round(n).toLocaleString('en-US')

export function posOpen (root = document) {
    const form = root.querySelector('[data-pos-open]')

    if (! form || form.__abosPosOpen) {
        return
    }
    form.__abosPosOpen = true

    const inputs = [...form.querySelectorAll('[data-pos-note]')]
    const counted = form.querySelector('[data-pos-counted]')
    const float = form.querySelector('[data-pos-float]')

    const tally = () => {
        let total = 0

        for (const input of inputs) {
            const note = Number(input.dataset.posNote)
            const raw = input.value.replace(/[^0-9]/g, '')

            if (raw !== input.value) {
                input.value = raw
            }

            const line = note * (raw === '' ? 0 : Number(raw))
            total += line

            const cell = form.querySelector(`[data-pos-line="${note}"]`)
            if (cell) {
                cell.textContent = taka(line)
            }
        }

        if (counted) {
            counted.textContent = taka(total)
        }
        if (float) {
            float.textContent = taka(total)
        }

        return total
    }

    form.addEventListener('input', (event) => {
        if (event.target instanceof HTMLInputElement && event.target.matches('[data-pos-note]')) {
            tally()
        }
    })

    tally()
}
