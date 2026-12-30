/*
 * ⭐ সারির ঘরে Enter — নিচের সারির একই ঘরে; শেষ সারিতে নতুন সারি (অডিট B-10, ৩০ ডিসেম্বর ২০২৬; Excel, Dynamics: একই)।
 *
 * ⛔ আগে Enter পুরো ফর্ম জমা দিত: তিন নম্বর সারির পরিমাণ লিখে Enter চাপলে আধখানা কাগজ চলে যেত।
 *
 * ⓘ চলে কেবল সেই টেবিলে যার "সারি যোগ" বোতামে `data-row-add` আছে। শেষ সারির প্রথম ঘর (পণ্য) ফাঁকা থাকলে নতুন সারি নয়,
 *   ওই ঘরে যায় — নইলে Enter চেপে ধরলে ফাঁকা সারি জমত।
 * ⓘ ড্রপডাউনে Enter ব্রাউজারের নিজের (খোলা আর বাছা), আর যে ঘর নিজে Enter ধরে (`preventDefault`) তাকে ছোঁয়া হয় না।
 */
const FIELD = 'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea'

const seen = (el) => el.checkVisibility ? el.checkVisibility({ visibilityProperty: true }) : el.offsetParent !== null

const usable = (row, visible) => [...row.querySelectorAll(FIELD)].filter((el) => ! el.disabled && ! el.readOnly && visible(el))

function go (el) {
    el?.focus()
    if (el?.tagName === 'INPUT') el.select?.()
}

export function initRowEnter (doc = document, visible = seen, later = (fn) => requestAnimationFrame(() => requestAnimationFrame(fn))) {
    doc.addEventListener('keydown', (ev) => {
        const el = ev.target

        if (ev.key !== 'Enter' || ev.defaultPrevented || ev.isComposing || ev.ctrlKey || ev.metaKey || ev.altKey || ev.shiftKey
            || el?.tagName !== 'INPUT' || ! el.matches(FIELD)) return

        const row = el.closest('tbody tr')
        const body = row?.closest('tbody')
        const add = row?.closest('[x-data]')?.querySelector('[data-row-add]')
        if (! add) return

        ev.preventDefault()

        const rows = () => [...body.children].filter((tr) => tr.tagName === 'TR' && usable(tr, visible).length > 0)
        const now = rows()
        const next = now[now.indexOf(row) + 1]

        if (next) {
            const there = usable(next, visible)
            const cell = el.closest('td')
            const column = cell ? [...row.children].indexOf(cell) : -1

            go(there.find((one) => one.closest('td') === next.children[column]) ?? there[0])

            return
        }

        const first = usable(row, visible)[0]

        if (String(first.value ?? '').trim() === '') {
            go(first)

            return
        }

        add.click()
        later(() => {
            const all = rows()
            if (all.length > now.length) go(usable(all[all.length - 1], visible)[0])
        })
    })
}
