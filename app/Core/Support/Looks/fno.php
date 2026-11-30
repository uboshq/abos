<?php

declare(strict_types=1);

/*
 * F&O — Microsoft Dynamics 365 Finance and Operations, ২০২৫-এর নেভি খোলস।
 *
 * ⭐ মালিক, ২৭ নভেম্বর ২০২৬: "Dynamics 365 gets a SECOND look" — Business Central ("Dynamic") যেমন আছে থাকে, এটা আলাদা
 * রূপ, কারো ডিফল্ট নয়। ⛔ নকল রূপ = ১০০% আসল (মালিক, ২৮ নভেম্বর): ABOS-এর নিজের নকশা এখানে ঢোকে না।
 *
 * ── মানগুলো কোথা থেকে ─────────────────────────────────────────────────
 * Microsoft-এর নিজের ছবি (`MicrosoftDocs/Dynamics-365-Unified-Operations-Public`, CC BY 4.0), পিক্সেল মেপে —
 * `E:\NEXUS ERP\design-references\looks\d365-finance-operations\CHECKLIST.md`-এর সারি নম্বর পাশে:
 *   বার #001433 ৪৮px (১) · বারের খোঁজা #274066 ২৮px (৩) · রেল #f3f2f1, দাগ #bebbb8 (৭) · পাতা #faf9f8 (৮) ·
 *   নীল #2266e3 (৯) · লেখা #201f1e / #605e5c (১০) · কোণ ০ (৩০) · গ্রিডের মাথার দাগ #a6a6a6, বাছা সারি #deecf9 (২০–২১)।
 * খোলসের গড়ন (খোলা খোঁজা, কোম্পানির চিপ, আইকন-রেল, টালির ড্যাশবোর্ড) `resources/css/fno-look.css` আর
 * `components/shell/chrome/fno.blade.php`-এ।
 */

return [
    'light' => [
        '--color-badge-danger-bg' => '#fde7e9',
        '--color-badge-danger-ink' => '#a4262c',
        '--color-badge-pending-bg' => '#fff4ce',
        '--color-badge-pending-ink' => '#8a5a00',
        '--color-badge-success-bg' => '#dff6dd',
        '--color-badge-success-ink' => '#107c10',
        '--color-badge-warning-bg' => '#fff4ce',
        '--color-badge-warning-ink' => '#8a5a00',
        '--color-border' => '#e1dfdd',
        '--color-border-strong' => '#8a8886',
        '--color-cell-line' => 'transparent',
        '--color-ink' => '#201f1e',
        '--color-ink-body' => '#201f1e',
        '--color-ink-muted' => '#605e5c',
        '--color-link' => '#2266e3',
        '--color-sidebar' => '#f3f2f1',
        '--color-sidebar-active' => '#2266e3',
        '--color-sidebar-border' => '#bebbb8',
        '--color-sidebar-hover' => '#e1dfdd',
        '--color-sidebar-icon' => '#201f1e',
        '--color-sidebar-panel' => '#f3f2f1',
        '--color-state-on' => '#107c10',
        '--color-surface-app' => '#faf9f8',
        '--color-surface-card' => '#ffffff',
        '--color-surface-hover' => '#f3f2f1',
        '--color-surface-muted' => '#f3f2f1',
        '--color-surface-selected' => '#deecf9',
        '--color-surface-sunken' => '#faf9f8',
        '--color-table-head' => '#ffffff',
        '--color-table-head-ink' => '#605e5c',
        '--color-toolbar' => '#ffffff',
        '--color-topbar' => '#001433',
        '--color-topbar-border' => '#001433',
        '--color-topbar-field' => '#274066',
        '--color-topbar-hover' => '#1b3157',
        '--color-topbar-ink' => '#ffffff',
        '--color-topbar-ink-muted' => '#dfe6f2',
        '--color-topnav' => '#ffffff',
        '--color-topnav-border' => '#e1dfdd',
        '--color-topnav-hover' => '#f3f2f1',
        '--color-topnav-ink' => '#201f1e',
        '--color-topnav-ink-muted' => '#605e5c',
        '--color-topnav-selected' => '#deecf9',
        '--font-size-table' => '14px',
        '--grid-pad-x' => '12px',
        '--grid-pad-y' => '6px',
        '--radius-badge' => '0px',
        '--radius-card' => '0px',
        '--radius-field' => '0px',
        '--radius-pill' => '0px',
        '--row-height' => '31px',
        '--row-height-dense' => '31px',
        '--spacing-header' => '48px',
        '--topbar-control-h' => '28px',
        '--topbar-label' => 'none',
    ],

    /*
     * ⓘ F&O পণ্যে গাঢ় থিম নেই — তাই বার একই নেভি, আর বাকিটা Fluent-এর গাঢ় নিরপেক্ষ ধাপ (CHECKLIST ৩২)।
     */
    'dark' => [
        '--color-border' => '#3b3a39',
        '--color-border-strong' => '#8a8886',
        '--color-cell-line' => '#3b3a39',
        '--color-footer' => '#1b1a19',
        '--color-footer-border' => '#3b3a39',
        '--color-footer-ink' => '#c8c6c4',
        '--color-ink' => '#f3f2f1',
        '--color-ink-body' => '#f3f2f1',
        '--color-ink-muted' => '#c8c6c4',
        '--color-link' => '#6ea0f7',
        '--color-row-alt' => '#252423',
        '--color-sidebar' => '#252423',
        '--color-sidebar-active' => '#6ea0f7',
        '--color-sidebar-border' => '#3b3a39',
        '--color-sidebar-icon' => '#f3f2f1',
        '--color-sidebar-panel' => '#252423',
        '--color-surface-app' => '#1b1a19',
        '--color-surface-card' => '#252423',
        '--color-surface-hover' => '#323130',
        '--color-surface-muted' => '#252423',
        '--color-surface-selected' => '#1f3a63',
        '--color-surface-sunken' => '#1b1a19',
        '--color-table-head' => '#252423',
        '--color-table-head-ink' => '#c8c6c4',
        '--color-toolbar' => '#252423',
        '--color-topbar' => '#001433',
        '--color-topbar-border' => '#001433',
        '--color-topbar-field' => '#274066',
        '--color-topbar-hover' => '#1b3157',
        '--color-topbar-ink' => '#ffffff',
        '--color-topbar-ink-muted' => '#dfe6f2',
        '--color-topnav' => '#252423',
        '--color-topnav-border' => '#3b3a39',
        '--color-topnav-hover' => '#323130',
        '--color-topnav-ink' => '#f3f2f1',
        '--color-topnav-ink-muted' => '#c8c6c4',
        '--color-topnav-selected' => '#1f3a63',
    ],
];
