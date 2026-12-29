@php
    use Illuminate\Support\HtmlString;

    $qty = fn (string $q) => rtrim(rtrim($q, '0'), '.') ?: '0';
    $columns = [
        ['key' => 'product', 'label' => __('service::field.part'), 'width' => '18rem', 'render' => fn ($r) => trim(($r['product']?->code ?? '').' · '.($r['product']?->name() ?? '—'))],
        ['key' => 'jobs', 'label' => __('service::field.jobs'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['jobs']],
        ['key' => 'need', 'label' => __('service::field.need'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => $qty($r['need'])],
        ['key' => 'have', 'label' => __('service::field.have'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($r) => $r['short'] ? new HtmlString('<span class="font-semibold text-(--color-danger)">'.e($qty($r['have'])).'</span>') : $qty($r['have'])],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(trim(($r['product']?->code ?? '').' · '.($r['product']?->name() ?? '—')), $r['short'] ? __('service::field.need') : __('service::field.have'), null, $r['product']?->code));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.parts_requests') }}</x-slot:title>
    <x-ui.page-header :title="__('service::menu.parts_requests')" :subtitle="__('service::message.parts_hint')">
        @if (Route::has('purchase.requisition.index'))
            @can('purchase.requisition.view')
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('purchase.requisition.index')">{{ __('service::field.to_purchase') }}</x-ui.button>
                </x-slot:actions>
            @endcan
        @endif
    </x-ui.page-header>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.parts_requests')" :count="(string) count($rows)" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_parts')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>

    {{-- ⭐ ফাঁক ১৮ — টেকনিশিয়ানের চাওয়া (ফোনের পর্দা থেকে), "দেওয়া হলো" পর্যন্ত --}}
    <section data-part-asks class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.part_asks') }} ({{ $asks->count() }})</h2>
        @if ($asks->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_part_asks') }}</p>
        @else
            <ul class="ui-list text-sm">
                @foreach ($asks as $ask)
                    <li data-part-ask="{{ $ask->id }}" class="flex flex-wrap items-center gap-2">
                        <span class="grow"><b>{{ $ask->part_ask }}</b> × {{ \App\Core\Support\Money::quantity($ask->part_qty ?? '0') }}
                            · <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $ask->job_card_id]) }}">{{ $ask->job?->document_no }}</a>
                            · {{ $ask->user?->name ?? '—' }} · {{ $ask->happened_at?->format('d/m H:i') }}</span>
                        @can('service.job.assign')
                            <form method="POST" action="{{ route('service.parts.ask.done', ['event' => $ask->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.part_given') }}</x-ui.button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
