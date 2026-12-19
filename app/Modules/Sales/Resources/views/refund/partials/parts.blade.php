{{-- ⓘ ফেরতের পথগুলো — কোন পথে কত, রেফারেন্স ([[CounterRefund]] parts) --}}
@php($partMethods = \App\Modules\MasterData\Models\PaymentMethod::query()->whereKey(array_filter(array_column((array) $refund->parts, 'method_id')))->get()->keyBy('id'))
<ul class="grid gap-1 text-sm" data-refund-parts>
    @foreach ((array) $refund->parts as $part)
        @php($partMethod = filled($part['method_id'] ?? null) ? $partMethods->get((int) $part['method_id']) : null)
        <li class="flex gap-3">
            <span>{{ $partMethod === null ? __('sales::field.cash') : (app()->getLocale() === 'bn' && filled($partMethod->name_bn) ? $partMethod->name_bn : $partMethod->name_en) }}</span>
            <span class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) ($part['amount'] ?? '0')) }}</span>
            @if (filled($part['reference'] ?? null))<span class="text-(--color-ink-muted)">{{ $part['reference'] }}</span>@endif
        </li>
    @endforeach
</ul>
