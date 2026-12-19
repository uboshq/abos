{{-- ⭐ প্যাকেজের সাশ্রয় — ঋণাত্মক হলে (দাম মোট মূল্যমানের বেশি) লাল আর সতর্কতা; তালিকা আর প্যাকেজের পাতা একই লেখা --}}
@if (bccomp((string) $saving, '0', 1) < 0)
    <span class="font-semibold text-(--color-danger)" data-saving-negative title="{{ __('beauty::plan.line.over_priced') }}">{{ $saving }}% ⚠</span>
    <span class="sr-only">{{ __('beauty::plan.line.over_priced') }}</span>
@else
    {{ $saving }}%
@endif
