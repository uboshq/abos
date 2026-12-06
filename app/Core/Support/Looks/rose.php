<?php

declare(strict_types=1);

/*
 * ⭐ "ABOS" — আগের Rose-এর জায়গায়, ১৯ নভেম্বর ২০২৬ থেকে ডিফল্ট রূপ (মালিকের অনুমোদিত নমুনা, claude.ai artifact AAjAfjZ8TnCfnjtt3Kthjz v11)।
 *
 * ── রং কোথা থেকে ─────────────────────────────────────────────────────
 * ABOS Blue-র রং হুবহু (নমুনার `:root`): রেল ও উপরের বার #2160d8, কাজের জায়গা #eef3fc, সাদা কার্ড, কালি #152238, ফিকে কালি
 * #5f6f8a, দাগ #e3e9f4, ব্র্যান্ড #2563eb (অ্যাকসেন্ট `blue`-এর ৬০০)।
 * ⓘ তফাত একটাই: মেনু সমতল — ফ্রেমের একই নীল (#2160d8), ছোপ নেই, দাগ নেই; সাদা লেখা, বাছা সারি সাদা বড়িতে নীল লেখা।
 *
 * ── ⛔ স্বাধীন ────────────────────────────────────────────────────────
 * মালিক: "একটা বদলালে অন্যটা বদলাবে না"। তাই মানগুলো এখানে **লেখা**, ABOS Blue-র ফাইল থেকে পড়া নয়; ABOS Blue বদলালে এটা নড়ে না,
 * এটা বদলালে ABOS Blue নড়ে না। খোলসের গড়ন নিজের ফাইলে ([[resources/css/abos-look.css]], [[chrome/rose.blade.php]])।
 *
 * ── অবস্থার চার রং — প্রতিটার একটাই অর্থ ───────────────────────────────
 * লাল জরুরি · কমলা আজই · হলুদ এ সপ্তাহে · সবুজ ঠিক আছে; পাশে সবসময় লেখার চিপ ([[x-ui.status-chip]])।
 */

return [
    'light' => [
        '--color-border' => '#e3e9f4',
        '--color-border-strong' => '#c9d6ee',
        '--color-cell-line' => 'transparent',
        '--color-ink' => '#152238',
        '--color-ink-body' => '#152238',
        '--color-ink-muted' => '#5f6f8a',
        '--color-link' => '#2563eb',

        // ⓘ রেল আর উপরের বার একই নীলে — নমুনার `.app{background:#2160d8}`; ফ্রেমের হালকা নীল CSS-এ পাতার জমিন
        '--color-sidebar' => '#2160d8',
        '--color-sidebar-active' => '#ffffff',
        '--color-sidebar-border' => '#2160d8',
        '--color-sidebar-hover' => 'rgb(255 255 255 / 0.14)',
        '--color-sidebar-icon' => '#ffffff',
        // ⭐ মেনু সমতল — ফ্রেমের হুবহু একই নীল, কোনো ছোপ বা দাগ নয় (মালিক, ১৯ নভেম্বর ২০২৬)
        '--color-sidebar-panel' => '#2160d8',
        '--color-state-on' => '#107c10',

        '--color-surface-app' => '#eef3fc',
        '--color-surface-card' => '#ffffff',
        '--color-surface-hover' => '#f2f6fd',
        '--color-surface-muted' => '#f5f8fe',
        '--color-surface-selected' => '#e8f0ff',
        '--color-surface-sunken' => '#eef3fc',
        '--color-table-head' => '#f5f8fe',
        '--color-table-head-ink' => '#5f6f8a',
        '--color-toolbar' => '#ffffff',
        '--color-row-alt' => '#f8faff',
        '--color-section-head' => '#f5f8fe',

        '--color-topbar' => '#2160d8',
        '--color-topbar-border' => '#2160d8',
        '--color-topbar-field' => 'rgb(255 255 255 / 0.14)',
        '--color-topbar-hover' => 'rgb(255 255 255 / 0.18)',
        '--color-topbar-ink' => '#ffffff',
        '--color-topbar-ink-muted' => '#eef5ff',

        '--color-modulebar' => '#ffffff',
        '--color-modulebar-border' => '#e3e9f4',
        '--color-topnav' => '#ffffff',
        '--color-topnav-border' => '#e3e9f4',
        '--color-topnav-hover' => '#f2f6fd',
        '--color-topnav-ink' => '#152238',
        '--color-topnav-ink-muted' => '#5f6f8a',
        '--color-topnav-selected' => '#e8f0ff',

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
        // ⭐ বাছা সারি সাদা বড়িতে ফ্রেমের নীল লেখা
        '--rail-item-on-bg' => '#ffffff',
        '--rail-item-on-ink' => '#2160d8',
        '--rail-item-h' => '32px',
        '--rail-item-font' => '13.5px',
        '--rail-item-radius' => '999px',
        '--row-height' => '44px',
        '--row-height-dense' => '36px',
        '--spacing-header' => '64px',
        '--topbar-control-h' => '40px',
    ],

    /*
     * গাঢ় থিম — নমুনার `[data-theme="dark"]` হুবহু: ফ্রেম #1c3f8f, রেল #16336f, জমিন #0f1830, কার্ড #17223f।
     * ⓘ কোণ, ঘনত্ব, সারির উচ্চতা এখানে নেই — রাতে ওগুলো বদলায় না ([[LookRegistry::tokens()]] আলোর উপর গাঢ় বসায়)।
     */
    'dark' => [
        /* ⭐⭐ ডার্ক মানে কালো — মালিক, ৬ ডিসেম্বর ২০২৬ রাত: "ডার্ক মোড মানে ডার্ক মোড, ওকে, একদম কালো স্ক্রিন হবে"। ফ্রেমের নীল (#16336f) ডার্কে
         *   আর থাকে না: পাতা #000, ফ্রেম/মেনু #0b0b0d, কার্ড #121214, দাগ #26262b, লেখা #ececf1 / #a1a1aa; চালু সারি #1a2540-এ #8fb0ff। */
        '--color-border' => '#26262b',
        '--color-border-strong' => '#3a3a40',
        '--color-cell-line' => '#26262b',
        '--color-ink' => '#ececf1',
        '--color-ink-body' => '#ececf1',
        '--color-ink-muted' => '#a1a1aa',
        '--color-link' => '#8fb3ff',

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
        '--color-surface-selected' => '#1a2540',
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
        '--color-topnav-selected' => '#1a2540',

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

        '--rail-item-on-bg' => '#1a2540',
        '--rail-item-on-ink' => '#8fb0ff',
    ],
];
