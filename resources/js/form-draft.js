/*
 * ⭐ খসড়া — টাইপ করা লেখা হারায় না (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ মালিক: "এরর দেখানোর পরে আর এই পাতাটা খুঁজে পাওয়া যাচ্ছে না, বাট অনেক কিছু এন্ট্রি দেওয়া হয়ে গেছে" — সেভ চাপার পর ৫০০,
 *   ডিপ্লয়, সেশন শেষ বা নেট গেলে ভাউচার/ক্রয়/পণ্যের ফর্মে লেখা সব হারাত; ব্রাউজারে কিছুই রাখা হত না।
 *
 * ⭐ যা করে (কেবল খোলস `<html data-draft>` আঁকলে):
 *   · মূল অংশের প্রতিটা POST ফর্মে (দুইটার কম লেখার ঘর হলে নয়) টাইপের সাথে সাথে লেখা ব্রাউজারে (localStorage) — পাসওয়ার্ড,
 *     ফাইল আর লুকানো ঘর কখনো নয়; ব্যবহারকারীর নামে, ৭ দিন।
 *   · জমা চাপলে ফর্মের এককালীন চিহ্নও (`_once`) রাখা হয়। পরে এই ফর্মে ফিরলে সার্ভারকে জিজ্ঞেস ([[FormDraftController]]):
 *     জমা হয়ে গেছে (`done`) → খসড়া নিঃশব্দে মোছে, যাতে একই কাগজ দুবার না যায়; না হলে (`open` = ভেঙেছিল, `none` = পৌঁছায়নি) →
 *     ফর্মের ওপরে "আগের লেখা ফেরত আনুন / মুছুন"।
 *   · ভুলসহ ফেরত এলে (`aria-invalid`) সার্ভার নিজেই লেখা ফিরিয়ে দেয় — তখন বার্তা নয়, শুধু খসড়া চলতে থাকে।
 *   · সারি-যোগের (Alpine) ফর্ম: ফেরত আনার সময় `abos:draft-restore` ঘটনা যায়, সাথে পুরো লেখা — ফর্ম নিজে সারি বানাতে পারে।
 * ⓘ কাউন্টার (`[data-counter-wrap]`) আর `[data-no-draft]` বাদ — কাউন্টারের নিজের কার্ট রাখা আছে। ⛔ `data-counter-wrap` কেবল
 *   কাউন্টার-ট্যাবে বসে; পুরো খোলসে খোলা সরাসরি বিক্রয় ও ক্রয়ের ফর্ম তাই নিজেই `data-no-draft` বলে (৩০ ডিসেম্বর ২০২৬)।
 */

const PREFIX = 'abos:draft:'
const KEEP_MS = 7 * 24 * 3600 * 1000
const SKIP = new Set(['password', 'file', 'hidden', 'submit', 'button', 'reset', 'image'])

/** ফর্মের লেখার ঘরগুলো — নামসহ, চালু, পাসওয়ার্ড/ফাইল/লুকানো নয়, `_`-শুরুর (চিহ্ন) নয় */
export function fieldsOf (form) {
    return [...form.elements].filter((el) => {
        if (!el.name || el.disabled || el.name.startsWith('_')) {
            return false
        }

        if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) {
            return false
        }

        return !SKIP.has(String(el.type || '').toLowerCase())
    })
}

/** এই ফর্মে খসড়া রাখা হবে কি */
export function wantsDraft (form) {
    if (String(form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
        return false
    }

    if (form.closest('[data-no-draft], [data-counter-wrap]')) {
        return false
    }

    const spoof = form.querySelector('input[name="_method"]')
    if (spoof && String(spoof.value).toUpperCase() === 'DELETE') {
        return false
    }

    return fieldsOf(form).length >= 2
}

/** পাতা + ফর্মের ঠিকানা — একই পাতায় দুই ফর্ম আলাদা থাকে */
export function draftKey (form, href) {
    let action = href
    try {
        action = new URL(form.getAttribute('action') || href, href).pathname
    } catch {
        // ⓘ ভাঙা ঠিকানা — পাতার ঠিকানাই
    }

    let page = href
    try {
        page = new URL(href).pathname
    } catch {
        // ⓘ
    }

    return PREFIX + page + '|' + action
}

/** ঘরের ক্রমে লেখার ছবি */
export function snapshot (form) {
    return fieldsOf(form).map((el) => {
        const type = String(el.type || '').toLowerCase()
        if (type === 'checkbox' || type === 'radio') {
            return { n: el.name, v: el.value, c: el.checked }
        }

        if (el.tagName === 'SELECT' && el.multiple) {
            return { n: el.name, m: [...el.selectedOptions].map((o) => o.value) }
        }

        return { n: el.name, v: el.value }
    })
}

function fire (el) {
    el.dispatchEvent(new Event('input', { bubbles: true }))
    el.dispatchEvent(new Event('change', { bubbles: true }))
}

/** লেখা ফেরত — নাম ধরে, একই নামের ঘর ক্রমে; যে ঘর আর নেই সেটা গোনা হয় */
export function restore (form, entries) {
    const byName = new Map()
    for (const el of fieldsOf(form)) {
        if (!byName.has(el.name)) {
            byName.set(el.name, [])
        }
        byName.get(el.name).push(el)
    }

    const used = new Map()
    let missing = 0

    for (const e of entries) {
        const list = byName.get(e.n) || []

        if ('c' in e) {
            const el = list.find((x) => x.value === e.v)
            if (!el) {
                missing++
                continue
            }
            el.checked = !!e.c
            fire(el)
            continue
        }

        const i = used.get(e.n) || 0
        const el = list[i]
        used.set(e.n, i + 1)

        if (!el) {
            missing++
            continue
        }

        if (Array.isArray(e.m)) {
            [...el.options].forEach((o) => { o.selected = e.m.includes(o.value) })
        } else {
            el.value = e.v ?? ''
        }
        fire(el)
    }

    form.dispatchEvent(new CustomEvent('abos:draft-restore', { bubbles: true, detail: { entries, missing } }))

    return missing
}

function read (store, key) {
    try {
        return JSON.parse(store.getItem(key) || 'null')
    } catch {
        return null
    }
}

function write (store, key, value) {
    try {
        store.setItem(key, JSON.stringify(value))
    } catch {
        // ⓘ ভাণ্ডার ভরা বা বন্ধ — খসড়া ছাড়াই চলে
    }
}

/** পুরনো (৭ দিনের বেশি) খসড়া মোছা */
export function sweep (store, now = Date.now()) {
    const gone = []
    for (let i = 0; i < store.length; i++) {
        const k = store.key(i)
        if (k && k.startsWith(PREFIX)) {
            const d = read(store, k)
            if (!d || !d.at || now - d.at > KEEP_MS) {
                gone.push(k)
            }
        }
    }
    gone.forEach((k) => store.removeItem(k))

    return gone.length
}

function clock (at) {
    const d = new Date(at)

    return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0')
}

function banner (doc, form, key, saved, texts, store) {
    if (form.previousElementSibling?.hasAttribute?.('data-draft-bar')) {
        return
    }

    const bar = doc.createElement('div')
    bar.setAttribute('data-draft-bar', '')
    bar.setAttribute('role', 'status')
    bar.className = 'form-draft-bar'

    const msg = doc.createElement('span')
    // ⓘ '?' = জমা চাপা হয়েছিল কিন্তু ফর্মে এককালীন চিহ্ন ছিল না — সার্ভারকে জিজ্ঞেস করা যায় না, তাই আগে তালিকায় দেখতে বলা
    const said = saved.token === '?' ? texts.unsure : (saved.token ? texts.sent : texts.found)
    msg.textContent = String(said || '').replace(':time', clock(saved.at))
    bar.appendChild(msg)

    const back = doc.createElement('button')
    back.type = 'button'
    back.className = 'form-draft-btn is-main'
    back.textContent = texts.restore || 'Restore'
    back.addEventListener('click', () => {
        const missing = restore(form, saved.entries || [])
        saved.token = null
        write(store, key, saved)
        if (missing > 0 && texts.missing) {
            msg.textContent = String(texts.missing).replace(':n', String(missing))
            back.remove()
            drop.textContent = texts.close || '×'
            return
        }
        bar.remove()
    })

    const drop = doc.createElement('button')
    drop.type = 'button'
    drop.className = 'form-draft-btn'
    drop.textContent = texts.discard || 'Discard'
    drop.addEventListener('click', () => {
        if (drop.textContent !== (texts.close || '×')) {
            store.removeItem(key)
        }
        bar.remove()
    })

    bar.appendChild(back)
    bar.appendChild(drop)
    form.parentNode.insertBefore(bar, form)
}

/**
 * চালু করা — খোলস `data-draft` না আঁকলে কিছুই নয়।
 *
 * @returns {{ forms: number } | null}
 */
export function keepFormDrafts (doc = document, { store = globalThis.localStorage, fetcher = globalThis.fetch?.bind(globalThis), href = doc.location?.href || 'http://localhost/' } = {}) {
    const html = doc.documentElement
    if (!html || !html.hasAttribute('data-draft') || !store) {
        return null
    }

    let cfg
    try {
        cfg = JSON.parse(html.getAttribute('data-draft') || '{}')
    } catch {
        return null
    }

    const user = String(cfg.user ?? '')
    const texts = cfg.t || {}
    sweep(store)

    const forms = [...doc.querySelectorAll('main form')].filter(wantsDraft)
    const pageHasErrors = !!doc.querySelector('main [aria-invalid="true"]')

    forms.forEach((form) => {
        const key = draftKey(form, href)
        const initial = JSON.stringify(snapshot(form))
        const saved = read(store, key)

        if (saved && String(saved.user ?? '') === user && Array.isArray(saved.entries)) {
            if (pageHasErrors) {
                // ⓘ ভুলসহ ফেরত — সার্ভার লেখা ফিরিয়েছে; খসড়া নতুন চেষ্টা হিসেবে চলে
                if (saved.token) {
                    saved.token = null
                    write(store, key, saved)
                }
            } else if (saved.token && saved.token !== '?' && cfg.url && fetcher) {
                fetcher(String(cfg.url).replace('__T__', encodeURIComponent(saved.token)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then((r) => (r && r.ok ? r.json() : null))
                    .then((j) => {
                        if (j && j.state === 'done') {
                            store.removeItem(key)
                            return
                        }
                        banner(doc, form, key, saved, texts, store)
                    })
                    .catch(() => banner(doc, form, key, saved, texts, store))
            } else if (JSON.stringify(saved.entries) !== initial) {
                banner(doc, form, key, saved, texts, store)
            }
        }

        let timer = null
        const keep = () => {
            clearTimeout(timer)
            timer = setTimeout(() => {
                const now = snapshot(form)
                if (JSON.stringify(now) === initial) {
                    return
                }
                write(store, key, { at: Date.now(), user, entries: now, token: null })
            }, 400)
        }

        form.addEventListener('input', keep)
        form.addEventListener('change', keep)
        form.addEventListener('submit', () => {
            clearTimeout(timer)
            const now = snapshot(form)
            if (JSON.stringify(now) === initial) {
                return
            }
            const once = form.querySelector('input[name="_once"]')
            write(store, key, { at: Date.now(), user, entries: now, token: (once && String(once.value || '')) || '?' })
        }, true)
    })

    return { forms: forms.length }
}
