/*
 * ⭐ আঙুল বা মুখ (passkey, WebAuthn) — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৩, ১৪–১৮, ২০, ২৭)।
 *
 * ⓘ ব্রাউজারের দিকটা কেবল বার্তাবাহক: সার্ভার প্রশ্ন (challenge) বানায় আর মেলায় ([[PasskeyService]], vetted
 *   web-auth/webauthn-lib); এখানে কেবল কম্পিউটারের নিজের জানালা খোলা (`navigator.credentials`) আর উত্তরটা ফেরত পাঠানো।
 *   মুখ বা আঙুলের ছবি কম্পিউটারেই থাকে — সার্ভারে আসে কেবল সই।
 *
 * ⛔ CSP-Alpine: ব্লেডের প্রতিটা হ্যান্ডলারে একটাই ডাক (`start`, `cancel`, `add` …)।
 *
 *   signinPasskey — ঢোকা: অপেক্ষা (পর্দা ১৮), মিলল → ড্যাশবোর্ড, না মিললে/বাতিলে ভুলের অবস্থা (পর্দা ২০)
 *   passkeyAdd    — চালু করা: প্রস্তাবের "হ্যাঁ, চালু করুন" (পর্দা ১৪–১৫) আর "আমার ডিভাইস"-এর "+ এই ডিভাইস যোগ করুন" (পর্দা ২৭)
 */

/** base64url → ArrayBuffer */
export function fromB64u (text) {
    const b64 = String(text ?? '').replace(/-/g, '+').replace(/_/g, '/')
    const padded = b64 + '='.repeat((4 - (b64.length % 4)) % 4)
    const raw = atob(padded)
    const bytes = new Uint8Array(raw.length)

    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i)

    return bytes.buffer
}

/** ArrayBuffer → base64url (প্যাড ছাড়া) */
export function toB64u (buffer) {
    const bytes = new Uint8Array(buffer)
    let raw = ''

    for (let i = 0; i < bytes.length; i++) raw += String.fromCharCode(bytes[i])

    return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

/** সার্ভারের JSON (বাইটগুলো base64url) → ব্রাউজারের `publicKey` আকার */
export function creationOptions (json) {
    const o = { ...json }

    o.challenge = fromB64u(json.challenge)
    o.user = { ...json.user, id: fromB64u(json.user.id) }
    o.excludeCredentials = (json.excludeCredentials ?? []).map((c) => ({ ...c, id: fromB64u(c.id) }))

    return o
}

export function requestOptions (json) {
    const o = { ...json }

    o.challenge = fromB64u(json.challenge)
    o.allowCredentials = (json.allowCredentials ?? []).map((c) => ({ ...c, id: fromB64u(c.id) }))

    return o
}

/** ব্রাউজারের উত্তর → সার্ভারের পড়ার মতো JSON (W3C-র `PublicKeyCredential.toJSON()`-এর একই আকার) */
export function credentialJson (cred) {
    const r = cred.response
    const response = { clientDataJSON: toB64u(r.clientDataJSON) }

    if (r.attestationObject) {
        response.attestationObject = toB64u(r.attestationObject)
        response.transports = typeof r.getTransports === 'function' ? r.getTransports() : []
    } else {
        response.authenticatorData = toB64u(r.authenticatorData)
        response.signature = toB64u(r.signature)
        response.userHandle = r.userHandle ? toB64u(r.userHandle) : null
    }

    return { id: cred.id, rawId: toB64u(cred.rawId), type: cred.type, response, clientExtensionResults: {} }
}

export function supported () {
    return typeof window !== 'undefined' && typeof window.PublicKeyCredential === 'function' &&
        Boolean(navigator.credentials) && typeof navigator.credentials.get === 'function'
}

/** CSRF-সহ JSON POST — উত্তর না মিললে ছোঁড়ে */
async function post (url, body) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content ??
        document.querySelector('input[name="_token"]')?.value ?? ''
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(body ?? {}),
    })

    if (! res.ok) throw new Error('http ' + res.status)

    return res.json()
}

/** মিলে যাওয়ার পর্দা কতক্ষণ — নমুনা: "এক সেকেন্ডে ড্যাশবোর্ড"; শেষ প্রবেশের লাইনটা পড়ার সময়টুকু */
export const SIGNED_IN_MS = 1500

/**
 * ⭐ মিলে গেলে — কার্ডের ভিতরটা সরে "স্বাগতম, …", "ড্যাশবোর্ড খুলছে…", শেষ প্রবেশ, "এটা আমি নই" (নমুনা, পর্দা ১৯)।
 * ⓘ মার্কআপ [[auth.signin]]-এ (`data-passkey-in`), লেখা সার্ভারের উত্তর থেকে — textContent, HTML কখনো নয়।
 * ফেরে: পর্দাটা দেখানো গেল কি না (না গেলে সরাসরি পাতা)।
 */
export function showSignedIn (doc, done) {
    const box = doc.querySelector('[data-passkey-in]')
    if (! box) return false

    const body = doc.querySelector('[data-card-body]')
    if (body) body.hidden = true

    box.hidden = false
    box.querySelector('[data-in-welcome]').textContent = done.welcome || ''

    const lastBox = box.querySelector('[data-in-last-box]')
    if (done.last) {
        box.querySelector('[data-in-last]').textContent = done.last
        if (done.notMe) box.querySelector('[data-in-not-me]').href = done.notMe
        lastBox.hidden = false
    }

    return true
}

/**
 * ঢোকা — `data-options`, `data-verify` ঠিকানা ব্লেডে।
 * state: 'idle' → 'waiting' (পর্দা ১৮) → মিললে ড্যাশবোর্ড; না মিললে 'failed' (পর্দা ২০)।
 */
export function signinPasskey () {
    return {
        state: 'idle',
        chooser: false,
        abort: null,

        get waiting () {
            return this.state === 'waiting'
        },
        get failed () {
            return this.state === 'failed'
        },
        get busy () {
            return this.state === 'waiting' ? 'true' : 'false'
        },
        get open () {
            return this.chooser ? 'true' : 'false'
        },
        get idle () {
            return this.state === 'idle' || this.state === 'failed'
        },
        get unsupported () {
            return ! supported()
        },
        /** আইকন সারির 🖐 — আঙুল/মুখ বাছার ছোট সারি খোলে-বন্ধ করে (পর্দা ৩) */
        toggle () {
            this.chooser = ! this.chooser
        },
        async start () {
            if (this.state === 'waiting') return
            if (! supported()) {
                this.state = 'failed'

                return
            }

            const holder = this.$el.closest('[data-passkey]')

            this.state = 'waiting'
            this.abort = new AbortController()

            try {
                const options = await post(holder.dataset.options)
                const cred = await navigator.credentials.get({ publicKey: requestOptions(options), signal: this.abort.signal })
                const done = await post(holder.dataset.verify, credentialJson(cred))

                this.state = 'in'
                if (showSignedIn(document, done)) {
                    window.setTimeout(() => window.location.assign(done.redirect), SIGNED_IN_MS)
                } else {
                    window.location.assign(done.redirect)
                }
            } catch (e) {
                this.state = 'failed'
            }
        },
        cancel () {
            if (this.abort) this.abort.abort()
            this.state = 'failed'
        },
    }
}

/**
 * চালু করা — `data-options`, `data-store` ঠিকানা ব্লেডে; মিললে সার্ভারের দেওয়া ঠিকানায় (চালু হলো, পর্দা ১৬, বা তালিকা)।
 */
export function passkeyAdd () {
    return {
        state: 'idle',
        abort: null,

        get waiting () {
            return this.state === 'waiting'
        },
        get failed () {
            return this.state === 'failed'
        },
        get busy () {
            return this.state === 'waiting' ? 'true' : 'false'
        },
        get unsupported () {
            return ! supported()
        },
        async add () {
            if (this.state === 'waiting') return
            if (! supported()) {
                this.state = 'failed'

                return
            }

            const holder = this.$el.closest('[data-passkey-add]')

            this.state = 'waiting'
            this.abort = new AbortController()

            try {
                const options = await post(holder.dataset.options)
                const cred = await navigator.credentials.create({ publicKey: creationOptions(options), signal: this.abort.signal })
                const done = await post(holder.dataset.store, credentialJson(cred))

                window.location.assign(done.redirect)
            } catch (e) {
                this.state = 'failed'
            }
        },
        cancel () {
            if (this.abort) this.abort.abort()
            this.state = 'failed'
        },
    }
}
