/**
 * ⭐ Material রূপের রঙের ধাঁচ — চাপলে `<html data-m3-color>` বদলায় (পুরো পাতার রং সাথে সাথে), আর সার্ভারে জমা
 * (মালিক, ৩ ডিসেম্বর ২০২৬; [[shell/material-colors]])। ⓘ CSP-র Alpine — হাতলে কেবল একটা পদ্ধতির নাম।
 */
export default function materialColors() {
    return {
        pick(event) {
            const button = event.currentTarget;
            const name = button.dataset.m3Swatch;
            document.documentElement.setAttribute('data-m3-color', name);
            this.$root.querySelectorAll('[data-m3-swatch]').forEach((b) => b.setAttribute('aria-checked', String(b === button)));
            const body = new FormData();
            body.set('_token', document.querySelector('input[name=_token]')?.value || '');
            body.set('m3', name);
            fetch(this.$root.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' } }).catch(() => {});
        },
    };
}
