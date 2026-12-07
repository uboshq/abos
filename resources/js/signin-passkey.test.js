// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { creationOptions, credentialJson, fromB64u, passkeyAdd, requestOptions, signinPasskey, toB64u } from './signin-passkey.js'

/*
 * ⭐ আঙুল বা মুখ — ব্রাউজারের বার্তাবাহক (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, ধাপ গ) — [[signin-passkey.js]]।
 * ⓘ সার্ভারের যাচাই PHP-র পরীক্ষায় ([[AFingerprintOrFaceOpensTheDoorTest]]); এখানে কেবল বাইট ঠিকঠাক যাওয়া-আসা আর পর্দার অবস্থা।
 */
const bytes = (list) => new Uint8Array(list).buffer

describe('base64url', () => {
    it('বাইট → লেখা → বাইট, প্যাড ছাড়া, + / নয়', () => {
        const raw = bytes([251, 255, 191, 0, 1, 2, 3])
        const text = toB64u(raw)

        expect(text).toBe('-_-_AAECAw')
        expect(text).not.toMatch(/[+/=]/)
        expect(new Uint8Array(fromB64u(text))).toEqual(new Uint8Array(raw))
    })

    it('প্যাড লাগে এমন দৈর্ঘ্যও ফেরে', () => {
        for (const n of [1, 2, 3, 4, 5, 31, 32, 33]) {
            const raw = new Uint8Array(n).map((_, i) => (i * 37) % 256)
            expect(new Uint8Array(fromB64u(toB64u(raw.buffer)))).toEqual(raw)
        }
    })
})

describe('সার্ভারের প্রশ্ন → ব্রাউজারের আকার', () => {
    it('চালু করা: challenge, user.id আর বাদ-দেওয়া চাবি বাইটে', () => {
        const o = creationOptions({
            challenge: 'AQID', rp: { id: 'demo.adi.com.bd', name: 'ABOS' },
            user: { id: 'dXNlcg', name: 'rahim', displayName: 'Rahim' },
            excludeCredentials: [{ type: 'public-key', id: 'BAUG' }],
        })

        expect(new Uint8Array(o.challenge)).toEqual(new Uint8Array([1, 2, 3]))
        expect(new TextDecoder().decode(o.user.id)).toBe('user')
        expect(o.user.name).toBe('rahim')
        expect(new Uint8Array(o.excludeCredentials[0].id)).toEqual(new Uint8Array([4, 5, 6]))
        expect(o.rp.id).toBe('demo.adi.com.bd')
    })

    it('ঢোকা: খালি allowCredentials খালিই থাকে', () => {
        const o = requestOptions({ challenge: 'AQID', rpId: 'demo.adi.com.bd', userVerification: 'required' })

        expect(o.allowCredentials).toEqual([])
        expect(o.userVerification).toBe('required')
    })
})

describe('ব্রাউজারের উত্তর → সার্ভারের JSON', () => {
    it('চালু করার উত্তরে attestationObject আর transports', () => {
        const json = credentialJson({
            id: 'AQ', rawId: bytes([1]), type: 'public-key',
            response: { clientDataJSON: bytes([2]), attestationObject: bytes([3]), getTransports: () => ['internal'] },
        })

        expect(json).toEqual({
            id: 'AQ', rawId: 'AQ', type: 'public-key', clientExtensionResults: {},
            response: { clientDataJSON: 'Ag', attestationObject: 'Aw', transports: ['internal'] },
        })
    })

    it('ঢোকার উত্তরে সই, authenticatorData আর userHandle', () => {
        const json = credentialJson({
            id: 'AQ', rawId: bytes([1]), type: 'public-key',
            response: { clientDataJSON: bytes([2]), authenticatorData: bytes([4]), signature: bytes([5]), userHandle: null },
        })

        expect(json.response).toEqual({ clientDataJSON: 'Ag', authenticatorData: 'BA', signature: 'BQ', userHandle: null })
    })
})

describe('পর্দার অবস্থা', () => {
    it('আঙুল/মুখের আইকন বাছাইয়ের সারি খোলে-বন্ধ করে', () => {
        const p = signinPasskey()

        expect(p.open).toBe('false')
        p.toggle()
        expect(p.open).toBe('true')
        expect(p.idle).toBe(true)
    })

    it('এই ব্রাউজারে WebAuthn না থাকলে সোজা "পারে না" — অপেক্ষায় আটকে থাকে না', async () => {
        const p = signinPasskey()
        p.$el = document.createElement('div')

        await p.start()

        expect(p.failed).toBe(true)
        expect(p.unsupported).toBe(true)
        expect(p.waiting).toBe(false)
    })

    it('বাতিল চাপলে ভুলের অবস্থা — আবার চেষ্টা বা পাসওয়ার্ড', () => {
        const p = signinPasskey()
        p.state = 'waiting'
        p.cancel()

        expect(p.failed).toBe(true)
        expect(p.busy).toBe('false')
    })

    it('চালু করার কম্পোনেন্টও WebAuthn ছাড়া আটকায় না', async () => {
        const a = passkeyAdd()
        a.$el = document.createElement('div')

        await a.add()

        expect(a.failed).toBe(true)
        expect(a.waiting).toBe(false)
    })
})
