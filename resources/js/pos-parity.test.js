// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ কাউন্টার মেলানো (নমুনা v2, ১৮ ডিসেম্বর ২০২৬) — নতুন গ্রাহকের ফোনের লেখা, পুরনো মালের গ্রেড, ছাঁকনির গ্রেড, "পুরনো" ভাগ,
//   ডানের "বাকি থাকবে" আর EMI-র পট্টি, s10-এর "কোন হিসাবে জমা · কীভাবে এল"

const catalogue = [
    { id: 1, code: 'M-1', name: 'Galaxy A35', category: 'মোবাইল', rate: '39999', used: false, grade: '' },
    { id: 2, code: 'U-1', name: 'iPhone 12 · পুরনো', category: 'মোবাইল', rate: '41500', used: true, grade: 'B' },
    { id: 3, code: 'U-2', name: 'iPhone 11 · পুরনো', category: 'মোবাইল', rate: '29000', used: true, grade: 'A/C' },
]
const methods = [
    { id: '9', label: 'ইসলামী ব্যাংক', group: 'bank' },
    { id: '11', label: 'বিকাশ মার্চেন্ট', group: 'mfs' },
    { id: '5', label: 'EBL কার্ড', group: 'card' },
]

const counter = (extra = {}) => {
    document.body.innerHTML = '<form id="pos-billform"></form>'
    const c = pos(catalogue, 0, [], true, methods, false, {
        qrMethodIds: ['9'],
        custList: [{ id: 4, name: 'রায়হান', phone: '01819-556677' }],
        texts: { kindUsed: 'পুরনো', kindGrade: 'গ্রেড', custPhoneOk: 'ok', custPhoneBad: 'bad', custPhoneTaken: 'taken', s10How: { paybill: 'পে-বিল', transfer: 'ট্রান্সফার' } },
        ...extra,
    })
    c.$nextTick = (fn) => fn()
    c.pushDisplay = () => {}

    return c
}

describe('one NID selling too often', () => {
    it('asks the server only when the limit is on, and drops a late answer for another NID', async () => {
        const asked = []
        const old = globalThis.fetch
        let answer
        globalThis.fetch = (url, o) => { asked.push([url, JSON.parse(o.body)]); return new Promise((r) => { answer = (w) => r({ ok: true, json: async () => ({ warning: w }) }) }) }
        try {
            const off = counter({ trade: { kept_nid: {}, guides: {} } })
            off.trade.nid = '199'
            await off.checkSeller()
            expect(asked).toEqual([])

            const c = counter({ trade: { kept_nid: {}, guides: {} }, urls: { sellerCheck: '/seller-check' } })
            c.trade.nid = '199'
            let p = c.checkSeller()
            expect(asked).toEqual([['/seller-check', { nid: '199', customer_id: null }]])
            answer('careful')
            await p
            expect(c.sellerWarn).toBe('careful')

            p = c.checkSeller()
            c.trade.nid = '200'
            answer('careful')
            await p
            expect(c.sellerWarn).toBe('')
        } finally {
            globalThis.fetch = old
        }
    })
})

describe("the code on the seller's mobile", () => {
    it('is asked for this seller only, and a late answer never verifies the next one', async () => {
        const asked = []
        const old = globalThis.fetch
        let answer
        globalThis.fetch = (url, o) => { asked.push([url, JSON.parse(o.body)]); return new Promise((r) => { answer = (j) => r({ ok: true, json: async () => j }) }) }
        try {
            const c = counter({ trade: { kept_nid: {}, guides: {} }, features: { seller_otp: true }, urls: { pointsOtp: '/otp', pointsVerify: '/verify' } })
            c.custId = '4'
            c.custPhone = '01819-556677'
            let p = c.buyOtpSend()
            expect(asked[0][0]).toBe('/otp')
            expect(asked[0][1]).toMatchObject({ purpose: 'seller', customer_id: '4', phone: '01819-556677' })
            answer({ ok: true, message: 'sent' })
            await p
            expect([c.buyOtp.sent, c.buyOtp.msg, c.buyOtpOk]).toEqual([true, 'sent', false])

            c.buyOtp.code = '123456'
            p = c.buyOtpCheck()
            expect(asked[1][1]).toMatchObject({ purpose: 'seller', code: '123456' })
            c.custId = '5'
            answer({ ok: true })
            await p
            expect(c.buyOtpOk).toBe(false)

            c.custId = '4'
            p = c.buyOtpCheck()
            answer({ ok: true })
            await p
            expect(c.buyOtpOk).toBe(true)
        } finally {
            globalThis.fetch = old
        }
    })
})

describe('a seller whose NID is on file', () => {
    it('needs no NID or photo again, until another NID is typed', () => {
        const c = counter({ trade: { kept_nid: { 4: '••••6789' }, sold_before: {}, guides: {} }, startMode: 'buy' })
        c.mode = 'buy'
        c.walkinId = 1
        c.custId = '7'
        expect(c.buyIdOk).toBeFalsy()
        c.custId = '4'
        expect(c.buyKeptNid).toBe('••••6789')
        expect(c.buyNidKept).toBe(true)
        expect(c.buyIdOk).toBe(true)
        expect(c.buyStep('seller')).toBe('d')
        c.trade.nid = '5550001112'
        expect(c.buyNidKept).toBe(false)
        expect(c.buyIdOk).toBe(false)
        c.buy.photos.nid = true
        expect(c.buyIdOk).toBe(true)
        c.trade.nid = ''
        c.mode = 'swap'
        expect(c.buyNidKept).toBe(false)
    })
})

describe('counter parity with sample v2', () => {
    it('the new customer phone says 11 digits and new here, or why not', () => {
        const c = counter()
        expect(c.custPhoneNote).toEqual({ text: '', bad: false })
        c.custNewPhone = '01819-000000'
        expect(c.custPhoneNote).toEqual({ text: 'ok', bad: false })
        c.custNewPhone = '+8801819556677'
        expect(c.custPhoneNote).toEqual({ text: 'taken', bad: true })
        c.custNewPhone = '0181'
        expect(c.custPhoneNote).toEqual({ text: 'bad', bad: true })
    })

    it('a used product shows its grades; the filter and the used chip pick them', () => {
        const c = counter()
        expect(c.usedTagText(catalogue[1])).toBe('পুরনো · গ্রেড B')
        expect(c.usedTagText({ used: true, grade: '' })).toBe('পুরনো')
        expect(c.usedGradeCodes).toEqual(['A', 'B', 'C'])
        c.pickCond(c.gradeKey('C'))
        expect(c.condIs('g:C')).toBe('true')
        expect(c.matching.map((p) => p.id)).toEqual([3])
        c.pickCond(c.gradeKey('C'))
        expect(c.f.cond).toBe('')
        expect(c.usedCount).toBe(2)
        c.chooseUsed()
        expect(c.isUsedCat).toBe(true)
        expect(c.matching.map((p) => p.id).sort()).toEqual([2, 3])
    })

    it('left on credit is the unpaid part only when credit is chosen; the EMI strip follows the chosen plan', () => {
        const c = counter({ emiPlans: [{ id: 3, method_id: '5', label: 'EBL · 6 মাস', rate: '3', min: '0' }] })
        c.lines = [{ id: 1, qty: 1, rate: '1000', discount: '' }]
        expect(c.dueLater).toBe(0)
        c.chooseGroup('credit')
        expect(c.dueLater).toBe(c.total)
        expect(c.emiChosen).toBe(null)
        c.chooseGroup('emi')
        expect(c.emiChosen && c.emiChosen.label).toBe('EBL · 6 মাস')
        c.chooseGroup('cash')
        expect(c.emiChosen).toBe(null)
    })

    it('s10: QR only on an account with a bank QR; another way of paying is written before the reference', () => {
        const c = counter()
        c.s10LoadQr = () => { c.loaded = (c.loaded || 0) + 1 }
        c.pay = () => {}
        c.payments = [{ method_id: '9', amount: '500.00', reference: '' }]
        c.openS10(0)
        expect([c.s10.side, c.s10.how, c.s10HasQr, c.s10IsQrHow]).toEqual(['qr', 'qr', true, true])
        expect(c.s10Accounts.map((m) => m.id)).toEqual(['9', '11'])
        c.pickS10Account('11')
        expect([c.payments[0].method_id, c.s10.how, c.s10HowOff('qr'), c.s10IsQrHow]).toEqual(['11', 'paybill', 'true', false])
        c.pickS10How('qr')
        expect(c.s10.how).toBe('paybill')
        c.s10.qrRef = 'TX9'
        c.s10QrDone()
        expect(c.payments[0].reference).toBe('পে-বিল · TX9')
    })
})
