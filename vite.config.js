import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

/*
 * ⭐ ১৯২০-এর এক মাপ (মালিক, ২৮ নভেম্বর ২০২৬): ABOS-এর পাতা সবসময় ১৯২০ চওড়ায় সাজানো, জুমে পুরোটা একসাথে বড়-ছোট হয়, কিছু ভাঙে না।
 * পাতা `zoom` পায় (layouts/app-এর ছোট স্ক্রিপ্ট), কিন্তু vh/vw আসল জানালা মাপে — তাই বানানো CSS-এর প্রতিটা vh/vw এখানে
 * `calc(N * var(--fit-vh, 1vh))` হয়। ভেরিয়েবল না থাকলে (বাকি পাতা, নকল রূপ, ফোন) হুবহু আগের মান — কিছুই বদলায় না।
 */
const UNIT = /(^|[^\w.-])(-?\d*\.?\d+)(d|s|l)?(vh|vw)\b/g;
const fitUnits = {
    postcssPlugin: 'abos-fit-units',
    Declaration(d) {
        // ⓘ একবারই: বদলানো মানে "1dvh" থাকে, আর postcss বদলানো ঘর আবার ঘোরে — পাহারা ছাড়া অসীম লুপ
        if (d.prop.startsWith('--fit-') || d.value.includes('var(--fit-') || ! /\d(d|s|l)?v[hw]\b/.test(d.value)) return;
        d.value = d.value.replace(UNIT, (m, pre, n, kind, unit) => pre + 'calc(' + n + ' * var(--fit-' + unit + ', 1' + (kind || '') + unit + '))');
    },
};

export default defineConfig({
    plugins: [
        laravel({
            // ⭐ CSS ভাগ করা — সবার base.css + app.css, মাঝে কেবল নিজের রূপ আর নিজের পাতা ([[PageCss]]; abos-b1, ২৮ নভেম্বর ২০২৬)।
            //   ⛔ এখানে নতুন CSS যোগ করলে PageCss-এও নাম লিখুন — EveryPageCssIsBuiltTest দুটো তালিকা মেলায়।
            input: [
                'resources/css/base.css',
                'resources/css/abos-look.css', 'resources/css/glass-look.css', 'resources/css/material-look.css', 'resources/css/blue-look.css', 'resources/css/navy-look.css', 'resources/css/fiori-look.css', 'resources/css/dynamic-look.css',
                'resources/css/pages/counter.css', 'resources/css/copilot-page.css', 'resources/css/trade-voucher.css', 'resources/css/pages/journal.css', 'resources/css/signin-glass.css', 'resources/css/pages/pos.css', 'resources/css/pages/purchase-counter.css', 'resources/css/pages/price-change.css',
                'resources/css/app.css',
                'resources/js/app.js', 'resources/js/counter-app.js', 'resources/js/messenger-page.js', 'resources/js/meeting-page.js', 'resources/js/mail-page.js', 'resources/js/mail-admin.js', 'resources/js/mail-badge.js'],
            refresh: true,
            // ফন্ট প্লাগিন সরানো হয়েছে: এটা Bunny থেকে Instrument Sans নামাত,
            // যা আমাদের ব্র্যান্ড ফন্ট নয় এবং বাংলা অক্ষরও নেই। Poppins ও
            // Hind Siliguri public/fonts-এ নিজেদের সার্ভারে রাখা (সেকশন ১৭.৪)।
        }),
        tailwindcss(),
    ],
    // ⓘ postcss ধাপে (vite:css), তাই ফাইলের নামের hash রূপান্তরের পরের লেখা ধরে — আগে generateBundle-এ করায় নাম একই থেকে লেখা বদলাত,
    // আর Cloudflare পুরনো লেখাটা একই নামে দিত (ডেমোতে দেখা, ২৮ নভেম্বর)
    css: { postcss: { plugins: [fitUnits] } },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
