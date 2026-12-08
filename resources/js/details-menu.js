/*
 * ⭐ A `<details data-esc-menu>` drop-down closes like any menu: Esc closes it and puts the focus back on its button,
 *   a click outside closes it (WCAG 2.2 AA 1.4.13 / 2.1.1 — a popup can be dismissed from the keyboard).
 * ⓘ Native <details> ignores Esc — the server screen's "নামান ▾" stayed open over the disk card (gate 8 Dec 2026).
 * ⓘ One listener on the document, so a menu drawn later (list swap) is covered too; no Alpine, so the CSP build is untouched.
 */
const MENUS = 'details[data-esc-menu][open]'
const installed = new WeakSet()

export function closeMenus (root = document, keep = null, { focus = false } = {}) {
    let closed = 0
    root.querySelectorAll(MENUS).forEach((menu) => {
        if (menu === keep) {
            return
        }
        menu.removeAttribute('open')
        closed++
        if (focus) {
            menu.querySelector('summary')?.focus()
        }
    })
    return closed
}

export function detailsMenus (root = document) {
    if (installed.has(root)) {
        return false
    }
    installed.add(root)
    root.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && closeMenus(root, null, { focus: true }) > 0) {
            e.stopPropagation()
        }
    })
    root.addEventListener('click', (e) => {
        closeMenus(root, e.target.closest?.('details[data-esc-menu]') ?? null)
    })
    return true
}
