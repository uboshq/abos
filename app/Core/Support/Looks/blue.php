<?php

declare(strict_types=1);

/*
 * নীল প্যানেল — মালিকের নিজের নীল (১৮ নভেম্বর ২০২৬), ১.৩.৫ থেকে ডিফল্ট রূপ।
 *
 * ── রং কোথা থেকে ─────────────────────────────────────────────────────
 * মালিকের পাঠানো CRM-এর ছবি আর তাঁর অনুমোদিত নমুনা (claude.ai artifact BTey3zZ3nnwspGzPMDVfMd, সংস্করণ ৫)।
 * নমুনার `:root`-এর টোকেন হুবহু এখানে: ফ্রেম #14b8a6, রেল ও উপরের বার #0d9488, কাজের জায়গা #eef8f7,
 * সাদা কার্ড, কালি #152238, ফিকে কালি #5f6f8a, দাগ #e3e9f4, ব্র্যান্ড #0d9488 (অ্যাকসেন্ট `blue`-এর ৬০০)।
 * ⛔ মালিক Microsoft Fluent-এর গাঢ় নেভিতে রেগে গিয়েছিলেন — এই রংগুলো বদলানো চলবে না।
 *
 * ── কোণ ──────────────────────────────────────────────────────────────
 * "স্পষ্ট গোল": কার্ড ২২px, ঘর ১৪px (কার্ডের ভিতরে বসে, তাই ছোট — ভিতরের কোণ বাইরেরটার সমান হলে রেখা কাটে),
 * চিপ আর মেনুর সারি পুরো গোল। ভাসমান প্যানেলের গড়ন CSS-এ ([[resources/css/blue-look.css]]), কারণ ওটা টোকেন নয়।
 *
 * ── অবস্থার চার রং — প্রতিটার একটাই অর্থ ───────────────────────────────
 * লাল জরুরি · কমলা আজই · হলুদ এ সপ্তাহে · সবুজ ঠিক আছে; নীল সাধারণ তথ্য। পাশে সবসময় লেখার চিপ, রং একা নয়
 * ([[x-ui.status-chip]])। মানগুলো `tokens.css`-এও আছে (সব রূপের জন্য), এখানে নমুনার হুবহু।
 */

return [
    'light' => [
        '--color-border' => '#e3e9f4',
        '--color-border-strong' => '#c4e3df',
        '--color-cell-line' => 'transparent',
        '--color-ink' => '#152238',
        '--color-ink-body' => '#152238',
        '--color-ink-muted' => '#5f6f8a',
        '--color-link' => 'rgb(var(--accent-600))',

        // ⓘ রেল আর উপরের বার একই নীলে — নমুনার `.app{background:#0d9488}`; ফ্রেমের হালকা নীল CSS-এ পাতার জমিন
        '--color-sidebar' => 'rgb(var(--accent-chrome))',
        '--color-sidebar-active' => '#ffffff',
        '--color-sidebar-border' => 'rgb(var(--accent-chrome))',
        '--color-sidebar-hover' => 'rgb(255 255 255 / 0.14)',
        '--color-sidebar-icon' => '#d2f4ef',
        '--color-sidebar-panel' => '#ffffff',
        '--color-state-on' => '#107c10',

        '--color-surface-app' => '#eef8f7',
        '--color-surface-card' => '#ffffff',
        '--color-surface-hover' => '#effaf8',
        '--color-surface-muted' => '#f3fbfa',
        '--color-surface-selected' => '#e3f7f4',
        '--color-surface-sunken' => '#eef8f7',
        '--color-table-head' => '#f3fbfa',
        '--color-table-head-ink' => '#5f6f8a',
        '--color-toolbar' => '#ffffff',
        '--color-row-alt' => '#f7fcfb',
        '--color-section-head' => '#f3fbfa',

        '--color-topbar' => 'rgb(var(--accent-chrome))',
        '--color-topbar-border' => 'rgb(var(--accent-chrome))',
        '--color-topbar-field' => 'rgb(255 255 255 / 0.14)',
        '--color-topbar-hover' => 'rgb(255 255 255 / 0.18)',
        '--color-topbar-ink' => '#ffffff',
        '--color-topbar-ink-muted' => '#e9faf7',

        '--color-modulebar' => '#ffffff',
        '--color-modulebar-border' => '#e3e9f4',
        '--color-topnav' => '#ffffff',
        '--color-topnav-border' => '#e3e9f4',
        '--color-topnav-hover' => '#effaf8',
        '--color-topnav-ink' => '#152238',
        '--color-topnav-ink-muted' => '#5f6f8a',
        '--color-topnav-selected' => '#e3f7f4',

        '--color-footer' => '#ffffff',
        '--color-footer-border' => 'transparent',
        '--color-footer-ink' => '#5f6f8a',

        // ⭐ অবস্থার চার রং — নমুনার হুবহু (জরুরি · আজই · এ সপ্তাহে · ঠিক আছে)
        '--color-status-urgent' => '#c50f1f',
        '--color-status-urgent-soft' => '#fdf3f4',
        '--color-status-today' => '#bc4b09',
        '--color-status-today-soft' => '#fdf6f3',
        '--color-status-week' => '#8a6d00',
        '--color-status-week-bar' => '#eaa300',
        '--color-status-week-soft' => '#fefbf4',
        '--color-status-week-on' => '#1b1b1b',
        '--color-status-ok' => '#107c10',
        '--color-status-ok-soft' => '#f1faf1',
        '--color-status-on' => '#ffffff',
        '--color-status-off' => '#94a3b8',

        // ⓘ নমুনার নরম ছায়া — কার্ডে দাগ নেই, ছায়া আর ফাঁক
        '--shadow-card' => '0 1px 2px rgb(0 0 0 / 0.06), 0 4px 14px rgb(0 0 0 / 0.06)',

        '--font-size-table' => '12.5px',
        '--grid-pad-x' => '12px',
        '--grid-pad-y' => '7px',
        '--radius-badge' => '999px',
        '--radius-card' => '22px',
        '--radius-field' => '14px',
        '--radius-pill' => '999px',

        '--rail-tile-radius' => '16px',
        '--rail-item-on-bg' => 'rgb(var(--accent-50))',
        '--rail-item-on-ink' => 'rgb(var(--accent-600))',
        '--rail-item-h' => '32px',
        '--rail-item-font' => '13.5px',
        '--rail-item-radius' => '999px',
        '--row-height' => '44px',
        '--row-height-dense' => '36px',
        '--spacing-header' => '64px',
        '--topbar-control-h' => '40px',
    ],

    /*
     * গাঢ় থিম — নমুনার `[data-theme="dark"]` হুবহু: ফ্রেম #115e59, রেল #0f3f3b, জমিন #0b1c1b, কার্ড #112a28।
     * ⓘ কোণ, ঘনত্ব, সারির উচ্চতা এখানে নেই — রাতে ওগুলো বদলায় না ([[LookRegistry::tokens()]] আলোর উপর গাঢ় বসায়)।
     */
    'dark' => [
        /* ⭐⭐ ডার্ক মানে কালো — মালিক, ৬ ডিসেম্বর ২০২৬ রাত: "ডার্ক মোড মানে ডার্ক মোড, ওকে, একদম কালো স্ক্রিন হবে"। ফ্রেমের নীল (#0f3f3b) ডার্কে
         *   আর থাকে না: পাতা #000, ফ্রেম/মেনু #0b0b0d, কার্ড #121214, দাগ #26262b, লেখা #ececf1 / #a1a1aa; চালু সারি #132e2c-এ #5eead4। */
        '--color-border' => '#26262b',
        '--color-border-strong' => '#3a3a40',
        '--color-cell-line' => '#26262b',
        '--color-ink' => '#ececf1',
        '--color-ink-body' => '#ececf1',
        '--color-ink-muted' => '#a1a1aa',
        '--color-link' => '#5eead4',

        '--color-sidebar' => '#0b0b0d',
        '--color-sidebar-active' => '#ffffff',
        '--color-sidebar-border' => '#26262b',
        '--color-sidebar-hover' => '#1d1d21',
        '--color-sidebar-icon' => '#a1a1aa',
        '--color-sidebar-panel' => '#0b0b0d',
        '--color-state-on' => '#6ccb5f',

        '--color-surface-app' => '#000000',
        '--color-surface-card' => '#121214',
        '--color-surface-hover' => '#1d1d21',
        '--color-surface-muted' => '#18181b',
        '--color-surface-selected' => '#132e2c',
        '--color-surface-sunken' => '#0b0b0d',
        '--color-table-head' => '#18181b',
        '--color-table-head-ink' => '#b4b4bd',
        '--color-toolbar' => '#121214',
        '--color-row-alt' => '#0f0f11',
        '--color-section-head' => '#18181b',
        '--color-surface-success-tint' => '#121214',

        '--color-topbar' => '#0b0b0d',
        '--color-topbar-border' => '#26262b',
        '--color-topbar-field' => '#1a1a1e',
        '--color-topbar-hover' => '#222227',
        '--color-topbar-ink' => '#ececf1',
        '--color-topbar-ink-muted' => '#a1a1aa',

        '--color-modulebar' => '#121214',
        '--color-modulebar-border' => '#26262b',
        '--color-topnav' => '#121214',
        '--color-topnav-border' => '#26262b',
        '--color-topnav-hover' => '#1d1d21',
        '--color-topnav-ink' => '#ececf1',
        '--color-topnav-ink-muted' => '#a1a1aa',
        '--color-topnav-selected' => '#132e2c',

        '--color-footer' => '#0b0b0d',
        '--color-footer-border' => 'transparent',
        '--color-footer-ink' => '#a1a1aa',

        '--color-status-urgent' => '#ff8a93',
        '--color-status-urgent-soft' => '#3b1519',
        '--color-status-today' => '#ffa36b',
        '--color-status-today-soft' => '#3a2010',
        '--color-status-week' => '#f5d16b',
        '--color-status-week-bar' => '#f5c400',
        '--color-status-week-soft' => '#352b0a',
        '--color-status-week-on' => '#1b1b1b',
        '--color-status-ok' => '#6ccb5f',
        '--color-status-ok-soft' => '#14301a',
        '--color-status-on' => '#1b1b1b',
        '--color-status-off' => '#8a9bbb',

        '--shadow-card' => '0 1px 2px rgb(0 0 0 / 0.4), 0 4px 14px rgb(0 0 0 / 0.35)',

        '--rail-item-on-bg' => '#132e2c',
        '--rail-item-on-ink' => '#5eead4',
    ],
];
