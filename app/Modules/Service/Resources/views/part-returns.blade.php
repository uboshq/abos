{{-- ⭐ সার্ভিসের ফাঁক ২০৪ — যন্ত্রাংশ ফেরতের মিল ([[PartReturnListController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.part_returns_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.part_returns_title')" :subtitle="__('service::field.part_returns_credited', ['amount' => \App\Core\Support\Money::format($credited)])" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-56"><x-ui.select name="show" :label="__('service::field.show')" :options="['open' => __('service::field.part_returns_open'), 'all' => __('service::field.part_returns_all')]" :selected="$show" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-part-returns class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($rows->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.part_returns_empty') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.picklist_part') }}</th>
                    <th class="text-end">{{ __('service::field.qty') }}</th>
                    <th class="text-start">{{ __('service::field.part_return_paper') }}</th>
                    <th class="text-start">{{ __('service::field.part_return_where') }}</th>
                    <th class="text-end">{{ __('service::field.part_return_credit') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        @php($where = $r->settlement())
                        @php($tone = match ($where) { 'credited', 'replaced' => 'success', 'cancelled' => 'danger', 'not_sent' => 'draft', default => 'pending' })
                        <tr class="border-t border-(--color-border)" data-part-return-row="{{ $r->id }}" data-settlement="{{ $where }}">
                            <td>@if ($r->job)<a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r->job->id]) }}">{{ $r->job->document_no }}</a>@endif</td>
                            <td>{{ $r->product?->code }} · {{ $r->product?->name() }}</td>
                            <td class="text-end tabular-nums">{{ rtrim(rtrim((string) $r->qty, '0'), '.') }}</td>
                            <td>@if ($r->purchaseReturn)<a class="text-(--color-link) hover:underline" href="{{ route('purchase.return.show', $r->purchaseReturn) }}">{{ $r->purchaseReturn->document_no }}</a>@endif</td>
                            <td>
                                <x-ui.badge :tone="$tone">{{ __('service::field.part_return_is.'.$where) }}</x-ui.badge>
                                @if ($where === 'awaiting_replacement')
                                    <form method="POST" action="{{ route('service.part_returns.replaced', $r) }}" class="inline" data-part-replaced>
                                        @csrf
                                        <button type="submit" class="ms-2 text-xs font-medium text-(--color-link) hover:underline">{{ __('service::field.part_replacement_in') }}</button>
                                    </form>
                                @endif
                            </td>
                            <td class="text-end tabular-nums">{{ $where === 'credited' ? \App\Core\Support\Money::format((string) $r->purchaseReturn?->total) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="5">{{ __('service::field.part_returns_lines', ['n' => $rows->count(), 'all' => $rows->total()]) }}</td>
                    <td class="text-end tabular-nums" data-part-returns-total>{{ \App\Core\Support\Money::format((string) $rows->getCollection()->filter(fn ($r) => $r->settlement() === 'credited')->reduce(fn (string $s, $r) => bcadd($s, (string) ($r->purchaseReturn?->total ?? '0'), 4), '0')) }}</td>
                </tr></tfoot>
            </table>
            @error('replaced')<p class="mt-2 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
            <x-ui.list-totals :rows="$rows" />
            <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
        @endif
    </section>
</x-layouts.app>
