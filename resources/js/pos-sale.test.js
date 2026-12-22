import { describe, expect, it } from 'vitest'
import { cartUrl, pos } from './pos.js'

// ⭐ কাউন্টারে বিক্রি — নমুনার পর্দা ২-এর হাতে মেলানো বিল (মালিকের ok, ৮ ডিসেম্বর ২০২৬; শেষ যাচাই)।
// ⓘ চা 2×230 − ছাড় 46 · বিস্কুট 3×20 · সাবান 85 · চিনি ওজনে 1.25×135 = 168.75 (পয়সাসহ) · দুধ 2×100 · চাল 420 · ডিম 2×52 · কেচাপ 190
const sample = [
    { id: 1, name: 'চা', rate: '230', qty: 2, discount: '46' },
    { id: 2, name: 'বিস্কুট', rate: '20', qty: 3, discount: '' },
    { id: 3, name: 'সাবান', rate: '85', qty: 1, discount: '' },
    { id: 4, name: 'চিনি', rate: '135', qty: '1.25', discount: '' },
    { id: 5, name: 'দুধ', rate: '100', qty: 2, discount: '' },
    { id: 6, name: 'চাল', rate: '420', qty: 1, discount: '' },
    { id: 7, name: 'ডিম', rate: '52', qty: 2, discount: '' },
    { id: 8, name: 'কেচাপ', rate: '190', qty: 1, discount: '' },
]

const counter = ({ rounding = false, catalogue = [] } = {}) => {
    const c = pos(catalogue, 0, [], true, [{ id: 7, needs_reference: true }], rounding)
    c.lines = sample.map((l) => ({ ...l }))

    return c
}

describe('the sale screen adds the sample bill up by hand', () => {
    it('keeps paisa on the weighed line and rounds only the bill', () => {
        const c = counter({ rounding: true })

        expect(c.lineTotal(c.lines[3])).toBe(168.75)
        expect(c.grossSum).toBe(1687.75)
        expect(c.discountSum).toBe(46)
        expect(c.lineSum).toBe(1641.75)

        c.roundingSign = '+'
        c.roundingInput = '0.25'
        expect(c.total).toBe(1642)
    })

    it('never lets a discount pass the line itself', () => {
        const c = counter()
        c.lines[1].discount = '999'

        expect(c.lineTotal(c.lines[1])).toBe(0)
        expect(c.discountSum).toBe(46 + 60)
    })

    it('a payment method takes the whole bill in one part; cash and credit clear it', () => {
        const c = counter()

        c.useTender(7)
        expect(c.splitting).toBe(true)
        expect(c.payments).toEqual([{ method_id: '7', amount: '1641.75', reference: '' }])
        expect(c.paid).toBe('1641.75')
        expect(c.needsReference(c.payments[0])).toBe(true)

        c.useTender('credit')
        expect(c.payments).toEqual([])
        expect(c.paid).toBe('0')

        c.useTender('cash')
        expect(c.splitting).toBe(false)
        expect(c.isTender('cash')).toBe(true)
    })

    it('gives the change back only when more was handed over', () => {
        const c = counter()

        c.paid = '2000'
        expect(c.change).toBeCloseTo(358.25, 2)
        c.paid = '1000'
        expect(c.change).toBe(0)
    })
})

describe('the product list on the left', () => {
    const catalogue = [
        { id: 1, code: '10231', name: 'Tea', category: 'Grocery', barcode: '' },
        { id: 2, code: '10412', name: 'Water', category: 'Drinks', barcode: '' },
        { id: 3, code: '10415', name: 'Cola', category: 'Drinks', barcode: '' },
        { id: 4, code: '20118', name: 'Soap', category: '', barcode: '' },
    ]

    it('counts each group and filters by the chosen one', () => {
        const c = pos(catalogue, 0, [], true, [], false)

        expect(c.cats).toEqual([{ name: 'Grocery', count: 1 }, { name: 'Drinks', count: 2 }])
        c.chooseCat('Drinks')
        expect(c.visible.map((p) => p.id)).toEqual([2, 3])
        c.chooseCat('Drinks')
        expect(c.visible).toHaveLength(4)
    })

    it('moves the cursor within the list, never past either end', () => {
        const c = pos(catalogue, 0, [], true, [], false)

        c.move(-1)
        expect(c.cursor).toBe(0)
        c.move(10)
        expect(c.cursor).toBe(3)
        expect(c.isCursor(3)).toBe(true)
        c.term = 'cola'
        c.restartCursor()
        expect(c.visible[c.cursor].id).toBe(3)
    })
})

describe('price check and stock look (Ctrl+P / F11) add nothing to the bill', () => {
    const catalogue = [
        { id: 1, code: '10231', name: 'Tea 400g', barcode: '8941100500018', rate: '230', available: '48', unit: 'pack' },
        { id: 2, code: '10412', name: 'Water', barcode: '', rate: '30', available: '3', unit: 'bottle' },
    ]

    it('finds by name, code or the whole barcode and leaves the lines alone', () => {
        const c = pos(catalogue, 0, [], true, [], false)

        c.checkTerm = 'tea'
        expect(c.checked.map((p) => p.id)).toEqual([1])
        c.checkTerm = '10412'
        expect(c.checked.map((p) => p.id)).toEqual([2])
        c.checkTerm = '8941100500018'
        expect(c.checked.map((p) => p.id)).toEqual([1])
        c.checkTerm = '   '
        expect(c.checked).toEqual([])
        expect(c.lines).toEqual([])
    })
})

describe('a price from the books shows two places, never a changed value', () => {
    it('drops only the zeros past two places', () => {
        const c = pos([], 0, [], true, [], false)
        // ⓘ add() খোঁজার ঘরে ফোকাস ফেরায় — Alpine নেই, তাই এখানে বসানো (অন্য পরীক্ষার মতোই)
        c.$nextTick = (fn) => fn()
        c.$refs = { search: { focus: () => {} } }

        c.add({ id: 1, name: 'Atta', rate: '110.0000' })
        c.add({ id: 2, name: 'Oil', rate: '42.5000' })
        c.add({ id: 3, name: 'Odd', rate: '12.3456' })
        c.add({ id: 4, name: 'Plain', rate: '30' })

        expect(c.lines.map((l) => l.rate)).toEqual(['110.00', '42.50', '12.3456', '30'])
    })
})

describe('Ctrl+X opens the X report but never steals cut from a text box', () => {
    const press = (target) => {
        let prevented = false

        return { event: { target, preventDefault: () => { prevented = true } }, prevented: () => prevented }
    }

    it('lets Ctrl+X cut when text is selected in a box', () => {
        const c = pos([], 0, [], true, [], false)
        const k = press({ tagName: 'INPUT', selectionStart: 0, selectionEnd: 4 })

        c.xKey(k.event)
        expect(k.prevented()).toBe(false)
        expect(c.xOpen).toBe(false)
    })

    it('opens the X panel otherwise, and Esc-style close shuts it', () => {
        const c = pos([], 0, [], true, [], false)
        const k = press({ tagName: 'DIV' })

        c.xKey(k.event)
        expect(k.prevented()).toBe(true)
        expect(c.xOpen).toBe(true)
        c.closePanels()
        expect(c.xOpen).toBe(false)
    })
})

describe('a removed line is voided with a reason, not silently dropped', () => {
    const reasons = ['customer_declined', 'wrong_item', 'price_query', 'other']
    const key = (key, target = { tagName: 'DIV' }) => ({ key, target, preventDefault() { this.prevented = true }, prevented: false })

    it('asks why, then keeps the line in the voided list with its reason and time', () => {
        const c = counter()

        c.remove(7)
        expect(c.voiding).toBe(7)
        expect(c.lines).toHaveLength(8)

        c.voidWith('customer_declined')
        expect(c.lines).toHaveLength(7)
        expect(c.voided).toHaveLength(1)
        expect(c.voided[0]).toMatchObject({ product_id: 8, name: 'কেচাপ', qty: '1', rate: '190', reason: 'customer_declined' })
        expect(c.voided[0].at).toMatch(/^\d{2}:\d{2}$/)
        expect(c.voiding).toBe(null)

        // ⓘ হাতে মেলানো: বাতিল কেচাপ ৳190 বাদে 1641.75 − 190 = 1451.75
        expect(c.lineSum).toBe(1451.75)
    })

    it('Del voids the last line only outside a text box; 1–4 pick the reason', () => {
        const c = counter()

        const inBox = key('Delete', { tagName: 'INPUT' })
        c.delKey(inBox)
        expect(inBox.prevented).toBe(false)
        expect(c.voiding).toBe(null)

        c.delKey(key('Delete'))
        expect(c.voiding).toBe(7)

        const two = key('2')
        c.voidDigit(two, reasons)
        expect(two.prevented).toBe(true)
        expect(c.voided[0].reason).toBe('wrong_item')
    })

    it('Esc closes the reason box and nothing is voided', () => {
        const c = counter()

        c.remove(0)
        c.closePanels()
        expect(c.voiding).toBe(null)
        expect(c.voided).toEqual([])
        expect(c.lines).toHaveLength(8)
    })
})

describe('the favourites chip shows only the best sellers', () => {
    const catalogue = [
        { id: 1, code: '1', name: 'Tea', category: 'Grocery', barcode: '', fav: true },
        { id: 2, code: '2', name: 'Water', category: 'Drinks', barcode: '', fav: false },
        { id: 3, code: '3', name: 'Cola', category: 'Drinks', barcode: '', fav: true },
    ]

    it('counts and filters favourites, never mixing with a real group', () => {
        const c = pos(catalogue, 0, [], true, [], false)

        expect(c.favCount).toBe(2)
        c.chooseFav()
        expect(c.isFav).toBe(true)
        expect(c.visible.map((p) => p.id)).toEqual([1, 3])
        c.chooseFav()
        expect(c.visible).toHaveLength(3)
        expect(c.cats.map((x) => x.name)).toEqual(['Grocery', 'Drinks'])
    })
})

describe('a scan matches whole codes first; a scale label goes to the server', () => {
    // ⓘ add() খোঁজার ঘরে ফোকাস ফেরায় Alpine-এর $nextTick দিয়ে — পরীক্ষায় Alpine নেই, তাই চুপ থাকা একটা
    const alpine = (c) => Object.assign(c, { $nextTick: () => {}, $refs: {} })
    const catalogue = [
        { id: 4, code: '30005', name: 'Sugar', barcode: '', rate: '135' },
        { id: 9, code: '10231', name: 'Tea', barcode: '8941100500018', rate: '230' },
    ]

    it('never takes the sugar inside 2030005012508 as one piece', () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false))
        const asked = []
        c.askServer = (code) => asked.push(code)

        c.term = '2030005012508'
        c.takeFirst()
        expect(asked).toEqual(['2030005012508'])
        expect(c.lines).toEqual([])
    })

    it('an exact barcode wins at once', () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false))

        c.term = '8941100500018'
        c.takeFirst()
        expect(c.lines.map((l) => [l.id, l.qty])).toEqual([[9, 1]])
    })

    it('the weight from the label is the quantity, and two labels add up (1.25 + 1.25 = 2.5 kg)', () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false))

        c.add({ id: 4, name: 'Sugar', rate: '135', qty: '1.250' })
        expect(c.lines[0].qty).toBe(1.25)
        // ⓘ হাতে: 1.25 × 135 = 168.75
        expect(c.lineTotal(c.lines[0])).toBe(168.75)
        c.add({ id: 4, name: 'Sugar', rate: '135', qty: '1.250' })
        expect(c.lines[0].qty).toBe(2.5)
    })
})

describe('Alt+W puts the weight on the last line; no machine means typing it', () => {
    const alpine = (c) => Object.assign(c, { $nextTick: () => {}, $refs: {} })
    const catalogue = [{ id: 4, code: '30005', name: 'Sugar', barcode: '', rate: '135' }]
    const texts = { weightBad: 'bad' }

    it('typed 1.250 kg becomes the quantity (hand: 1.25 × 135 = 168.75)', async () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false, { texts }))
        c.add({ id: 4, name: 'Sugar', rate: '135' })

        await c.openWeigh()
        expect(c.weighing).toBe(true)
        c.weighInput = '1.250'
        c.applyWeight()
        expect(c.weighing).toBe(false)
        expect(c.lines[0].qty).toBe(1.25)
        expect(c.lineTotal(c.lines[0])).toBe(168.75)
    })

    it('a word or zero is refused and the line keeps its quantity', async () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false, { texts }))
        c.add({ id: 4, name: 'Sugar', rate: '135' })

        await c.openWeigh()
        c.weighInput = '0'
        c.applyWeight()
        expect(c.weighMsg).toBe('bad')
        expect(c.weighing).toBe(true)
        expect(c.lines[0].qty).toBe(1)
    })

    it('no line, no weighing box', async () => {
        const c = alpine(pos(catalogue, 0, [], true, [], false, { texts }))

        await c.openWeigh()
        expect(c.weighing).toBe(false)
    })
})

describe('the "on offer" chip takes the engine\'s discount off the line, and only when pressed', () => {
    const catalogue = [{ id: 7, code: 'B40', name: 'Biscuit', barcode: '', rate: '150' }]

    it('3 × 150 = 450; pressing the 10% chip gives 405, pressing again gives 450 back', () => {
        const c = pos(catalogue, 0, [], true, [], false)
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 3, discount: '' })
        c.offerChoices = { 7: [{ id: 11, name: 'Ten off', worth: '45.0000' }] }

        expect(c.lineTotal(c.lines[0])).toBe(450)
        c.toggleOffer(c.lines[0], c.offersOf(c.lines[0])[0])
        expect(c.isChosen(c.lines[0], { id: 11 })).toBe(true)
        expect(c.lineTotal(c.lines[0])).toBe(405)
        expect(c.total).toBe(405)
        c.toggleOffer(c.lines[0], { id: 11 })
        expect(c.lineTotal(c.lines[0])).toBe(450)
    })

    it('an offer the server no longer lists takes nothing off', () => {
        const c = pos(catalogue, 0, [], true, [], false)
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 3, discount: '' })
        c.chosen = { 7: 11 }
        c.offerChoices = { 7: [] }

        expect(c.chosenOffer(c.lines[0])).toBeNull()
        expect(c.lineTotal(c.lines[0])).toBe(450)
    })

    it('offer plus hand discount never takes the line below zero', () => {
        const c = pos(catalogue, 0, [], true, [], false)
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 1, discount: '140' })
        c.offerChoices = { 7: [{ id: 11, name: 'Ten off', worth: '15' }] }
        c.toggleOffer(c.lines[0], c.offersOf(c.lines[0])[0])

        expect(c.lineTotal(c.lines[0])).toBe(0)
    })
})

describe('F7 coupon goes on the line where it saves the most', () => {
    const catalogue = [{ id: 7, code: 'B40', name: 'Biscuit', barcode: '', rate: '150' }, { id: 8, code: 'T1', name: 'Tea', barcode: '', rate: '230' }]

    it('two lines, coupon fits both: takes the bigger saving (Tea 23 over Biscuit 15); 150 + 230 − 23 = 357', () => {
        const c = pos(catalogue, 0, [], true, [], false, { texts: { couponNone: 'none' } })
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 1, discount: '' }, { id: 8, name: 'Tea', rate: '230', qty: 1, discount: '' })

        c.takeCoupon('SAVE10', { name: 'Ten', lines: ['15', '23'] }, c.lines)
        expect(c.coupon.productId).toBe(8)
        expect(c.couponWorth(c.lines[1])).toBe(23)
        expect(c.couponWorth(c.lines[0])).toBe(0)
        expect(c.total).toBe(357)

        c.removeCoupon()
        expect(c.total).toBe(380)
    })

    it('a coupon that fits no line is not taken and says so', () => {
        const c = pos(catalogue, 0, [], true, [], false, { texts: { couponNone: 'none' } })
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 1, discount: '' })

        c.takeCoupon('SAVE10', { name: 'Ten', lines: ['0'] }, c.lines)
        expect(c.coupon).toBeNull()
        expect(c.couponMsg).toBe('none')
    })
})

describe('points come off the grand total at the balance rate', () => {
    const catalogue = [{ id: 7, code: 'B40', name: 'Biscuit', barcode: '', rate: '150' }]
    const bill = () => {
        const c = pos(catalogue, 0, [], true, [], false, {})
        c.lines.push({ id: 7, name: 'Biscuit', rate: '150', qty: 3, discount: '' })

        return c
    }

    it('100 points worth ৳50, spend 30 → ৳15 off: 450 − 15 = 435', () => {
        const c = bill()
        c.pointsInfo = { points: '100', worth: '50', earn: '0' }
        c.pointsInput = '30'
        expect(c.pointsTaka).toBe(15)
        expect(c.total).toBe(435)
    })

    it('never more than the balance, never more than the bill, nothing without a balance', () => {
        const c = bill()
        expect(c.pointsTaka).toBe(0)

        c.pointsInfo = { points: '100', worth: '50', earn: '0' }
        c.pointsInput = '999'
        expect(c.pointsTaka).toBe(50)

        c.pointsInfo = { points: '5000', worth: '5000', earn: '0' }
        c.pointsInput = '5000'
        expect(c.pointsTaka).toBe(450)
        expect(c.total).toBe(0)
    })
})

describe('offers and coupon are asked by GET with the cart in the address', () => {
    const doc = { querySelector: (q) => ({ '[name=customer_id]': { value: '9' }, '[name=warehouse_id]': { value: '' } })[q] }

    it('puts each line, the typed code and the customer in the query; an empty field is left out', () => {
        const url = new URL(cartUrl('/sales/pos/coupon', { code: 'EID10' }, [{ id: 4, qty: '1.25', rate: '135' }], doc))
        expect(url.pathname).toBe('/sales/pos/coupon')
        expect(url.searchParams.get('code')).toBe('EID10')
        expect(url.searchParams.get('customer_id')).toBe('9')
        expect(url.searchParams.has('warehouse_id')).toBe(false)
        expect(url.searchParams.get('lines[0][product_id]')).toBe('4')
        expect(url.searchParams.get('lines[0][qty]')).toBe('1.25')
        expect(url.searchParams.get('lines[0][rate]')).toBe('135')
    })

    it('an empty cart asks with no lines at all', () => {
        const url = new URL(cartUrl('/sales/pos/offers', {}, [], doc))
        expect([...url.searchParams.keys()].some((k) => k.startsWith('lines'))).toBe(false)
    })
})

// ⭐ বিলের পাদটীকা — ওজনের সারি পিসে যোগ হয় না (গেট ১০ ডিসেম্বর ২০২৬: "৩ পিস + ১.২৫ কেজি = মোট ৪.২৫")
describe('the bill foot counts pieces, a weighed line as one pack', () => {
    it('adds pieces only, and a weighed line counts once', () => {
        const c = counter()
        // চা 2 · বিস্কুট 3 · সাবান 1 · চিনি ওজনে (1 প্যাকেট) · দুধ 2 · চাল 1 · ডিম 2 · কেচাপ 1 = 13
        c.lines[3].weighed = true
        expect(c.pieces).toBe(13)
    })

    it('a line that is not weighed still adds its own count', () => {
        const c = counter()
        // ⓘ সব পিসে ধরলে 1.25 যোগ হয় — ওজনের দাগ ছাড়া এটাই আগের আচরণ
        expect(c.pieces).toBe(13.25)
    })
})

// ⭐ Alt+B ব্যাংকে জমা — টাকা তোলার মতো প্যানেল; Esc আগে প্যানেল বন্ধ করে, বিল মোছে না (মালিকের ok ১০ ডিসেম্বর ২০২৬)
describe('the bank deposit panel opens and Esc closes it without touching the bill', () => {
    it('opens on openDeposit and Esc only shuts the panel', () => {
        const c = Object.assign(counter(), { $nextTick: () => {}, $refs: {} })
        const lines = c.lines.length
        c.openDeposit()
        expect(c.depositing).toBe(true)
        c.escape()
        expect(c.depositing).toBe(false)
        expect(c.lines.length).toBe(lines)
    })
})

// ⭐ Esc কখনো বিল মোছে না; মোছা Ctrl+Del-এ, আর প্রশ্নের "হ্যাঁ" Enter-এ নয় (মালিক, ২২ ডিসেম্বর ২০২৬)
describe('Esc never clears the bill and Enter never says yes', () => {
    it('keeps the lines on any number of Esc and clears only on Y', () => {
        const c = Object.assign(counter(), { $nextTick: () => {}, $refs: {} })
        const lines = c.lines.length
        expect(lines).toBeGreaterThan(0)
        c.escape()
        c.escape()
        c.escape()
        expect(c.lines.length).toBe(lines)
        expect(c.clearAsking).toBe(false)

        c.clearAll()
        expect(c.clearAsking).toBe(true)
        const enter = { key: 'Enter', preventDefault: () => {} }
        c.clearKey(enter)
        expect(c.lines.length).toBe(lines)
        c.escape()
        expect(c.clearAsking).toBe(false)
        expect(c.lines.length).toBe(lines)

        c.clearAll()
        c.clearKey({ key: 'y', preventDefault: () => {} })
        expect(c.lines.length).toBe(0)
    })
})
