// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { quickAdd } from './forms.js'

/*
 * ⭐ পণ্যের ফর্মের "+" — নতুন ব্র্যান্ড/শ্রেণি ফর্ম না ছেড়ে (রিটেইল ম্যানেজমেন্ট, নমুনা ২ পর্দা ৪; ১২ ডিসেম্বর ২০২৬)।
 * ⛔ নাম ছাড়া যায় না; সার্ভারের ভুল (নকল নাম) নিজের ভাষাতেই দেখায়; সফল হলে বাছাইয়ে নতুন সারি বসে আর বাছা থাকে।
 */
describe('quickAdd', () => {
    afterEach(() => {
        vi.restoreAllMocks()
        document.body.innerHTML = ''
    })

    const box = () => quickAdd({ url: '/master-data/brands', target: 'brand_id', csrf: 't', failed: 'FAILED', required: 'NAME' })

    it('asks for the English name before sending anything', async () => {
        const sent = vi.spyOn(globalThis, 'fetch')
        const add = box()

        await add.save()

        expect(add.error).toBe('NAME')
        expect(sent).not.toHaveBeenCalled()
    })

    it('puts the new row into the select, chosen, and closes', async () => {
        document.body.innerHTML = '<input type="hidden" name="_branch" value="B-1"><select id="brand_id"><option value="">-</option></select>'
        const changed = vi.fn()
        document.getElementById('brand_id').addEventListener('change', changed)
        vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: true, json: async () => ({ id: 42, name: 'Walton' }) })
        const add = box()
        add.open = true
        add.nameEn = '  Walton '

        await add.save()

        const select = document.getElementById('brand_id')
        expect(select.value).toBe('42')
        expect(select.selectedOptions[0].textContent).toBe('Walton')
        expect(changed).toHaveBeenCalledOnce()
        expect(add.open).toBe(false)
        expect(add.nameEn).toBe('')
        expect(JSON.parse(globalThis.fetch.mock.calls[0][1].body)).toEqual({ _branch: 'B-1', name_en: 'Walton', name_bn: '' })
    })

    it('shows the server\'s own reason and keeps the box open', async () => {
        vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: false, json: async () => ({ errors: { name_en: ['Walton already exists'] } }) })
        const add = box()
        add.open = true
        add.nameEn = 'Walton'

        await add.save()

        expect(add.error).toBe('Walton already exists')
        expect(add.open).toBe(true)
        expect(add.busy).toBe(false)
    })

    it('says it failed when the network does', async () => {
        vi.spyOn(globalThis, 'fetch').mockRejectedValue(new Error('offline'))
        const add = box()
        add.nameEn = 'Walton'

        await add.save()

        expect(add.error).toBe('FAILED')
    })
})
