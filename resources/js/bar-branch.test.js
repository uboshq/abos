// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { barNameSettings } from './bar-name.js'

// ⭐ শাখার রং — কেবল #rrggbb, খালি = সাদা; উপরের আসল বারের শাখায় সাথে সাথে (মালিক, ২০ ডিসেম্বর ২০২৬)
describe('branch colour', () => {
    const setup = () => {
        document.body.innerHTML = '<header data-topbar><span data-shell-branch></span></header>'
            + '<section id="s"><button data-branch-swatch data-value="#b91c1c"></button><button data-branch-swatch-none data-value=""></button></section>'
        const c = barNameSettings()
        c.$root = document.getElementById('s')
        c.$refs = {}

        return c
    }

    it('a swatch colours the live branch pill and marks itself', () => {
        const c = setup()
        c.pickBranchColour({ currentTarget: { dataset: { value: '#B91C1C' } } })
        expect(c.branchColour).toBe('#b91c1c')
        expect(document.querySelector('[data-shell-branch]').style.getPropertyValue('--bar-branch-colour')).toBe('#b91c1c')
        expect(document.querySelector('[data-branch-swatch]').getAttribute('aria-checked')).toBe('true')
    })

    it('white (empty) clears it, and a metal is not a branch colour', () => {
        const c = setup()
        c.pickBranchColour({ currentTarget: { dataset: { value: '#b91c1c' } } })
        c.pickBranchColour({ currentTarget: { dataset: { value: '' } } })
        expect(c.branchColour).toBe('')
        expect(document.querySelector('[data-shell-branch]').style.getPropertyValue('--bar-branch-colour')).toBe('')
        c.pickBranchColour({ currentTarget: { dataset: { value: 'metal:gold' } } })
        expect(c.branchColour).toBe('')
    })
})
