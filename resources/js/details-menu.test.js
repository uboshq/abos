// @vitest-environment happy-dom
import { describe, expect, it, beforeEach } from 'vitest'
import { closeMenus, detailsMenus } from './details-menu.js'

describe('details-menu', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <details data-esc-menu open id="a"><summary id="as">Download</summary><a href="#" id="link">CSV</a></details>
            <details data-esc-menu id="b"><summary>Other</summary></details>
            <details open id="plain"><summary>Not a menu</summary></details>
            <p id="outside">x</p>`
    })

    it('Esc closes an open menu and gives the focus back to its button', () => {
        detailsMenus(document)
        document.getElementById('link').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
        expect(document.getElementById('a').open).toBe(false)
        expect(document.activeElement.id).toBe('as')
    })

    it('a click outside closes it, a click inside keeps it, and a plain <details> is never touched', () => {
        detailsMenus(document)
        document.getElementById('link').click()
        expect(document.getElementById('a').open).toBe(true)
        document.getElementById('outside').click()
        expect(document.getElementById('a').open).toBe(false)
        expect(document.getElementById('plain').open).toBe(true)
    })

    it('listens once per root', () => {
        const root = document.createElement('div')
        root.innerHTML = '<details data-esc-menu open><summary>m</summary></details>'
        expect(detailsMenus(root)).toBe(true)
        expect(detailsMenus(root)).toBe(false)
        expect(closeMenus(root)).toBe(1)
    })
})
