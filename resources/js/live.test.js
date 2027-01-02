// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import Alpine from '@alpinejs/csp'
import morph from '@alpinejs/morph'
import { EVERY_MS, isBeingWorkedOn, isFresh, isSafeToPlace, isTouched, placeFresh, rememberTyping } from './live.js'

Alpine.plugin(morph)

// ⭐ রিয়েল-টাইম সিঙ্ক — খোলা পাতা কখন নতুন তথ্য আনবে (মালিক, ১০ অক্টোবর ২০২৬)
describe('isFresh', () => {
    it('says so only when the company wrote after the page was drawn', () => {
        expect(isFresh('1000', 1001)).toBe(true)
        expect(isFresh('1000', 1000)).toBe(false)
        expect(isFresh('1000', 999)).toBe(false)
    })

    it('a company nobody has written to yet is not news', () => {
        expect(isFresh('0', 0)).toBe(false)
        expect(isFresh(undefined, undefined)).toBe(false)
    })
})

// ⭐ মালিক, ১১ অক্টোবর ২০২৬: "10 second e koro"
it('asks every ten seconds', () => {
    expect(EVERY_MS).toBe(10000)
})

/**
 * ⓘ Alpine.morph-এর বদলে একটা সরল নকল: প্রতিটা উপাদান-জোড়ায় `updating` ডাকে, skip না হলে লেখা আর মান নতুনটায় বদলায়।
 * আসল morph-এর হুকের চুক্তি একই — (from, to, childrenOnly, skip)।
 */
function fakeMorph (from, to, options) {
    const walk = (a, b) => {
        let skipped = false
        options.updating(a, b, false, () => { skipped = true })
        if (skipped) return
        if (a.children.length === 0) {
            a.textContent = b.textContent
            if ('value' in a && 'value' in b) a.value = b.value
            return
        }
        Array.from(a.children).forEach((child, i) => {
            if (b.children[i]) walk(child, b.children[i])
        })
    }
    walk(from, to)
}

function page (html) {
    return new DOMParser().parseFromString(html, 'text/html')
}

// ⭐ মালিক: "ze infota update hoyeche seta sei jaygay auto bosbe keu ter pabena"
describe('placeFresh', () => {
    it('puts the new figures in place, in the main part, the footer and the topbar counts', () => {
        const doc = page('<main id="main"><p id="due">১,০০০</p></main><footer data-footer><span>পুরনো</span></footer><a data-live="approvals"><span>২</span></a>')
        const fresh = page('<main id="main"><p id="due">৫,০০০</p></main><footer data-footer><span>নতুন</span></footer><a data-live="approvals"><span>৩</span></a>')

        expect(placeFresh(doc, fresh, fakeMorph)).toBe(3)
        expect(doc.querySelector('#due').textContent).toBe('৫,০০০')
        expect(doc.querySelector('footer span').textContent).toBe('নতুন')
        expect(doc.querySelector('[data-live="approvals"] span').textContent).toBe('৩')
    })

    it('leaves a page that fetches its own data (the messenger) alone, but still updates the footer', () => {
        const doc = page('<main id="main"><div data-live-off><p id="chat">open chat</p></div></main><footer data-footer><span>পুরনো</span></footer>')
        const fresh = page('<main id="main"><div data-live-off><p id="chat"></p></div></main><footer data-footer><span>নতুন</span></footer>')

        expect(placeFresh(doc, fresh, fakeMorph)).toBe(1)
        expect(doc.querySelector('#chat').textContent).toBe('open chat')
        expect(doc.querySelector('footer span').textContent).toBe('নতুন')
    })

    it('never touches a box the person is typing in, and still updates the rest of the form', () => {
        const doc = page('<main id="main"><form><input id="qty" value="10"><span id="stock">৫০</span></form></main>')
        const fresh = page('<main id="main"><form><input id="qty" value=""><span id="stock">৪০</span></form></main>')
        const qty = doc.querySelector('#qty')
        qty.value = '12'
        qty.dataset.liveTouched = '1'

        placeFresh(doc, fresh, fakeMorph)

        expect(doc.querySelector('#qty').value).toBe('12')
        expect(doc.querySelector('#stock').textContent).toBe('৪০')
    })

    it('matches topbar counts by name, so a missing icon does not shift the others', () => {
        const doc = page('<a data-live="approvals"><span>১</span></a><a data-live="signed-unposted"><span>১</span></a>')
        const fresh = page('<a data-live="signed-unposted"><span>৪</span></a>')

        placeFresh(doc, fresh, fakeMorph)

        expect(doc.querySelector('[data-live="approvals"] span').textContent).toBe('১')
        expect(doc.querySelector('[data-live="signed-unposted"] span').textContent).toBe('৪')
    })
})

/**
 * ⛔ a6, ২৩ অক্টোবর ২০২৬: আদায়ের "সইয়ে পাঠান"-এর সারাংশ-পপ-আপ খোলার দেড় সেকেন্ড পরে বন্ধ আর খালি — দশ সেকেন্ডের
 * নতুন পাতায় পপ-আপটা বন্ধ, আর morph সেটাই বসাত। ⓘ নকল নয়, আসল Alpine.morph — `open` খুলে নেওয়াটা আসলটাই করে।
 */
it('leaves an open popup open with what it shows, and still updates the page around it', () => {
    document.body.innerHTML = '<main id="main"><p id="due">১,০০০</p><dialog data-confirm-overview-dialog><div data-confirm-overview-body>খাতায় যা যাবে</div></dialog></main>'
    document.querySelector('dialog').setAttribute('open', '')
    const fresh = page('<main id="main"><p id="due">৫,০০০</p><dialog data-confirm-overview-dialog><div data-confirm-overview-body></div></dialog></main>')

    placeFresh(document, fresh, (from, to, options) => Alpine.morph(from, to, options))

    expect(document.querySelector('dialog').open).toBe(true)
    expect(document.querySelector('[data-confirm-overview-body]').textContent).toBe('খাতায় যা যাবে')
    expect(document.querySelector('#due').textContent).toBe('৫,০০০')
})

/**
 * ⛔ a6, ২৪ অক্টোবর ২০২৬, আসল ব্রাউজারে মাপা: খরচের ভাউচারে হাতে খোলা ভাঁজ দশ সেকেন্ডে বন্ধ হত। ভাঁজ মানুষের, ভিতরের লেখা
 * সার্ভারের — খোলা থাকে খোলা, বন্ধ থাকে বন্ধ, লেখা নতুন হয়। ⓘ আসল Alpine.morph।
 */
it('keeps a fold the person opened or shut as it is, and still updates what is inside', () => {
    document.body.innerHTML = '<main id="main"><details id="opened"><summary>কর</summary><p>পুরনো</p></details><details id="shut" open><summary>নোট</summary><p>পুরনো</p></details></main>'
    document.querySelector('#opened').open = true
    document.querySelector('#shut').open = false
    const fresh = page('<main id="main"><details id="opened"><summary>কর</summary><p>নতুন</p></details><details id="shut" open><summary>নোট</summary><p>নতুন</p></details></main>')

    placeFresh(document, fresh, (from, to, options) => Alpine.morph(from, to, options))

    expect(document.querySelector('#opened').open).toBe(true)
    expect(document.querySelector('#shut').open).toBe(false)
    expect(document.querySelector('#opened p').textContent).toBe('নতুন')
    expect(document.querySelector('#shut p').textContent).toBe('নতুন')
})

/**
 * ⛔ মালিক, ৮ নভেম্বর ২০২৬ (live): আদায়ে গ্রাহক বাছার পর "হুট করে আবার ডিসিলেক্ট হয়ে যাচ্ছে … টাকাগুলা জমাই নেওয়া যাচ্ছে
 * না"। বাছা নাম আর টাকার লুকানো অঙ্ক Alpine বসায়, মানুষ টাইপ করেন না — দশ সেকেন্ডের নতুন পাতা ওগুলো খালি করত।
 * ⓘ আসল পথে চিহ্ন: rememberTyping যে `change` শোনে, পক্ষ-বাছাই ঠিক সেটাই ছোড়ে ([[party-search.js]] pick())।
 */
it('keeps a sale or money form the person is working on whole, and the page around it stays still', () => {
    document.body.innerHTML = '<main id="main"><p id="due">১,০০০</p>'
        + '<form method="POST" id="money"><input type="hidden" name="customer_id" id="cust" value="1017">'
        + '<span id="picked">মেসার্স রায়ান এন্টারপ্রাইজ</span><input type="hidden" name="amount" id="amt" value="34000"></form>'
        + '<form method="GET" id="filter"><input name="q" id="q" value=""><span id="count">৫টা</span></form></main>'
    const fresh = page('<main id="main"><p id="due">৫,০০০</p>'
        + '<form method="POST" id="money"><input type="hidden" name="customer_id" id="cust" value="">'
        + '<span id="picked">—</span><input type="hidden" name="amount" id="amt" value=""></form>'
        + '<form method="GET" id="filter"><input name="q" id="q" value=""><span id="count">৬টা</span></form></main>')
    rememberTyping(document)
    document.querySelector('#cust').dispatchEvent(new Event('change', { bubbles: true }))
    document.querySelector('#q').dispatchEvent(new Event('input', { bubbles: true }))

    placeFresh(document, fresh, fakeMorph)

    expect(document.querySelector('#picked').textContent).toBe('মেসার্স রায়ান এন্টারপ্রাইজ')
    expect(document.querySelector('#amt').value).toBe('34000')
    expect(document.querySelector('#cust').value).toBe('1017')
    // ⓘ ২ জানুয়ারি ২০২৭, মালিকের আদেশ: কাজ চলা পাতার চারপাশও নড়ে না ([[isBeingWorkedOn]])
    expect(document.querySelector('#due').textContent).toBe('১,০০০')
})

it('typing in a search form alone does not hold the page still', () => {
    document.body.innerHTML = '<main id="main"><form method="GET"><input name="q" id="q"><span id="count">৫টা</span></form></main>'
    const fresh = page('<main id="main"><form method="GET"><input name="q" id="q"><span id="count">৬টা</span></form></main>')
    rememberTyping(document)
    document.querySelector('#q').dispatchEvent(new Event('input', { bubbles: true }))

    placeFresh(document, fresh, fakeMorph)

    expect(document.querySelector('#count').textContent).toBe('৬টা')
})

it('an untouched entry form still takes the new page', () => {
    document.body.innerHTML = '<main id="main"><form method="POST"><span id="limit">১,০০০</span></form></main>'
    const fresh = page('<main id="main"><form method="POST"><span id="limit">২,০০০</span></form></main>')

    placeFresh(document, fresh, fakeMorph)

    expect(document.querySelector('#limit').textContent).toBe('২,০০০')
})

it('a button pressed in an entry form counts as work, in a search form it does not', () => {
    document.body.innerHTML = '<form method="POST" id="p"><button type="button">ফেরত আনুন</button></form><form method="GET" id="g"><button type="button">খুঁজুন</button></form>'
    rememberTyping(document)
    document.querySelectorAll('button').forEach((b) => b.click())

    expect(document.querySelector('#p').dataset.liveTouched).toBe('1')
    expect(document.querySelector('#g').dataset.liveTouched).toBeUndefined()
})

describe('isTouched', () => {
    it('is true for a box with focus or one changed by hand, never for plain text', () => {
        const doc = page('<input id="a"><input id="b"><span id="c">x</span>')
        const b = doc.querySelector('#b')
        b.dataset.liveTouched = '1'

        expect(isTouched(doc.querySelector('#a'), doc)).toBe(false)
        expect(isTouched(b, doc)).toBe(true)
        expect(isTouched(doc.querySelector('#c'), doc)).toBe(false)
    })
})

// ⛔ ৩০ ডিসেম্বর ২০২৬, আসল ব্রাউজারে: খসড়ার ফিতা থাকলে রিফ্রেশে কাউন্টারের কার্ট আর গ্রাহক মুছে যেত — আসল morph দিয়েই পরীক্ষা
describe('a form being worked on survives whatever the browser put beside it', () => {
    const FORM = (total) => `<form method="POST"><b id="cart">${total}</b></form>`
    const open = (inner) => {
        document.body.innerHTML = `<main id="main"><div>${inner}</div><p id="due">১,০০০</p></main>`
        const form = document.querySelector('form')
        form.dataset.liveTouched = '1'
        return form
    }
    const fresh = () => page(`<main id="main"><div>${FORM('0')}</div><p id="due">৫,০০০</p></main>`)

    it('keeps the form and the draft strip as they are', () => {
        const form = open(`<div data-draft-bar>আগের লেখা</div>${FORM('7,100')}`)

        expect(placeFresh(document, fresh(), Alpine.morph)).toBe(0)

        expect(document.querySelector('form')).toBe(form)
        expect(document.querySelectorAll('form')).toHaveLength(1)
        expect(document.querySelector('#cart').textContent).toBe('7,100')
        expect(form.previousElementSibling.hasAttribute('data-draft-bar')).toBe(true)
    })

    it('leaves the part alone when something unknown has moved the form', () => {
        const form = open(`<div class="note">x</div>${FORM('7,100')}`)

        expect(placeFresh(document, fresh(), Alpine.morph)).toBe(0)

        expect(document.querySelector('form')).toBe(form)
        expect(document.querySelector('#cart').textContent).toBe('7,100')
    })

    it('an untouched form beside the same thing holds nothing back', () => {
        const form = open(`<div class="note">x</div>${FORM('7,100')}`)
        delete form.dataset.liveTouched

        expect(isSafeToPlace(document.querySelector('main'), fresh().querySelector('main'))).toBe(true)
    })

    it('rows Alpine itself drew do not count as a shift', () => {
        const form = open(`<template></template><i>১</i><i>২</i>${FORM('7,100')}`)
        const rows = document.querySelectorAll('i')
        document.querySelector('template')._x_lastRenderedEl = rows[1]
        const next = page(`<main id="main"><div><template></template>${FORM('0')}</div><p id="due">৫,০০০</p></main>`)

        expect(isSafeToPlace(document.querySelector('main'), next.querySelector('main'))).toBe(true)
        expect(document.querySelector('form')).toBe(form)
    })
})

/**
 * ⛔ মালিক, ২ জানুয়ারি ২০২৭ (Adi + Managio): কাউন্টারে পণ্য তুলতে বা টাকা নিতে গেলেই পাতা নতুন হয়ে সব মুছে যাচ্ছিল।
 * কার্ট ফর্মের বাইরের মোড়কে; মজুদ বদলালে মোড়কের `x-data` বদলায়, আর Alpine সেটা নতুন করে খোলে। ⓘ আসল Alpine, আসল morph।
 */
describe('a page someone is working on stays still', () => {
    const counter = (stock, mark = '') => `<main id="main"><div ${mark} x-data="till({ stock: ${stock} })"><b id="cart" x-text="cart"></b>`
        + '<button type="button" id="add" x-on:click="add">+</button><form method="POST" id="bill"><input name="paid" id="paid"></form></div></main>'
        + `<a data-live="approvals"><span>${stock}</span></a>`
    const settle = () => new Promise((done) => setTimeout(done, 20))

    Alpine.data('till', ({ stock }) => ({ stock, cart: 0, add () { this.cart++ } }))

    it('a counter keeps its cart when the stock in its wrapper changes, and the topbar count still moves', async () => {
        document.body.innerHTML = counter(5, 'data-live-still')
        Alpine.start()
        await settle()
        document.querySelector('#add').click()
        document.querySelector('#add').click()
        await settle()

        placeFresh(document, page(counter(4, 'data-live-still')), Alpine.morph)
        await settle()

        expect(document.querySelector('#cart').textContent).toBe('2')
        expect(document.querySelector('[data-live] span').textContent).toBe('4')
    })

    it('a counter shell, a typed box outside any form, and a cursor in an entry form all count as work', () => {
        document.body.innerHTML = '<div data-counter-wrap><main id="main"></main></div>'
        expect(isBeingWorkedOn(document.querySelector('main'))).toBe(true)

        document.body.innerHTML = '<main id="main"><input id="qty"></main>'
        rememberTyping(document)
        expect(isBeingWorkedOn(document.querySelector('main'))).toBe(false)
        document.querySelector('#qty').dispatchEvent(new Event('input', { bubbles: true }))
        expect(isBeingWorkedOn(document.querySelector('main'))).toBe(true)

        document.body.innerHTML = '<main id="main"><form method="POST"><input id="amount"></form></main>'
        expect(isBeingWorkedOn(document.querySelector('main'))).toBe(false)
        document.querySelector('#amount').focus()
        expect(isBeingWorkedOn(document.querySelector('main'))).toBe(true)
    })

    it('a list nobody is working in still takes the new page', () => {
        document.body.innerHTML = '<main id="main"><p>১</p></main>'
        expect(placeFresh(document, page('<main id="main"><p>২</p></main>'), Alpine.morph)).toBe(1)
        expect(document.querySelector('p').textContent).toBe('২')
    })
})
