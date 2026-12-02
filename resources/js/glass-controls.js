/**
 * ⭐ লিকুইড গ্লাসের নিয়ন্ত্রণ — ছবি, স্বচ্ছতা (--ga), চকচকে (--gs), ঝাপসা (--gb), বাঁকানো আলো (লেন্সের scale) আর তিন ধাঁচ
 * (মালিক, ২ ডিসেম্বর ২০২৬; [[shell/glass-controls]])। বদল সাথে সাথে `<html>`-এ, আর আধা সেকেন্ড থেমে সার্ভারে জমা।
 * ⓘ CSP-র Alpine — প্রতিটা কাজ এক একটা পদ্ধতি, হাতলে লম্বা কথা নেই।
 */
export default function glassControls() {
    return {
        timer: null,
        pending: {},

        set(key, value) {
            if (key === 'lens') {
                document.getElementById('abos-lens-map')?.setAttribute('scale', String(value));
            } else {
                document.documentElement.style.setProperty(`--${key}`, key === 'gb' ? `${value}px` : String(value));
            }
            const slider = this.$root.querySelector(`input[name="${key}"]`);
            if (slider) slider.value = value;
        },
        slide(event) {
            this.set(event.target.name, event.target.value);
            this.save({ [event.target.name]: event.target.value }, false);
        },
        preset(event) {
            const d = event.currentTarget.dataset;
            const values = { ga: d.ga, gs: d.gs, gb: d.gb, lens: d.lens };
            Object.entries(values).forEach(([k, v]) => this.set(k, v));
            this.save(values, true);
        },
        pickWall(event) {
            const button = event.currentTarget;
            document.querySelector('[data-glass-wall]')?.style.setProperty('--glass-wall-url', `url('${button.dataset.src}')`);
            document.documentElement.toggleAttribute('data-glass-light', button.dataset.light === '1');
            this.$root.querySelectorAll('[data-wall]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            this.save({ wall: button.dataset.wall }, true);
        },
        save(values, now) {
            clearTimeout(this.timer);
            this.pending = { ...this.pending, ...values };
            const send = () => {
                const body = new FormData();
                body.set('_token', document.querySelector('input[name=_token]')?.value || '');
                Object.entries(this.pending).forEach(([k, v]) => body.set(k, v));
                this.pending = {};
                fetch(this.$root.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } }).catch(() => {});
            };
            if (now) send();
            else this.timer = setTimeout(send, 500);
        },
    };
}
