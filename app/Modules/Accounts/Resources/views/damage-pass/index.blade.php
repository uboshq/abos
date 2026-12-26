{{--
    ⭐ ড্যামেজ পাসের তালিকা — সব DMP (মালিক, ২৫ ডিসেম্বর ২০২৬; [[DamagePassListController]])।
    ⛔ মোট কেবল পোস্ট হওয়া তালিকার; অপেক্ষমাণ আর খসড়া আলাদা লাইনে (নোটের তালিকার একই ছাঁচ)।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;

    $title = __('accounts::damage_pass.menu');
    $open = fn ($p) => route('accounts.damage_pass.show', ['pass' => $p->id]);

    $columns = [
        ['key' => 'document_no', 'label' => __('core.print.document_no'), 'width' => '9rem',
         'render' => fn ($p) => new \Illuminate\Support\HtmlString('<a href="'.e($open($p)).'" class="font-medium text-(--color-brand-600) underline-offset-2 hover:underline">'.e($p->document_no).'</a>')],
        ['key' => 'trx_date', 'label' => __('core.print.date'), 'width' => '7rem',
         'render' => fn ($p) => DateFormat::format($p->trx_date)],
        ['key' => 'claim_month', 'label' => __('accounts::damage_pass.col_month'), 'width' => '7rem',
         'render' => fn ($p) => $p->claim_month],
        ['key' => 'pass_ref', 'label' => __('accounts::damage_pass.col_pass_ref'), 'width' => '10rem',
         'render' => fn ($p) => filled($p->pass_ref) ? $p->pass_ref.($p->pass_date ? ' · '.DateFormat::format($p->pass_date) : '') : '—'],
        ['key' => 'line_count', 'label' => __('accounts::damage_pass.col_parties'), 'numeric' => true, 'width' => '6rem',
         'render' => fn ($p) => number_format((int) $p->line_count)],
        ['key' => 'total', 'total' => 'money', 'label' => __('accounts::note_list.col_total'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($p) => Money::format($p->total)],
        ['key' => 'status', 'label' => __('core.table.status'), 'width' => '9rem',
         'render' => fn ($p) => view('accounts::note.partials.status', ['note' => $p, 'waiting' => in_array((int) $p->id, $waitingIds, true)])],
    ];

    $countMoney = fn (array $part) => __('accounts::note_list.count_money', [
        'count' => number_format($part['count']), 'money' => Money::format($part['money']),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    @if (session('saved'))
        <p role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2
                                text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</p>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('accounts::damage_pass.noun')">
    <div data-boxed data-damage-pass-list
         class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="$title"
                          :count="trans_choice('core.count.records', $rows->total(), ['count' => $rows->total()])"
                          :columns="$columns" :sort="$sortOptions" :facets="$filters"
                          :search-placeholder="__('accounts::damage_pass.search')">
                <x-slot:actions>
                    @can('accounts.note.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('accounts.damage_pass.create')" data-damage-pass-new>
                            {{ __('accounts::damage_pass.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :rows="$rows" :columns="$columns"
                    :empty="$q ? __('core.empty.no_results') : __('accounts::damage_pass.none')"
                    :grand="$grand ?? []"
                    :compact="\App\Core\Support\Ui::compact()"
                    :view-url="$open" />

        <x-ui.pager :rows="$rows" />

        <x-ui.list-totals :totals="[
            ['value' => __('core.list.rows', ['count' => number_format($totals['rows'])])],
            ['label' => __('accounts::note_list.total_posted'), 'value' => Money::format($totals['money'])],
            ['label' => __('accounts::note_list.total_waiting'), 'value' => $countMoney($totals['waiting'])],
            ['label' => __('accounts::note_list.total_drafts'), 'value' => $countMoney($totals['drafts'])],
        ]" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
