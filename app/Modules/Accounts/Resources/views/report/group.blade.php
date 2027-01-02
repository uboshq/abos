{{--
    গ্রুপের হিসাব — এক মালিকের সব কোম্পানি এক পাতায়।

    ── ⭐ মালিকের প্রশ্ন, ২৫ সেপ্টেম্বর ২০২৬ ────────────────────────────
    *"এক মালিকের একাধিক কোম্পানি থাকলে কী হবে? সে তো একসাথে হিসাব
    দেখতে চাইবে।"* ⓘ আজ দেখতে হয় এক কোম্পানি করে, সুইচার দিয়ে বদলে বদলে।

    ── কেন এক সারিতে এক কোম্পানি, আর নিচে যোগফল ─────────────────────
    মালিক দুইটা প্রশ্ন একসাথে করেন: "সব মিলিয়ে কত?" আর "কোনটা টানছে,
    কোনটা টানছে না?"। যোগফল একা থাকলে দ্বিতীয় প্রশ্নের উত্তর থাকত না,
    আর সারিগুলো একা থাকলে প্রথমটার।

    ── ⚠️ কোম্পানির সারি ক্লিকযোগ্য নয়, ইচ্ছাকৃতভাবে ──────────────────
    সারিতে ক্লিক করলে ওই কোম্পানির ভিতরে যেতে হত, আর সেটা মানে কোম্পানি
    বদলানো — একটা রিপোর্ট পড়তে গিয়ে কাজের প্রসঙ্গ বদলে যাওয়া। ⓘ কোম্পানি
    বদলানোর জায়গা সুইচার, আর সেটাই একমাত্র জায়গা থাকা ভালো।
--}}
@php
    /*
        ⚠️ কলামগুলো এখানে, স্লটে নয়।

        `x-ui.table` স্লট পড়ে না — সে `:rows` আর `:columns` থেকে নিজে
        সারি আঁকে, আর প্রতিটা কলামে `key` ও `label` দুইটাই চায়।
        ⛔ প্রথম লেখায় আমি ভেতরে হাতে `<tr>` বসিয়েছিলাম, আর সেটা খালি
        অবস্থায় ঠিক চলত — ভাঙত প্রথম কোম্পানি আসামাত্র। ⓘ সম্পদের
        খাতায় ([[accounts::asset.index]]) ঠিক এই ভুলটার মন্তব্য লেখা আছে,
        আর সেটা পড়েই ধরা পড়ল।
    */
    $amount = fn (string $value) => view('accounts::report.partials.amount', ['value' => $value]);

    $columns = [
        [
            'key' => 'name',
            'label' => __('core.company.company'),
        ],
        [
            'key' => 'income',
            'label' => __('accounts::field.source_income'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['income']),
        ],
        [
            'key' => 'expense',
            'label' => __('accounts::field.expense_head'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['expense']),
        ],
        [
            'key' => 'profit',
            'label' => __('accounts::field.profit_this_year'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['profit']),
        ],
        [
            'key' => 'asset',
            'label' => __('accounts::field.assets'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['asset']),
        ],
        [
            'key' => 'liability',
            'label' => __('accounts::field.source_liability'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['liability']),
        ],
        [
            'key' => 'equity',
            'label' => __('accounts::field.source_equity'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn (array $r) => $amount($r['equity']),
        ],
    ];

    /*
        ⓘ যোগফলের সারি কম্পোনেন্টের নিজের `:totals` দিয়ে — হাতে একটা
        `<tfoot>` বসালে মোবাইলের কার্ড রূপে ওটা হারিয়ে যেত, কারণ কার্ড
        আঁকা হয় কলামের ঘোষণা থেকে।
    */
    $totals = [];

    foreach (['income', 'expense', 'profit', 'asset', 'liability', 'equity'] as $key) {
        $totals[$key] = \App\Core\Support\Money::format($group['total'][$key]);
    }

    /* ⭐ ছাপার কাগজের মাথা — টেবিল আর মোট `x-ui.table` নিজেই ধরে ([[ReportPaper::describe()]], মালিক ২৩ নভেম্বর ২০২৬) */
    \App\Core\Support\ReportPaper::describe(
        (string) __('accounts::menu.group_report'),
        \App\Core\Support\DateFormat::format($group['from']).' – '.\App\Core\Support\DateFormat::format($group['to']),
        [(string) __($group['eliminated'] === null ? 'accounts::message.group_not_consolidated' : 'accounts::message.group_consolidated')],
    );
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('accounts::menu.group_report') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('accounts::menu.group_report')"
                          :subtitle="__('accounts::message.group_between', [
                              'from' => \App\Core\Support\DateFormat::format($group['from']),
                              'to' => \App\Core\Support\DateFormat::format($group['to']),
                          ])">
            <x-slot:actions>
                {{-- ⭐ প্রিন্ট ভিউ — নিজের কাগজ নতুন ট্যাবে, পর্দার ছাপা নয় (মালিক, ২৩ নভেম্বর ২০২৬; [[ReportPaper]]) --}}
                <x-ui.print-view-button />
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    {{-- ⭐ ঘরগুলো ডান পাশের ছাঁকনির প্যানেলে, একই চাবিতে (মালিক, ২৩ নভেম্বর ২০২৬; [[filter-bar]]); চলে "দেখান" বা Enter-এ --}}
    @php
        $panel = \App\Core\ListFilter\Facets::panel([
            \App\Core\ListFilter\Facets::dates(__('core.list_filter.date')),
        ], shown: ['from' => (string) $group['from'], 'to' => (string) $group['to']]);
    @endphp
    <x-ui.filter-layout :filters="$panel" form="list-form" :report="true">
        <form id="list-form" method="GET" class="contents" data-report>
            <x-ui.filter-bar :facets="$panel" />
        </form>
    </x-ui.filter-layout>

    {{-- ⚠️ একটাই কোম্পানি হলে কারণটা লেখা থাকে।

         "গ্রুপের হিসাব" নামে একটা পাতা একটামাত্র সারি দেখালে ব্যবহারকারী
         ভাবতেন বাকিগুলো হারিয়ে গেছে বা ছাঁকনি কিছু কেটে দিয়েছে। ⓘ আসল
         কথা হলো তিনি একটাই কোম্পানিতে আছেন, আর সেটা বলে দেওয়াই সৎ। --}}
    @if ($group['single'])
        <p role="note" class="mb-4 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2
                              text-sm text-(--color-badge-pending-ink)">
            {{ __('accounts::message.group_only_one') }}
        </p>
    @endif

    {{-- ⭐ নিজেদের কেনাবেচা বাদ — নিজের সারিতে, যাতে সারিগুলোর যোগ আর মোট মেলে (IFRS 10) --}}
    @php
        $rows = $group['eliminated'] === null ? $group['companies']
            : [...$group['companies'], ['id' => 0, 'name' => __('accounts::message.group_eliminated')] + $group['eliminated']];
    @endphp
    <x-ui.table :rows="$rows"
                :columns="$columns"
                :totals="$totals"
                :totals-label="__('accounts::message.group_total')"
                :empty="__('accounts::message.group_no_companies')" />

    {{-- ⭐ ভাই-কোম্পানির চলতি হিসাব দুই পাশে মেলে কি না ([[GroupLedgerService::build()]], ২ জানুয়ারি ২০২৭) --}}
    @if (! $group['single'] && bccomp($group['between'], '0', 2) !== 0)
        <p role="alert" data-sisters-differ class="mt-3 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">
            {{ __('accounts::message.group_sisters_differ', ['amount' => \App\Core\Support\Money::format($group['between'], 2)]) }}
        </p>
    @endif

    {{-- ⓘ ভাই-কোম্পানির পর্দায় লেখা টাকা একই খাতে এক পাশে ডেবিট, অন্য পাশে ক্রেডিট — মোটে নিজেই কাটে। কেনাবেচা কাটে কেবল জোড়া
         দেওয়া থাকলে; কোনটা হয়েছে পাতাতেই লেখা। --}}
    <p data-group-note class="mt-3 text-sm text-(--color-ink-muted)">
        {{ $group['single'] || $group['companies'] === [] ? '' : __($group['eliminated'] === null ? 'accounts::message.group_not_consolidated' : 'accounts::message.group_consolidated') }}
    </p>
</x-layouts.app>
