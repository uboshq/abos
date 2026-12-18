{{-- ⭐ E9 — পণ্যের অর্ডারপ্রতি সীমার ছোট লেখা; $limit = OrderLimits::of($shop)[$product->id] ([[OrderLimits]]); গ্যাপ ৪৫ — ক্রেতাপিছু মোট (data-per-buyer) --}}
@if ($limit)
    <p id="limit-{{ $product->id }}" class="text-xs text-(--color-ink-muted)">
        @if ($limit['min'] !== null && $limit['max'] !== null)
            {{ __('commerce::limits.hint.both', ['min' => $limit['min'], 'max' => $limit['max']]) }}
        @elseif ($limit['min'] !== null)
            {{ __('commerce::limits.hint.min', ['min' => $limit['min']]) }}
        @elseif ($limit['max'] !== null)
            {{ __('commerce::limits.hint.max', ['max' => $limit['max']]) }}
        @endif
        @if (($limit['each'] ?? null) !== null)
            <span class="block" data-per-buyer>{{ __('commerce::limits.hint.each', ['each' => $limit['each']]) }}</span>
        @endif
    </p>
@endif
@error('qty.'.$product->id)
    <p class="text-xs text-(--color-danger)">{{ $message }}</p>
@enderror
