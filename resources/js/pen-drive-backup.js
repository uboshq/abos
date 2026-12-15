/**
 * ⭐ পেনড্রাইভে প্রতিদিনের ব্যাকআপ (মালিক, ১৬ ডিসেম্বর ২০২৬) — ব্রাউজারের "ফোল্ডার বাছুন" (Chrome/Edge)।
 * ⓘ একবার পেনড্রাইভের ফোল্ডার বাছলে ঠিকানা IndexedDB-তে থাকে; পাতা খুললে আজকের কপি না থাকলে নিজেই নামিয়ে সেখানে লেখে।
 *   ব্রাউজার অনুমতি ভুলে গেলে "এখনই কপি" চাপলে আবার চায়। CSP-নিরাপদ: Alpine নয়, data-* ধরে।
 */
const DB = 'abos-pendrive'
const STORE = 'handles'

function idb() {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(DB, 1)
        req.onupgradeneeded = () => req.result.createObjectStore(STORE)
        req.onsuccess = () => resolve(req.result)
        req.onerror = () => reject(req.error)
    })
}

async function put(key, value) {
    const db = await idb()

    return new Promise((resolve, reject) => {
        const tx = db.transaction(STORE, 'readwrite')
        tx.objectStore(STORE).put(value, key)
        tx.oncomplete = () => resolve()
        tx.onerror = () => reject(tx.error)
    })
}

async function get(key) {
    const db = await idb()

    return new Promise((resolve, reject) => {
        const req = db.transaction(STORE, 'readonly').objectStore(STORE).get(key)
        req.onsuccess = () => resolve(req.result)
        req.onerror = () => reject(req.error)
    })
}

const today = () => new Date().toISOString().slice(0, 10)

export function initPenDrive(root = document) {
    const box = root.querySelector('[data-pendrive]')

    if (! box) return

    const say = (text, bad = false) => {
        const out = box.querySelector('[data-pendrive-status]')
        if (out) {
            out.textContent = text
            out.classList.toggle('text-(--color-badge-danger-ink)', bad)
        }
    }
    const t = (k) => box.dataset[k] || ''
    const key = `company-${box.dataset.company}`

    if (! ('showDirectoryPicker' in window)) {
        say(t('unsupported'), true)
        box.querySelectorAll('button').forEach((b) => { b.disabled = true })

        return
    }

    async function copy(interactive) {
        const handle = await get(key)

        if (! handle) {
            say(t('none'))

            return
        }

        let perm = await handle.queryPermission({ mode: 'readwrite' })
        if (perm !== 'granted' && interactive) perm = await handle.requestPermission({ mode: 'readwrite' })
        if (perm !== 'granted') {
            say(t('ask'), true)

            return
        }

        say(t('working'))
        const res = await fetch(box.dataset.latest, { credentials: 'same-origin' })
        if (! res.ok) {
            say(t('failed'), true)

            return
        }

        const name = (res.headers.get('content-disposition') || '').match(/filename="?([^";]+)"?/)?.[1] || `backup-${today()}.zip`
        const file = await handle.getFileHandle(name, { create: true })
        const out = await file.createWritable()
        await out.write(await res.blob())
        await out.close()
        await put(`${key}-last`, today())
        say(`${t('done')} ${handle.name}/${name}`)
    }

    box.querySelector('[data-pendrive-pick]')?.addEventListener('click', async () => {
        try {
            const handle = await window.showDirectoryPicker({ id: 'abos-pendrive', mode: 'readwrite' })
            await put(key, handle)
            await copy(true)
        } catch (e) {
            if (e?.name !== 'AbortError') say(t('failed'), true)
        }
    })

    box.querySelector('[data-pendrive-now]')?.addEventListener('click', () => copy(true).catch(() => say(t('failed'), true)))

    ;(async () => {
        const handle = await get(key)
        if (! handle) {
            say(t('none'))

            return
        }
        if ((await get(`${key}-last`)) === today()) {
            say(`${t('today')} ${handle.name}`)

            return
        }
        await copy(false)
    })().catch(() => say(t('failed'), true))
}
