{{--
    ⭐ রিটেইলের খাতা-দেখার এক ছাঁচ — রসিদ, রাখা বিল, বাতিল, ক্যাশের গরমিল, ক্যাশ ইন/আউট, ক্যাশিয়ার, কাউন্টার, রিঅর্ডার
    (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RetailBooksController]])। ⓘ কেবল পড়া; ঘরের লেখা কন্ট্রোলার বানায়।
    ⭐ ১৯ ডিসেম্বর ২০২৬ (মালিক: "প্রত্যেকটা তালিকাতে ডান পাশে অ্যাকশন … ফিল্টারের বার"): ঘরের ছাঁচে — ছাঁকনি-প্যানেল
    (তারিখ, গোনা ছাড়া: কন্ট্রোলার নিজে ছাঁকে, [[Panel::plain()]]), টুলবার, x-ui.table আর প্রতি সারিতে ⋮।
    ⋮-এ সারির প্রতিটা লিংক (রসিদ, গ্রাহক …) আর ইতিহাস। চাবি আগের মতো: from, to, q।
--}}
@php
    use Illuminate\Support\HtmlString;

    $facets = $from !== null ? [\App\Core\ListFilter\Facets::dates(__('pos::books.dates'))] : [];
    // ⭐ কোয়েরিতে বসা সাধারণ ঘরও আঁকা হয় ([[Facets::panel()]]) — মূসক-৬.৩-এর প্যানেল ফাঁকা ছিল (৩১ ডিসেম্বর ২০২৬)
    $filters = \App\Core\ListFilter\Facets::panel($facets, request());
    $cellOf = function (mixed $cell): array {
        return is_array($cell) ? $cell : ['text' => $cell];
    };
    $tableColumns = [];
    foreach ($columns as $i => $column) {
        $tableColumns[] = [
            'key' => 'c'.$i,
            // ⓘ মাথায় চাপ দিলে সাজে — কোয়েরির যে কলামে সাজানো দেওয়া আছে ([[HeaderSort]])
            'sort' => ['when' => 'created_at', 'held_at' => 'parked_at'][$column] ?? $column,
            'label' => $column === '' ? '' : __('pos::books.col.'.$column),
            'numeric' => (bool) ($cellOf($rows->first()[$i] ?? '')['num'] ?? false),
            'render' => function ($row) use ($i, $cellOf) {
                $c = $cellOf($row[$i] ?? '');
                $tone = match ($c['tone'] ?? null) { 'ok' => 'text-(--color-success)', 'bad' => 'text-(--color-danger) font-semibold', 'warn' => 'text-(--color-warning)', 'muted' => 'text-(--color-ink-muted)', default => '' };
                $text = e((string) ($c['text'] ?? ''));
                if (isset($c['href'])) {
                    $text = '<a href="'.e($c['href']).'" class="font-medium text-(--color-link) hover:underline"'.(($c['blank'] ?? false) ? ' target="_blank" rel="noopener"' : '').'>'.$text.'</a>';
                }

                return new HtmlString($tone !== '' ? '<span class="'.$tone.'">'.$text.'</span>' : $text);
            },
        ];
    }
    $rowMenu = function ($row) use ($columns, $cellOf) {
        $first = (string) ($cellOf($row[0] ?? '')['text'] ?? '');
        $items = [\App\Core\Support\RowMenu::head($first, ''), \App\Core\Support\RowMenu::group('look')];
        $seen = false;
        foreach ($row as $i => $cell) {
            $c = $cellOf($cell);
            if (! isset($c['href'])) {
                continue;
            }
            // ⛔ শিরোনামহীন কলামে (যেমন ছাপার লিংক) চাবিটাই পর্দায় বসত — "pos::books.col." (পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬)
            $colName = (string) ($columns[$i] ?? '');
            $label = ! $seen ? __('core.row_menu.view')
                : ($colName === '' ? (string) ($c['text'] ?? '') : __('pos::books.col.'.$colName).': '.($c['text'] ?? ''));
            $items[] = ['label' => $label, 'icon' => 'eye', 'url' => $c['href'], 'peek' => false, 'blank' => (bool) ($c['blank'] ?? false)];
            $seen = true;
        }
        if ($first !== '' && auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')) {
            $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $first]), 'peek' => false];
        }

        return view('pos::partials.row-menu', ['items' => $items]);
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.'.$page) }}</x-slot:title>

    <x-ui.page-header :title="__('pos::menu.'.$page)" :subtitle="__('pos::books.lead.'.$page)" />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::books.noun')">
    <div data-boxed data-retail-book="{{ $page }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-book-range>
            <x-ui.toolbar :title="__('pos::menu.'.$page)" :count="(string) (($pager ?? null) !== null ? $pager->total() : $rows->count())" :columns="$tableColumns"
                :search="$search !== null" :search-placeholder="__('pos::books.search')" :filter="$filters['sections'] !== []" :facets="$filters">
                @if ($action !== null)
                    <x-slot:actions>
                        <x-ui.button :href="$action['href']" tone="primary" icon="plus" data-book-action>{{ $action['text'] }}</x-ui.button>
                    </x-slot:actions>
                @endif
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('pos::books.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$tableColumns"
                    :row-attributes="fn () => ['data-book-row' => true]" :row-menu="$rowMenu" />
        @if ($limit !== null && $rows->count() >= $limit)
            <p class="border-t border-(--color-border) px-3 py-2 text-xs text-(--color-ink-muted)">{{ __('pos::books.limited', ['n' => $limit]) }}</p>
        @endif
        @if (($pager ?? null) !== null)
            <x-ui.list-totals :rows="$pager" />
            <x-ui.pager :rows="$pager" />
        @endif
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
