// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest'
import directSale from './direct-sale.js'
import { magics } from '../components/index.js'

/* ⓘ নিজের ফাইল, কারণ এখানে খোলসের `<html>` লাগে (happy-dom); [[direct-sale.test.js]] চলে node-এ। */
const counter = () => Object.assign(directSale({
    catalogue: [{ id: 1, name: 'চাল', rate: '50', vatRate: 0, vatInclusive: false }],
    customers: [],
    walkinId: 1,
    vatEnabled: false,
    packs: [],
    paymentTermDefault: 'cash',
    carriers: [],
}), { $num: magics.num, $nextTick: (fn) => fn(), $refs: { search: { focus: () => {} } } })

/*
 * ⛔ লাইভ S-0570 (১২ ডিসেম্বর ২০২৬): "সব শাখা"-তে খোলস বোতাম ধূসর করল, অথচ লাইন বলল "Ready to confirm"।
 * ⭐ এখন লাইন খোলসের কারণটাই বলে, আর canConfirm-ও false — একটা শাখা বাছলে আবার খোলে।
 */
describe('all-branches view: the confirm line says why, the buttons are really off (live S-0570, 12 Dec)', () => {
    afterEach(() => {
        document.documentElement.removeAttribute('data-all-branches-view')
        document.documentElement.removeAttribute('data-all-branches-hint')
    })

    const ready = () => {
        const c = counter()
        c.lines = [{ productId: 1, qty: 1, rate: 50 }]
        c.customerId = '7'

        return c
    }

    it('one branch picked: nothing changes', () => {
        const c = ready()

        expect(c.allBranchesLocked).toBe(false)
        expect(c.confirmProblem).not.toBe('Pick one branch at the top to write')
    })

    it('all branches: the line names the reason and both buttons are off', () => {
        document.documentElement.setAttribute('data-all-branches-view', '')
        document.documentElement.setAttribute('data-all-branches-hint', 'Pick one branch at the top to write')
        const c = ready()

        expect(c.allBranchesLocked).toBe(true)
        expect(c.canConfirm).toBe(false)
        expect(c.confirmProblem).toBe('Pick one branch at the top to write')
        expect(c.confirmLine).toBe('Pick one branch at the top to write')
    })
})
