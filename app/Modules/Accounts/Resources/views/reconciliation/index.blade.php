{{--
    মিলকরণের তালিকা।

    মাস শেষে প্রথম প্রশ্নটা "কোন হিসাবের কোন মাস মেলানো হয়েছে, আর কোনটা
    বাকি" — তাই তালিকাটাই প্রধান পর্দা, আর নতুন মিলকরণ শুরু করার পথটা
    উপরে বাঁ কোণের বোতামে, নিজের পাতায় ([[reconciliation/create]])।

    ── কলামগুলো এখানে, স্লটে নয় ─────────────────────────────────────────
    প্রথম লেখায় `<x-ui.table>`-এর ভেতরে হাতে `<tr>` বসানো ছিল। কম্পোনেন্ট
    স্লট পড়েই না — সে `:rows` আর `:columns` থেকে নিজে সারি আঁকে, আর
    প্রতিটা কলামে `key` ও `label` দুইটাই চায়।

    ফলে পর্দাটা **খালি অবস্থায় ঠিক চলত** (তখন `@if` টেবিলটা এড়িয়ে যায়),
    আর প্রথম মিলকরণটা তৈরি হওয়ামাত্র ৫০০ দিত। ওরকম ভুল সবচেয়ে খারাপ:
    ডেমোতে ধরা পড়ে না, ধরা পড়ে প্রথম আসল ব্যবহারকারীর হাতে।
--}}
@php
    $columns = [
        [
            'key' => 'bank',
            'label' => __('accounts::recon.bank_account'),
            'render' => fn ($r) => view('accounts::reconciliation.partials.bank', ['recon' => $r]),
        ],
        [
            'key' => 'statement_date',
            'label' => __('accounts::recon.statement_date'),
            'width' => '9rem',
            'render' => fn ($r) => \App\Core\Support\DateFormat::format($r->statement_date),
        ],
        [
            'key' => 'statement_balance',
            'label' => __('accounts::recon.statement_balance'),
            'numeric' => true,
            'width' => '11rem',
            'render' => fn ($r) => view('accounts::reconciliation.partials.amount', ['value' => $r->statement_balance]),
        ],
        [
            'key' => 'status',
            'label' => __('accounts::recon.status'),
            'width' => '9rem',
            'render' => fn ($r) => view('accounts::reconciliation.partials.status', ['recon' => $r]),
        ],
        [
            'key' => 'confirmed_by',
            'label' => __('accounts::recon.confirmed_by'),
            'render' => fn ($r) => $r->confirmer?->name ?? '—',
        ],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('accounts::recon.title') }}</x-slot:title>

    @if (session('status'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                    text-(--color-badge-danger-ink)">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ⭐ শিরোনাম, "নতুন মিলকরণ" আর খোঁজা তালিকার মাথায়, একই বাক্সে — মালিকের
         নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬: *"সব মডিউলেই একই অবস্থা, সব ঠিক করো"*। --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :facets="$filters" :title="__('accounts::recon.title')"
                :subtitle="__('accounts::recon.subtitle')"
                :search-placeholder="__('accounts::message.recon_search')"
                :columns="$columns">
                {{-- শর্তটা হুবহু সেটাই যেটায় আগে নিচের ফর্মটা দেখা যেত। --}}
                <x-slot:actions>
                    @can('accounts.reconciliation.manage')
                        <x-ui.button tone="primary" icon="plus"
                                     :href="route('accounts.reconciliation.create')">
                            {{ __('accounts::action.new_reconciliation') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :rows="$reconciliations"
                    :columns="$columns"
                    :compact="\App\Core\Support\Ui::compact()"
                    :empty="$q ? __('core.empty.no_results') : __('accounts::recon.empty')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$reconciliations" /></div>
    <x-ui.list-totals :rows="$reconciliations" />
</x-layouts.app>
