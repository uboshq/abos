/**
 * ⭐ কুরিয়ারের শহর → জোন → এলাকা নাম দেখে বাছা (৩১ ডিসেম্বর ২০২৬; কুরিয়ারের পাতার জোনের ফর্ম)।
 *
 * ⓘ বাছলে নম্বরটা ফর্মের নিজের ঘরে (`city_ref`, `zone_ref`, `area_ref`) বসে — সার্ভারে আগের একই ঘর যায়।
 *    RedX-এ কেবল এলাকা; Steadfast-এ কিছু লাগে না। তালিকা না এলে ঘরগুলো হাতে লেখা যায়।
 */
export const LEVELS = { pathao: ['city', 'zone', 'area'], redx: ['area'] }

export function placesUrl(template, courier, level, parent) {
    const url = template.replace('__courier__', encodeURIComponent(courier)) + '?level=' + level
    return parent ? url + '&parent=' + encodeURIComponent(parent) : url
}

export async function fetchPlaces(url, get = fetch) {
    try {
        const answer = await get(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        if (!answer.ok) return []
        const data = await answer.json()
        return Array.isArray(data.places) ? data.places : []
    } catch {
        return []
    }
}

function option(text, value, selected = false) {
    const o = document.createElement('option')
    o.value = value
    o.textContent = text
    o.selected = selected
    return o
}

function wire(box, get) {
    const form = box.closest('form')
    const body = box.querySelector('[data-places-body]')
    const courier = () => form.querySelector('[name="courier"]')?.value ?? ''
    // ⓘ দ্রুত দুবার বাছলে পুরনো উত্তর নতুনটার উপর বসে না
    let turn = 0

    const note = (text) => {
        const p = document.createElement('p')
        p.setAttribute('role', 'status')
        p.textContent = text
        body.append(p)
        return p
    }

    async function draw(levels, parent) {
        const [level, ...rest] = levels
        if (!level) return
        const mine = ++turn
        const wait = note(box.dataset.loading)
        const places = await fetchPlaces(placesUrl(box.dataset.courierPlaces, courier(), level, parent), get)
        wait.remove()
        if (mine !== turn) return
        if (places.length === 0) return void note(box.dataset.none)

        const label = document.createElement('label')
        const word = 'label' + level[0].toUpperCase() + level.slice(1)
        label.className = 'block text-sm'
        label.textContent = box.dataset[word]
        const select = document.createElement('select')
        select.className = 'mt-1 block min-h-(--spacing-touch) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2'
        select.dataset.placesLevel = level
        select.append(option(box.dataset.pick, ''))
        const field = form.querySelector(`[name="${level}_ref"]`)
        for (const p of places) select.append(option(p.name, String(p.id), String(p.id) === field?.value))
        label.append(select)
        body.append(label)

        const next = () => {
            while (label.nextSibling) label.nextSibling.remove()
            if (select.value) draw(rest, select.value)
        }
        select.addEventListener('change', () => {
            turn++
            if (field) field.value = select.value
            // ⛔ উপরেরটা বদলালে নিচের পুরনো নম্বর আর খাটে না
            for (const below of rest) {
                const f = form.querySelector(`[name="${below}_ref"]`)
                if (f) f.value = ''
            }
            next()
        })
        if (select.value) next()
    }

    const start = () => {
        turn++
        body.replaceChildren()
        const levels = LEVELS[courier()]
        levels ? draw(levels, null) : note(box.dataset.none)
    }

    box.querySelector('[data-places-open]').addEventListener('click', start)
    form.querySelector('[name="courier"]')?.addEventListener('change', () => { turn++; body.replaceChildren() })
}

export function initCourierPlaces(root = document, get = (...a) => fetch(...a)) {
    root.querySelectorAll('[data-courier-places]').forEach((box) => wire(box, get))
}
