{{-- ⭐ E2 (1 Jan 2028) — দোকান থেকে চাওয়া দর; উদ্ধৃতি খোলে বিক্রয়ের পর্দায় ([[QuoteController::index()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quote.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quote.list_note') }}</p>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::quote.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::quote.col.quotation') }}</th>
                            <th scope="col">{{ __('commerce::quote.col.shop') }}</th>
                            <th scope="col">{{ __('commerce::quote.col.buyer') }}</th>
                            <th scope="col">{{ __('commerce::quote.col.note') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quote.col.total') }}</th>
                            <th scope="col">{{ __('commerce::quote.col.status') }}</th>
                            <th scope="col">{{ __('commerce::quote.col.asked') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td class="whitespace-nowrap">
                                    @if ($canOpen && $r->quotation)
                                        <a href="{{ route('sales.quotation.show', $r->quotation->id) }}" class="underline">{{ $r->quotation->document_no }}</a>
                                    @else
                                        {{ $r->quotation?->document_no }}
                                    @endif
                                </td>
                                <td>{{ $r->storefront?->code }}</td>
                                <td>{{ $r->customer?->nameWithPoint() }}</td>
                                <td>{{ $r->note }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format(($r->quotation?->total ?? 0), 2) }}</td>
                                <td>{{ $r->quotation ? __('sales::quotation.status.'.$r->quotation->effectiveStatus()) : '' }}</td>
                                <td class="whitespace-nowrap">{{ $r->created_at?->format('d M Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
