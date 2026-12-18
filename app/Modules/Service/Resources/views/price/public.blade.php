{{-- ⭐ ফাঁক ৩৭ — মেরামতের দামের খোলা তালিকা ([[PublicPriceController]]) --}}
<x-auth.plain :title="__('service::field.price_public_title')" :lead="$company->name()">
    <form method="GET" action="{{ route('service.prices.public', ['company' => $code]) }}" class="mb-3 flex gap-2">
        <x-ui.field name="q" :value="$q" :label="__('service::field.price_public_search')" />
        <div class="self-end"><x-ui.button type="submit">{{ __('service::field.price_public_find') }}</x-ui.button></div>
    </form>
    <table class="w-full text-sm" data-public-prices>
        <thead><tr>
            <th class="py-1.5 text-start">{{ __('service::field.price_public_item') }}</th>
            <th class="py-1.5 text-end">{{ __('service::field.price_public_labour') }}</th>
            <th class="py-1.5 text-end">{{ __('service::field.price_public_warranty') }}</th>
        </tr></thead>
        <tbody>
            @forelse ($items as $i)
                <tr class="border-t border-(--color-border)">
                    <td class="py-1.5">{{ $i->label() }}</td>
                    <td class="py-1.5 text-end tabular-nums">৳{{ \App\Core\Support\Money::format((string) $i->labour_price) }}</td>
                    <td class="py-1.5 text-end">{{ $i->warranty_days ? __('service::field.price_public_days', ['n' => $i->warranty_days]) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="py-3 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('service::field.price_public_note') }}</p>
</x-auth.plain>
