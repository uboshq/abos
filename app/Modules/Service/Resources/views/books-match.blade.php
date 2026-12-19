{{-- ⭐ সার্ভিসের ফাঁক ২০৫, ২০৬ — সার্ভিসের দায় খাতার সাথে ([[BooksMatchController]]) --}}
@php
    $heldColumns = [
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '10rem',
         'render' => fn ($i) => $i->job ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $i->job->id])).'">'.e($i->job->document_no).'</a>') : null],
        ['key' => 'issued_at', 'label' => __('service::field.books_match_since'), 'width' => '8rem', 'render' => fn ($i) => $i->issued_at?->format('d/m/Y')],
        ['key' => 'deposit', 'label' => __('service::field.books_match_deposit'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($i) => \App\Core\Support\Money::format((string) $i->deposit_amount)],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.books_match_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.books_match_title')" :subtitle="__('service::field.books_match_hint')" />

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['deposits' => $deposits, 'packages' => $packages] as $part => $m)
            <section data-boxed data-books-{{ $part }} data-gap="{{ bccomp($m['gap'], '0', 4) === 0 ? 'none' : 'some' }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 font-semibold">{{ __('service::field.books_match_is.'.$part) }}</h2>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_service') }}</dt>
                    <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['service']) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_ledger') }}</dt>
                    <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['ledger']) }}</dd>
                    <dt class="font-semibold">{{ __('service::field.books_match_gap') }}</dt>
                    <dd class="text-end">
                        <x-ui.badge :tone="bccomp($m['gap'], '0', 4) === 0 ? 'success' : 'danger'">{{ \App\Core\Support\Money::format($m['gap']) }}</x-ui.badge>
                    </dd>
                    @if ($part === 'packages' && bccomp($m['expired'], '0', 4) > 0)
                        <dt class="text-(--color-ink-muted)">{{ __('service::field.books_match_expired') }}</dt>
                        <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($m['expired']) }}</dd>
                    @endif
                </dl>
            </section>
        @endforeach
    </div>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-books-deposit-rows class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.books_match_held')" :count="(string) $deposits['rows']->count()" :columns="$heldColumns" />
        </form>
        <p class="px-4 pt-2 text-xs text-(--color-ink-muted)">{{ __('service::field.books_match_rows_branch') }}</p>
        <x-ui.table :row-menu="fn ($i) => $i->job ? \App\Modules\Service\Support\ServiceRowMenu::job($i->job) : null" :empty="__('service::message.no_rows')" :rows="$deposits['rows']"
                    :compact="\App\Core\Support\Ui::compact()" :columns="$heldColumns" :row-attributes="fn ($i) => ['data-held-deposit' => $i->id]"
                    :totals="$deposits['rows']->isEmpty() ? [] : ['deposit' => \App\Core\Support\Money::format((string) $deposits['rows']->reduce(fn (string $s, $i) => bcadd($s, (string) $i->deposit_amount, 4), '0'))]"
                    :totals-label="__('service::field.books_match_rows', ['n' => $deposits['rows']->count()])" />
        <x-ui.list-totals :rows="$deposits['rows']" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
