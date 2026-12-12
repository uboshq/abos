{{-- ⓘ একটা দাম বদলের কাগজের অবস্থার ফিতা — তালিকা, দেখা আর ছাপায় এক ([[PriceChange::shownStatus()]]) --}}
@php
    $state = $doc->shownStatus();
    [$tone, $word] = match ($state) {
        \App\Modules\Sales\Models\PriceChange::APPLIED => ['t-g', __('sales::price_change.state_applied')],
        \App\Modules\Sales\Models\PriceChange::PARTLY => ['t-g', __('sales::price_change.state_partly', ['n' => $doc->skipped_count])],
        \App\Modules\Sales\Models\PriceChange::REJECTED => ['t-r', __('sales::price_change.state_rejected')],
        \App\Modules\Sales\Models\PriceChange::CANCELLED => ['t-r', __('sales::price_change.state_cancelled')],
        default => ['t-a', __('sales::price_change.state_pending')],
    };
@endphp
<span class="tag {{ $tone }}" data-state="{{ $state }}">{{ $word }}</span>
