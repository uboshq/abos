{{-- ⭐ E9 — অর্ডারপ্রতি কম আর বেশির সীমা ([[OrderLimitController]]); খালি = সীমা নেই (sv23: প্রতিটা POST ফর্মে @csrf) --}}
<form method="POST" class="flex items-center gap-1" action="{{ route('commerce.listing.limits', $row) }}">
    @csrf
    @method('PUT')
    @foreach (['min_qty' => __('commerce::limits.min'), 'max_qty' => __('commerce::limits.max'), 'max_per_buyer' => __('commerce::limits.each')] as $name => $label)
        <input type="number" name="{{ $name }}" value="{{ $row->{$name} === null ? '' : \App\Modules\Commerce\Services\OrderLimits::show($row->{$name}) }}"
               min="0" step="any" inputmode="decimal" aria-label="{{ $label }}" placeholder="{{ $label }}"
               class="w-16 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-1 py-0.5 text-end tabular-nums">
    @endforeach
    <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::limits.save') }}</button>
</form>
