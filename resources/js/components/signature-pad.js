/*
 * ⭐ সার্ভিস S6 ধাপ ৩ — সাইটে গ্রাহকের সই ([[field/show.blade.php]])।
 *
 * ⓘ ক্যানভাসে আঙুল/মাউস দিয়ে আঁকা; প্রতিটা দাগ শেষে ছবিটা PNG হয়ে লুকানো ঘরে বসে (`$refs.out`)।
 * ⓘ খালি থাকলে ঘরটাও খালি — সার্ভার তখন "সই লাগবে" বলে ([[FieldService::finish()]])।
 * ⛔ CSP-Alpine: কেবল কম্পোনেন্টের নিজের ফাংশন; পর্দায় `x-on:pointerdown="down"` এভাবেই ডাকা।
 */
export function signaturePad() {
    return {
        drawing: false,
        signed: false,

        init() {
            this.fit()
        },

        // ⓘ ক্যানভাসের আসল পিক্সেল = দেখানো মাপ × পর্দার ঘনত্ব, নইলে দাগ ঝাপসা
        fit() {
            const canvas = this.$refs.pad
            if (!canvas) return
            const ratio = window.devicePixelRatio || 1
            canvas.width = canvas.clientWidth * ratio
            canvas.height = canvas.clientHeight * ratio
            const ctx = canvas.getContext('2d')
            ctx.scale(ratio, ratio)
            ctx.lineWidth = 2.2
            ctx.lineCap = 'round'
            ctx.lineJoin = 'round'
            ctx.strokeStyle = '#0f172a'
        },

        point(event) {
            const box = this.$refs.pad.getBoundingClientRect()
            return { x: event.clientX - box.left, y: event.clientY - box.top }
        },

        down(event) {
            event.preventDefault()
            this.$refs.pad.setPointerCapture?.(event.pointerId)
            const p = this.point(event)
            const ctx = this.$refs.pad.getContext('2d')
            ctx.beginPath()
            ctx.moveTo(p.x, p.y)
            this.drawing = true
        },

        move(event) {
            if (!this.drawing) return
            event.preventDefault()
            const p = this.point(event)
            const ctx = this.$refs.pad.getContext('2d')
            ctx.lineTo(p.x, p.y)
            ctx.stroke()
            this.signed = true
        },

        up() {
            if (!this.drawing) return
            this.drawing = false
            if (this.signed) this.$refs.out.value = this.$refs.pad.toDataURL('image/png')
        },

        clear() {
            const canvas = this.$refs.pad
            canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height)
            this.signed = false
            this.$refs.out.value = ''
        },
    }
}

/*
 * ⓘ "পৌঁছেছি"-র সঙ্গে ফোনের অবস্থান (ইচ্ছা হলে) — দিলে মানচিত্রের লিংক ঠিক জায়গায় যায়।
 * ⓘ অনুমতি না দিলে বা না পেলে চুপচাপ খালি থাকে; পৌঁছানো তবু লেখা হয়।
 */
export function sharePlace() {
    return {
        asking: false,

        locate() {
            if (!navigator.geolocation) return
            this.asking = true
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.$refs.lat.value = pos.coords.latitude.toFixed(7)
                    this.$refs.lng.value = pos.coords.longitude.toFixed(7)
                    this.asking = false
                },
                () => {
                    this.asking = false
                },
                { enableHighAccuracy: true, timeout: 8000 },
            )
        },
    }
}
