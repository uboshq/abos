// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { pos } from './pos.js'

// ⭐ ওষুধের দোকান — ব্যাচ/মেয়াদ (FEFO), নিয়ন্ত্রিত ওষুধে প্রেসক্রিপশন, পাতা/খুচরা (মালিকের অ্যাপোলো তালিকার ১৪, ১৬)

const NAPA = { id: 3, name: 'Napa 500', rate: '1.20', rx: false, pack: 10 }
const SED = { id: 4, name: 'Sedil 5', rate: '3.00', rx: true, pack: 10 }

const counter = (features = { batch_guard: true, loose: true }) => {
    document.body.innerHTML = '<form id="pos-billform"><input name="idempotency_key" value="k"></form>'
    const c = pos([NAPA, SED], 0, [], true, [], false, {
        features,
        urls: {},
        texts: { batchLine: 'ব্যাচ :no · মেয়াদ :exp', batchNext: ' + পরের ব্যাচ :no', batchExpired: 'মেয়াদ পেরোনো', packEq: '= :v', packStrips: ':s পাতা', packPcs: ':p পিস' },
    })
    c.$nextTick = (fn) => fn()
    c.catalogue = [NAPA, SED]
    c.$refs = { search: { focus: () => {} } }

    return c
}

describe('pharmacy counter', () => {
    it('shows the FEFO batch and its expiry, names the next batch when the qty runs past it, and colours what cannot be sold', () => {
        const c = counter()
        c.add({ id: 3, name: 'Napa 500', rate: '1.20' })
        const line = c.lines[0]
        expect(c.batchNote(line)).toBe('')
        c.batchInfo[3] = { list: [{ id: 1, no: 'A1', expiry: '02/2027', days: 60, qty: '5' }, { id: 2, no: 'B2', expiry: '09/2027', days: 270, qty: '50' }], expired: '0', loading: false }
        expect(c.batchNote(line)).toBe('ব্যাচ A1 · মেয়াদ 02/2027')
        expect(c.batchClass(line)).toBe('is-soon')
        line.qty = 8
        expect(c.batchNote(line)).toBe('ব্যাচ A1 · মেয়াদ 02/2027 + পরের ব্যাচ B2')
        c.batchInfo[3] = { list: [], expired: '12', loading: false }
        expect([c.batchNote(line), c.batchClass(line)]).toEqual(['মেয়াদ পেরোনো', 'is-bad'])
        // ⛔ লটহীন পণ্য বা লট ছাড়া ঢোকা মজুদ — কিছুই নয়, লাল তো নয়ই (mgo ডেমো, ১৮ ডিসেম্বর ২০২৬)
        c.batchInfo[3] = { list: [], expired: '0', loading: false }
        expect([c.batchNote(line), c.batchClass(line)]).toEqual(['', ''])
    })

    it('a scheduled drug stops F9 until a doctor or a photo is given', () => {
        const c = counter()
        let sent = 0
        c.$refs.checkout = { form: { requestSubmit: () => sent++ } }
        Object.defineProperty(c, 'total', { get: () => 30 })
        c.add({ id: 4, name: 'Sedil 5', rate: '3.00' })
        expect(c.lines[0].rx).toBe(true)
        c.pay()
        expect([c.rxBlock, sent]).toEqual([true, 0])
        c.rx = { doctor: 'Dr. Karim', photo: false }
        c.pay()
        expect([c.rxBlock, sent]).toEqual([false, 1])
    })

    it('strip and piece: quantity stays in pieces, a strip step is the pack size', () => {
        const c = counter()
        c.add({ id: 3, name: 'Napa 500', rate: '1.20' })
        const line = c.lines[0]
        expect(c.hasPack(line)).toBe(true)
        line.qty = 3
        c.setPack(line, true)
        expect(line.qty).toBe(10)
        c.more(line, 0)
        expect([line.qty, c.packText(line)]).toEqual([20, '= 2 পাতা'])
        c.setPack(line, false)
        c.less(line)
        expect([line.qty, c.packText(line)]).toEqual([19, '= 1 পাতা 9 পিস'])
        line.qty = 1
        expect(c.packText(line)).toBe('1 পিস')
    })

    it('with the switches off nothing shows and nothing blocks', () => {
        const c = counter({ batch_guard: false, loose: false })
        let sent = 0
        c.$refs.checkout = { form: { requestSubmit: () => sent++ } }
        Object.defineProperty(c, 'total', { get: () => 3 })
        c.add({ id: 4, name: 'Sedil 5', rate: '3.00' })
        c.batchInfo[4] = { list: [], expired: '3', loading: false }
        expect([c.batchNote(c.lines[0]), c.hasPack(c.lines[0]), c.rxNeeded]).toEqual(['', false, false])
        c.pay()
        expect(sent).toBe(1)
    })
})

describe('clear all on a pharmacy bill', () => {
    it('also wipes the doctor, the patient and the prescription photo so the next customer starts clean', () => {
        const c = counter({ doctor: true })
        document.body.innerHTML = '<div id="r"><input name="rx[patient]" value="Karim"><input type="file" name="rx_photo"></div>'
        c.$root = document.getElementById('r')
        c.cbReset = () => {}
        c.add({ id: 3, name: 'Napa 500', rate: '1.20' })
        c.rxDoctor = 'Dr. Rahman'
        c.rxPhoto = true
        c.rxPhotoName = 'rx.jpg'
        const confirm = window.confirm
        window.confirm = () => true
        c.clearAll()
        window.confirm = confirm
        expect([c.lines.length, c.rxDoctor, c.rxPhoto, c.rxPhotoName, c.$root.querySelector('input[name="rx[patient]"]').value]).toEqual([0, '', false, '', ''])
    })
})
