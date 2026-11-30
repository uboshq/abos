<?php

declare(strict_types=1);

/*
 * Apps — Odoo 17 (Enterprise) — সাদা ৪৬px বার, বেগুনি #714b67 কেবল "নতুন" আর খোঁজার চিপে, টিল #017e84 লিংক ও অঙ্কে, ৪px কোণ।
 *
 * ⭐ ৩০ নভেম্বর ২০২৬ (মালিক: "অরিজিনালে যা যা আছে 100% তাই তাই নেবা"; সাদা বার — কো-অর্ডিনেটরের রায়, Odoo-র নিজের 17.0
 * ডকসের ছবি): আগে বেগুনি বার ছিল (Community / Odoo 16)। মাপ `NEXUS ERP/design-references/looks/odoo-17/CHECKLIST.md` —
 * ধূসরের ধাপ Enterprise-এর (#f9fafb পাতা, #e7e9ed ধূসর বোতাম — ডকসের ছবিতে মাপা), কোণ ৪px আর লেখা ১৪px Odoo-র নিজের
 * SCSS থেকে (`primary_variables.scss`)।
 *
 * ── এই ফাইলটা কী, আর কেন CSS নয় ─────────────────────────────────────
 * থিম ইঞ্জিনের ধাপ ১: রূপ **ডাটায়**, CSS ফাইলে নয়। আজ পর্যন্ত দশটা
 * রূপের টোকেন `resources/css/themes.css`-এ `[data-ui='x']` ব্লক হয়ে
 * ছিল, আর তার ফল ছিল দুইটা:
 *
 *   · পাতায় **দশটা রূপেরই** টোকেন নামত — যিনি Navy চালান তিনিও
 *     Odoo, Fiori, Linear সবার রং ডাউনলোড করতেন
 *   · নতুন রূপ মানে CSS ফাইলে হাতে আরেকটা ব্লক, আর ভুল টোকেনের নাম
 *     নীরবে কিছুই করত না
 *
 * ডাটায় এলে সংকলক কেবল চলতি রূপটা পাঠাতে পারে, আর স্কিমা ভুল নামটা
 * সেভের সময়েই ফেরাতে পারে।
 *
 * ── মানগুলো হাতে টোকা হয়নি ──────────────────────────────────────────
 * `themes.css` পড়ে যন্ত্র দিয়ে বের করা, কারণ প্ল্যানের শর্ত হলো
 * **একটাও পিক্সেল নড়বে না**। দশটা রূপে দুই হাজারের বেশি মান; হাতে
 * টুকলে একটা ভুল হেক্স কেউ ধরতে পারত না।
 *
 * `LooksMatchTheStylesheetTest` দুই দিক মিলিয়ে দেখে — এই ফাইল আর
 * স্টাইলশিট আলাদা কিছু বললে সেটা ভাঙে।
 */

return [
    'light' => [
        '--color-avatar' => '#875a7b',
        '--color-avatar-ink' => '#ffffff',
        '--color-badge-danger-bg' => '#d44c59',
        '--color-badge-danger-ink' => '#ffffff',
        '--color-badge-pending-bg' => '#e99d00',
        '--color-badge-pending-ink' => '#1f2937',
        '--color-badge-success-bg' => '#28a745',
        '--color-badge-success-ink' => '#ffffff',
        '--color-badge-warning-bg' => '#e99d00',
        '--color-badge-warning-ink' => '#1f2937',
        '--color-border' => '#d8dadd',
        '--color-border-strong' => '#9a9ca5',
        '--color-cell-line' => 'transparent',
        '--color-footer' => '#ffffff',
        '--color-footer-border' => '#d8dadd',
        '--color-footer-ink' => '#5f636f',
        '--color-ink' => '#111827',
        '--color-ink-body' => '#374151',
        '--color-ink-muted' => '#5f636f',
        '--color-link' => '#017e84',
        '--color-sidebar' => '#ffffff',
        '--color-sidebar-active' => '#017e84',
        '--color-sidebar-border' => '#d8dadd',
        '--color-sidebar-hover' => '#f9fafb',
        '--color-sidebar-icon' => '#374151',
        '--color-sidebar-panel' => '#ffffff',
        '--color-state-on' => '#28a745',
        '--color-surface-app' => '#f9fafb',
        '--color-surface-card' => '#ffffff',
        '--color-surface-hover' => '#f9fafb',
        '--color-surface-muted' => '#f9fafb',
        '--color-surface-selected' => '#e6f2f3',
        '--color-surface-sunken' => '#f9fafb',
        '--color-table-head' => '#fafafb',
        '--color-table-head-ink' => '#111827',
        '--color-toolbar' => '#ffffff',
        '--color-topbar' => '#ffffff',
        '--color-topbar-border' => '#d8dadd',
        '--color-topbar-field' => '#ffffff',
        '--color-topbar-hover' => '#e7e9ed',
        '--color-topbar-ink' => '#374151',
        '--color-topbar-ink-muted' => '#5f636f',
        '--color-topnav' => '#ffffff',
        '--color-topnav-border' => '#d8dadd',
        '--color-topnav-hover' => '#e7e9ed',
        '--color-topnav-ink' => '#111827',
        '--color-topnav-ink-muted' => '#374151',
        '--color-topnav-selected' => '#e7e9ed',
        '--font-size-table' => '14px',
        '--grid-pad-x' => '10px',
        '--grid-pad-y' => '8px',
        '--grid-pad-y-head' => '8px',
        '--radius-badge' => '10px',
        '--radius-card' => '4px',
        '--radius-field' => '4px',
        '--radius-pill' => '10px',
        '--row-height' => '40px',
        '--row-height-dense' => '33px',
        '--spacing-header' => '46px',
        '--table-head-spacing' => '0',
        '--table-head-transform' => 'none',
        '--topbar-control-h' => '31px',
        '--topbar-label' => 'none',
    ],

    /*
     * গাঢ় থিমে এই রূপের নিজের মান।
     *
     * খালি থাকলে রূপটা গাঢ় থিমের সাধারণ মানই নেয়। আজ দশটারই
     * নিজের গাঢ় রূপ আছে — SAP Horizon Dark, Fluent 2 Dark ও
     * Salesforce Dark-এর নিজের ধাপ ধরে।
     */
    'dark' => [
        '--color-border' => '#39323a',
        '--color-border-strong' => '#4c424d',
        '--color-cell-line' => '#39323a',
        '--color-footer' => '#1b171a',
        '--color-footer-border' => '#39323a',
        '--color-footer-ink' => '#b0a4ae',
        '--color-ink' => '#e9e4e9',
        '--color-ink-body' => '#e9e4e9',
        '--color-ink-muted' => '#b0a4ae',
        '--color-link' => '#4fbdc2',
        '--color-row-alt' => '#201c20',
        '--color-sidebar' => '#171316',
        '--color-sidebar-active' => '#714b67',
        '--color-sidebar-border' => '#39323a',
        '--color-sidebar-icon' => '#b0a4ae',
        '--color-sidebar-panel' => '#201c20',
        '--color-surface-app' => '#1b171a',
        '--color-surface-card' => '#242024',
        '--color-surface-hover' => '#2d272d',
        '--color-surface-muted' => '#201c20',
        '--color-surface-selected' => '#332931',
        '--color-surface-sunken' => '#201c20',
        '--color-table-head' => '#201c20',
        '--color-table-head-ink' => '#b0a4ae',
        '--color-toolbar' => '#242024',
        '--color-topbar' => '#1f2937',
        '--color-topbar-border' => '#39323a',
        '--color-topbar-field' => '#2d272d',
        '--color-topbar-hover' => '#2d272d',
        '--color-topbar-ink' => '#ffffff',
        '--color-topbar-ink-muted' => '#b0a4ae',
        '--color-topnav' => '#242024',
        '--color-topnav-border' => '#39323a',
        '--color-topnav-hover' => '#2d272d',
        '--color-topnav-ink' => '#e9e4e9',
        '--color-topnav-ink-muted' => '#b0a4ae',
        '--color-topnav-selected' => '#332931',
    ],
];
