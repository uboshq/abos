/*
 * ⭐ দোকান যাচাইয়ের ফর্ম — অবস্থান নিজে নেয়, আর এই নম্বরের লিড বা কাছের আগের যাচাই দেখায় (মালিক, ২১ ডিসেম্বর ২০২৬;
 *   [[ShopVisitController::around()]])।
 *
 * ⓘ কেবল `form[data-shop-visit-form]` থাকলে। মাঠে (data-paper="0") পাতা খুলতেই অবস্থান চায়; কাগজ থেকে তোলায় বোতাম চাপলে।
 * ⓘ লেখা সবসময় textContent দিয়ে — দোকানের নাম মানুষের লেখা, HTML নয়।
 * ⛔ "কাছে আগে যাচাই" এলে কারণের ঘর খোলে — সার্ভারও একই কথা বলে ([[ShopVisits::save()]]), এখানে কেবল আগে জানানো।
 */

/** ":m"-এর মতো চিহ্ন বসানো */
export function fill (text, vars) {
    return String(text || '').replace(/:([a-z]+)/g, (all, k) => (k in vars ? String(vars[k]) : all))
}

/** অবস্থানের অবস্থা — নির্ভুলতা সীমার ভেতরে কি না */
export function gpsState (accuracy, warnM) {
    if (accuracy === null || accuracy === undefined || Number.isNaN(Number(accuracy))) {
        return 'none'
    }

    return Number(accuracy) > Number(warnM || 100) ? 'weak' : 'ok'
}

/** সার্ভারের উত্তর থেকে দেখানোর লাইন — লিড আর আগের যাচাই, তারপর কাছের দোকান */
export function aroundLines (data, t, nearM) {
    const lines = []
    if (data && data.lead) {
        lines.push(fill(t.lead, { lead: data.lead.no || data.lead.name || '' }))
        for (const v of data.visits || []) {
            lines.push('· ' + [v.no, v.when, v.interest].filter(Boolean).join(' · '))
        }
    }
    const near = (data && data.near) || []
    if (near.length > 0) {
        lines.push(fill(t.near, { m: nearM }))
        for (const n of near) {
            lines.push('· ' + [n.no, n.name, n.when, n.metres + ' m'].filter(Boolean).join(' · '))
        }
    }

    return { lines, near: near.length > 0 }
}

export function wireShopVisit (doc = document, win = window) {
    const form = doc.querySelector('form[data-shop-visit-form]')
    if (!form) {
        return null
    }

    const d = form.dataset
    const t = { wait: d.tGpsWait, ok: d.tGpsOk, weak: d.tGpsWeak, none: d.tGpsNone, lead: d.tLead, near: d.tNear }
    const $ = (sel) => form.querySelector(sel)
    const state = $('[data-gps-state]')
    const box = $('[data-visit-around]')
    const reasonBox = $('[data-near-reason-box]')
    const phone = $('[data-visit-phone]') || $('input[name="phone"]')
    let asked = 0

    const ask = async () => {
        const params = new URLSearchParams()
        if (phone && phone.value.trim() !== '') params.set('phone', phone.value.trim())
        const lat = $('[data-gps-lat]')?.value
        const lng = $('[data-gps-lng]')?.value
        if (lat && lng) {
            params.set('lat', lat)
            params.set('lng', lng)
        }
        if ([...params.keys()].length === 0 || !d.around) {
            return
        }
        const mine = ++asked
        try {
            const res = await win.fetch(d.around + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            if (!res.ok || mine !== asked) {
                return
            }
            const { lines, near } = aroundLines(await res.json(), t, d.nearM)
            if (box) {
                box.replaceChildren(...lines.map((line) => {
                    const p = doc.createElement('p')
                    p.textContent = line
                    return p
                }))
                box.classList.toggle('hidden', lines.length === 0)
            }
            if (reasonBox) {
                reasonBox.classList.toggle('hidden', !near)
                const input = reasonBox.querySelector('input')
                if (input) input.required = near
            }
        } catch (e) {
            // ⓘ নেট না থাকলে চুপ — রাখার সময় সার্ভার নিজেই দেখে
        }
    }

    const take = () => {
        const geo = win.navigator && win.navigator.geolocation
        if (!geo) {
            if (state) state.textContent = t.none
            return
        }
        if (state) state.textContent = t.wait
        geo.getCurrentPosition((pos) => {
            const acc = Math.round(pos.coords.accuracy)
            $('[data-gps-lat]').value = pos.coords.latitude.toFixed(7)
            $('[data-gps-lng]').value = pos.coords.longitude.toFixed(7)
            $('[data-gps-acc]').value = String(acc)
            if (state) state.textContent = fill(gpsState(acc, d.gpsWarnM) === 'weak' ? t.weak : t.ok, { m: acc })
            ask()
        }, () => {
            if (state) state.textContent = t.none
        }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 })
    }

    $('[data-gps-take]')?.addEventListener('click', take)
    phone?.addEventListener('change', ask)
    if (d.paper !== '1') {
        take()
    } else if (phone && phone.value.trim() !== '') {
        ask()
    }

    return { take, ask }
}
