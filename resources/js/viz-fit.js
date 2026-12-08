/*
 * ⭐ নিজের রূপের গ্রাফের বোর্ড — প্রথম বারোটা কার্ড ঠিক এক পর্দায় (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে")।
 *   চার কলামে তিন সারি, দুই কলামে ছয় সারি: বোর্ডের মাথা থেকে পর্দার নিচ পর্যন্ত জায়গা (নিচে আটকানো বার থাকলে সেটা বাদ) সারিতে ভাগ।
 *
 * ⓘ নমুনার নিয়মই: উচ্চতা = (পর্দা − বোর্ডের মাথা − নিচের ফাঁক − সারির ফাঁক) ÷ সারি। খুব ছোট পর্দায় নিচের সীমা (২৪০px) — তখন পাতা সরে,
 *   কার্ড চেপে যায় না; খুব বড় পর্দায় ওপরের সীমা (৪৬০px)।
 * ⓘ এক কলাম (ফোন) হলে কিছু করে না — CSS-এর স্থির উচ্চতা। ⛔ কেবল `[data-viz-own]` — নকল রূপে বোর্ডটা আগের মতো।
 */
export const VIZ_MIN = 240
export const VIZ_MAX = 460
// ⓘ নিজের সারিতে আঁকা বোর্ডের বক্স (অর্থ, মজুদ, বিক্রয়) 418px-এ আঁকা — চার কলামে তার ছোট করার মাপ, 0.78-এর নিচে নয়
export const BOX_H = 418
export const ZOOM_MIN = 0.78

export function boardZoom (h) {
    return h === null ? 1 : Math.max(ZOOM_MIN, Math.min(1, Math.round(h / BOX_H * 1000) / 1000))
}
const FIRST = 12
const GAP_BELOW = 14

/** নিচে আটকানো বার (নোটিশের পট্টি ইত্যাদি) কতটা জায়গা নেয় */
function bottomReserve (doc, win) {
    let reserve = 0

    for (const el of doc.querySelectorAll('body > *, footer, [data-ticker], [data-notice-bar]')) {
        const style = win.getComputedStyle(el)

        if (style.position !== 'fixed' && style.position !== 'sticky') {
            continue
        }

        const box = el.getBoundingClientRect()

        if (box.height > 0 && box.height < win.innerHeight / 3 && box.top > win.innerHeight / 2) {
            reserve = Math.max(reserve, win.innerHeight - box.top)
        }
    }

    return reserve
}

/** একটা বোর্ডের কার্ডের উচ্চতা — সংখ্যা (px), বা null যদি মাপার কিছু নেই */
export function vizHeight ({ top, viewport, reserve = 0, cols, cards, gap = 14 }) {
    if (cols < 2 || cards < 1) {
        return null
    }

    const rows = Math.ceil(Math.min(cards, FIRST) / cols)
    const avail = viewport - top - reserve - GAP_BELOW - (rows - 1) * gap
    const each = Math.floor(avail / rows)

    return Math.max(VIZ_MIN, Math.min(VIZ_MAX, each))
}

export function fitVizBoards (doc = document, win = window) {
    const first = doc.querySelector('[data-viz-board][data-viz-first]')
    // ⓘ নিজের সারিতে আঁকা বোর্ড ([[board-arrange.js]]) — প্রথম তিন সারি এক মাপে
    const rows = [...doc.querySelectorAll('[data-board-first][data-board-equal]')]

    if (! first && rows.length === 0) {
        return null
    }

    const measure = () => {
        if (! first) {
            const main = doc.querySelector('main')
            const style = win.getComputedStyle(rows[0])
            const cols = style.gridTemplateColumns.split(' ').filter(Boolean).length
            const h = vizHeight({
                top: rows[0].getBoundingClientRect().top + win.scrollY,
                viewport: win.innerHeight,
                reserve: bottomReserve(doc, win),
                cols,
                cards: rows.reduce((n, r) => n + r.children.length, 0),
                gap: parseFloat(style.rowGap) || 14,
            })

            if (h === null || cols < 4) {
                main?.style.removeProperty('--viz-h')
                main?.style.removeProperty('--board-zoom')
            } else {
                main?.style.setProperty('--viz-h', `${h}px`)
                main?.style.setProperty('--board-zoom', String(boardZoom(h)))
            }

            return h
        }

        const style = win.getComputedStyle(first)
        const cols = style.gridTemplateColumns.split(' ').filter(Boolean).length
        const gap = parseFloat(style.rowGap) || 14
        const top = first.getBoundingClientRect().top + win.scrollY
        const h = vizHeight({
            top,
            viewport: win.innerHeight,
            reserve: bottomReserve(doc, win),
            cols,
            cards: first.children.length,
            gap,
        })

        for (const board of doc.querySelectorAll('[data-viz-board][data-viz-own]')) {
            if (h === null) {
                board.style.removeProperty('--viz-h')
            } else {
                board.style.setProperty('--viz-h', `${h}px`)
            }
        }

        return h
    }

    let pending = 0
    win.addEventListener('resize', () => {
        win.cancelAnimationFrame(pending)
        pending = win.requestAnimationFrame(measure)
    })

    return measure()
}
