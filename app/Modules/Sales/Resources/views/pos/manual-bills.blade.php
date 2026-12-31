{{-- ⭐ হাতে লেখা বিলের তালিকা — পরে কাউন্টারে তোলা বিল (অ্যাপোলোর Manual Bill List, ১৮ ডিসেম্বর ২০২৬) --}}
@php use App\Core\Support\Money; @endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::counter.mb_list') }}</x-slot:title>

    <div class="mx-auto max-w-6xl p-4" data-manual-bills>
        <div class="mb-3 flex items-center justify-between gap-3">
            <h1 data-page-title class="text-lg font-semibold">{{ __('sales::counter.mb_list') }}</h1>
            <a href="{{ route('sales.pos.index', ['counter' => 1]) }}" class="text-sm underline">{{ __('sales::counter.mb_back') }}</a>
        </div>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('sales::counter.mb_list_sub') }}</p>

        <x-ui.filtered-list :filters="\App\Core\ListFilter\Facets::panel([])">
        @if ($bills->isEmpty())
            <p class="rounded-lg border border-(--color-border) p-6 text-center text-(--color-ink-muted)">{{ __('sales::counter.mb_none') }}</p>
        @else
            <table class="ui-lines w-full tabular-nums">
                <thead>
                    <tr>
                        <th scope="col">{{ __('sales::counter.mb_hand_no') }}</th>
                        <th scope="col">{{ __('sales::counter.mb_date') }}</th>
                        <th scope="col">{{ __('sales::counter.mb_bill_no') }}</th>
                        <th scope="col">{{ __('sales::counter.mb_customer') }}</th>
                        <th scope="col" class="text-right">{{ __('sales::counter.mb_total') }}</th>
                        <th scope="col">{{ __('sales::counter.mb_by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($bills as $bill)
                        <tr>
                            <td><b>{{ $bill->manual_no }}</b></td>
                            <td>{{ $bill->trx_date?->format('d-m-Y') }}</td>
                            <td><a href="{{ route('sales.invoice.show', $bill) }}" class="underline">{{ $bill->document_no }}</a></td>
                            <td>{{ $bill->customer?->nameAtCounter() }}</td>
                            <td class="text-right">৳{{ Money::format((string) $bill->total) }}</td>
                            <td>{{ $bill->creator?->name }} · {{ $bill->created_at?->format('d-m-Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        </x-ui.filtered-list>
    </div>
</x-layouts.app>
