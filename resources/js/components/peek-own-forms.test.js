// @vitest-environment happy-dom
//
// ⭐ পিকের পাতা নিজের ফর্মে জমা দেয় (মালিক, ১৪ ডিসেম্বর ২০২৬: প্রিন্সিপালের খতিয়ানে তারিখ বাছা যাচ্ছিল না)।
// ⛔ পাহারা: পেছনের পাতায় যে id আছে, পিকে সেটা আর ঐ id-ধরা ঘর — দুইটাই নতুন নামে; যে id নেই সেটা অক্ষত;
//   ঠিকানা-ছাড়া GET ফর্ম পিক করা পাতার ঠিকানায় (প্রশ্ন বাদে); POST বা ঠিকানা-ওয়ালা ফর্ম অক্ষত।
import { describe, expect, it } from 'vitest'
import { peekOwnsItsForms } from './shell.js'

function fragment (html) {
    const t = document.createElement('template')
    t.innerHTML = html

    return t.content
}

describe('peekOwnsItsForms', () => {
    it('renames the clashing list-form and every field bound to it, and points the form at the peeked page', () => {
        document.body.innerHTML = '<form id="list-form" method="GET"></form>'
        const root = fragment(`
            <form id="list-form" method="GET"></form>
            <div id="only-here" data-form="list-form"><input form="list-form" name="from"></div>
            <label for="list-form">x</label>
            <form method="POST"></form>
            <form method="GET" action="/elsewhere"></form>`)

        peekOwnsItsForms(root, 'https://erp.test/suppliers/43?tab=ledger#x')

        const forms = root.querySelectorAll('form')
        expect(forms[0].id).toBe('peek-list-form')
        expect(forms[0].getAttribute('action')).toBe('https://erp.test/suppliers/43')
        expect(root.querySelector('input[name="from"]').getAttribute('form')).toBe('peek-list-form')
        expect(root.querySelector('[data-form]').getAttribute('data-form')).toBe('peek-list-form')
        expect(root.querySelector('label').getAttribute('for')).toBe('peek-list-form')
        expect(root.querySelector('#only-here')).not.toBeNull()
        expect(forms[1].hasAttribute('action')).toBe(false)
        expect(forms[2].getAttribute('action')).toBe('/elsewhere')
    })

    it('leaves a fragment alone when nothing clashes', () => {
        document.body.innerHTML = '<main></main>'
        const root = fragment('<form id="list-form"><input form="list-form" name="q"></form>')

        peekOwnsItsForms(root, '/suppliers/9')

        expect(root.querySelector('form').id).toBe('list-form')
        expect(root.querySelector('input').getAttribute('form')).toBe('list-form')
        expect(root.querySelector('form').getAttribute('action')).toMatch(/\/suppliers\/9$/)
    })
})
