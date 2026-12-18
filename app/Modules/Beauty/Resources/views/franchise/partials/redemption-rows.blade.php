{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — বিবরণীর সারি (পর্দা আর কাগজ দুটোতেই) --}}
<table class="ui-list w-full">
    <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('beauty::franchise.xr.f.redeemed_on') }}</th><th class="text-start">{{ __('beauty::franchise.xr.f.kind') }}</th><th class="text-start">{{ __('beauty::franchise.xr.f.reference') }}</th><th class="num">{{ __('beauty::franchise.xr.f.value') }}</th><th class="num">{{ __('beauty::franchise.xr.f.rate') }}</th><th class="num">{{ __('beauty::franchise.xr.f.payable') }}</th></tr></thead>
    <tbody>
        @foreach ($rows as $r)
            <tr class="border-t border-(--color-border)" data-redemption="{{ $r->id }}">
                <td class="tabular-nums">{{ $r->redeemed_at?->format('d/m/Y') }}</td>
                <td>{{ __('beauty::franchise.xr.kind.'.$r->kind) }}</td>
                <td>{{ $r->reference ?: '—' }}</td>
                <td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) $r->value) }}</td>
                <td class="num tabular-nums">{{ rtrim(rtrim((string) $r->rate_percent, '0'), '.') }}</td>
                <td class="num tabular-nums">{{ \App\Core\Support\Money::format((string) $r->payable) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot><tr class="border-t border-(--color-border) font-semibold"><td colspan="3">{{ __('beauty::franchise.xr.f.total') }} ({{ $rows->count() }})</td><td class="num tabular-nums">{{ \App\Core\Support\Money::format($grand['value']) }}</td><td></td><td class="num tabular-nums" data-redemption-total>{{ \App\Core\Support\Money::format($grand['payable']) }}</td></tr></tfoot>
</table>
