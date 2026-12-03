# Liquid Glass (ABOS) vs Apple's rules: measured

Owner, 3 Dec 2026: Glass must follow Apple's rules 100%. The only yardstick is Apple's Human Interface Guidelines; no other sample.
Our values were measured with Playwright `getComputedStyle` at 1600×900 on demo (test user 5, glass), 3 Dec 2026.
Apple gives values in points; on the web, 1pt equals 1 CSS px at 1×.

| Part | Apple's rule / value | Source | Ours (before) | Ours (now) | Note |
|---|---|---|---|---|---|
| Sidebar: structure | Floats above content in the Liquid Glass layer. Disclosure groups when there is a lot of content. No more than 2 levels. | [HIG Sidebars](https://developer.apple.com/design/human-interface-guidelines/sidebars) | Floating glass pane. Modules are disclosure groups, pages inside them (2 levels). | same | ✓ |
| Sidebar: icons | Familiar symbols (SF Symbols) on items, in the app accent colour. | HIG Sidebars | Line icons on pages, but **none on module rows** | Module rows have line icons too, in accent #64b5ff | SF Symbols can't ship on the web (licence), so we use Lucide line icons (ISC) |
| Sidebar: hide/show | A show/hide button. It must not be hidden by default. It may auto-collapse when the window narrows. | HIG Sidebars | ☰ left a 61px strip, and the logo vanished | ☰ hides the whole pane, the logo stays, and the pane is open by default | ✓ |
| Sidebar: row | macOS medium size: row 28pt, Body text 13pt regular | HIG Typography (macOS Body 13/16) · HIG Sidebars (small/medium/large) | 34px, 14px/500 | 30px, 14px | We use +1px text and +2px row for Bangla script legibility (owner: every letter must be readable) |
| Page title | Title 1 = 22pt Bold (Large Title 26pt Bold) | [HIG Typography](https://developer.apple.com/design/human-interface-guidelines/typography), macOS built-in text styles | 27.5px/700 | 22px/700 | Owner: "a bit smaller" |
| Toolbar: groups | Aim for a maximum of three groups: leading (sidebar toggle + title), centre (common controls), trailing (search, inspectors, primary action) | [HIG Toolbars](https://developer.apple.com/design/human-interface-guidelines/toolbars) | ☰ · logo · company · Copilot · approvals/papers/bell · search · ＋ · profile | Leading: ☰ logo company. Trailing: Copilot, icon group, search, ＋, profile | Trailing has several capsules; next step is to merge the icon buttons and Copilot into one group |
| Toolbar: primary action | One `.prominent` (tinted) action, on the trailing side | HIG Toolbars | ＋ তৈরি করুন tinted blue, trailing | same | ✓ |
| Toolbar: background | Reduce toolbar backgrounds and tinted controls; use the scroll edge effect | HIG Toolbars | No bar background, floating capsules, scroll-edge blur | same | ✓ The counter-mode strip was solid blue; it is now glass capsules |
| Menus / popovers / sheets | Glass that keeps content legible; the content behind must not read through | [HIG Materials](https://developer.apple.com/design/human-interface-guidelines/materials) | Several popups and lists transparent (counter) | Thick glass (90–96%) + scrim behind dialogs | ✓ |
| Text contrast | Legible on every material | HIG Materials / Color | 5,467 low-contrast texts (150 pages) | 566 (old crawler), contrast pass ongoing | Target: 0 below AA |
