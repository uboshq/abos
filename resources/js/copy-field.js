/**
 * ⭐ একটা ঘরের লেখা কপি — লগইনের আমন্ত্রণের লিংক (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১খ; [[UserController::makeInvite()]])।
 *
 * বোতামে `x-data="copyField"`, `data-copy-from="<ঘরের id>"`, `@click="copy"`।
 * ⓘ কপি না গেলে (অনিরাপদ সংযোগ, অনুমতি নেই) ঘরের লেখাটা বাছাই হয়ে থাকে — মানুষ নিজে Ctrl+C দিতে পারেন; "কপি হয়েছে"
 *   কেবল সত্যি গেলে (signinCodes-এর একই নিয়ম: মিথ্যা খবর নয়)।
 */
export function copyField () {
    return {
        copied: false,

        source () {
            return document.getElementById(String(this.$el.dataset.copyFrom ?? ''))
        },

        copy () {
            const box = this.source()

            if (! box) return

            if (! navigator.clipboard) {
                box.select()

                return
            }

            navigator.clipboard.writeText(String(box.value ?? '')).then(() => {
                this.copied = true
            }).catch(() => {
                box.select()
            })
        },
    }
}
