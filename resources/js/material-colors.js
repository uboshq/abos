/**
 * ⭐ Material রূপের রঙের ধাঁচ — চাপলে `<html data-m3-color>` বদলায় (পুরো পাতার রং সাথে সাথে), আর সার্ভারে জমা
 * (মালিক, ৩ ডিসেম্বর ২০২৬; [[shell/material-colors]])। ⓘ CSP-র Alpine — হাতলে কেবল একটা পদ্ধতির নাম।
 */
export default function materialColors() {
    return {
        pickRail(event) {
            const button = event.currentTarget;
            const mode = button.dataset.m3RailMode;
            document.documentElement.setAttribute('data-m3-rail', mode);
            this.$root.querySelectorAll('[data-m3-rail-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            this.send({ rail: mode });
        },
        send(values) {
            const body = new FormData();
            body.set('_token', document.querySelector('input[name=_token]')?.value || '');
            Object.entries(values).forEach(([k, v]) => body.set(k, v));
            fetch(this.$root.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } }).catch(() => {});
        },
        pick(event) {
            const button = event.currentTarget;
            const name = button.dataset.m3Swatch;
            document.documentElement.setAttribute('data-m3-color', name);
            this.$root.querySelectorAll('[data-m3-swatch]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            const body = new FormData();
            body.set('_token', document.querySelector('input[name=_token]')?.value || '');
            body.set('m3', name);
            fetch(this.$root.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } }).catch(() => {});
        },
    };
}
