/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড ([[CardScanController]], [[CardReader]])।
 *
 * ⛔ লেখা পড়ে ব্যবহারকারীর ব্রাউজার, নিজের সার্ভারের tesseract.js দিয়ে — পথ আর ভাষা দলিল-স্ক্যানের একই নিয়মে ([[document-scan.js]])।
 * ⓘ সার্ভার ঘর প্রস্তাব করে; মানুষের লেখা ঘর মোছে না (খালি ঘরেই বসায়)।
 */
import { fillField, hasSimd, languages, ocrPaths } from './document-scan.js'

export default function cardScan () {
    return {
        busy: false,
        status: '',
        failed: false,
        twins: [],
        why: {},

        async read (event) {
            const file = event?.target?.files?.[0]
            const engine = globalThis.Tesseract

            if (!file || !engine || this.busy) {
                return
            }

            const data = this.$el.dataset
            this.busy = true
            this.failed = false
            this.status = data.wordReading

            let worker = null

            try {
                const paths = ocrPaths(data.ocrBase, globalThis.location.origin, hasSimd())
                worker = await engine.createWorker(languages(data.ocrLanguages), 1, paths)
                const result = await worker.recognize(file)
                this.$refs.text.value = result.data.text.trim()
                this.status = data.wordDone
                await this.suggest()
            } catch {
                this.failed = true
                this.status = data.wordFailed
            } finally {
                if (worker) {
                    await worker.terminate()
                }

                this.busy = false
            }
        },

        async suggest () {
            const data = this.$el.dataset
            const text = this.$refs.text.value

            if (!text.trim()) {
                return
            }

            const branch = this.$el.querySelector('[name="branch_id"]')
            const response = await fetch(data.readUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': data.csrf },
                body: JSON.stringify({ text, branch_id: branch ? branch.value : null }),
                credentials: 'same-origin',
            })

            if (!response.ok) {
                return
            }

            const answer = await response.json()

            for (const [key, value] of Object.entries(answer.fields || {})) {
                const input = this.$el.querySelector(`[data-card-field="${key}"]`)

                if (input && !input.value && value) {
                    fillField(input, value)
                }
            }

            this.why = answer.why || {}
            this.twins = answer.twins || []

            for (const [key, reason] of Object.entries(this.why)) {
                const note = this.$el.querySelector(`[data-card-why="${key}"]`)

                if (note) {
                    note.textContent = reason
                }
            }
        },

        get hasTwins () {
            return this.twins.length > 0
        },
    }
}
