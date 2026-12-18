{{-- ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের পাতায় এখনকার স্বাস্থ্য, প্রতিটি কাটা-যোগ কারণসহ ([[CustomerHealth::now()]]) --}}
<section data-customer-health class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('crm::health.panel_title') }}</h2>
    <p class="text-sm"><strong class="tabular-nums">{{ $health['score'] }}</strong> / 100 · {{ __('crm::health.bands.' . $health['band']) }}</p>
    @if ($health['reasons'] !== [])
        <ul class="mt-2 list-disc ps-5 text-sm">
            @foreach ($health['reasons'] as $reason)
                <li>{{ __('crm::health.reasons.' . $reason['code']) }} <span class="tabular-nums text-(--color-ink-muted)">({{ $reason['points'] > 0 ? '+' : '' }}{{ $reason['points'] }})</span></li>
            @endforeach
        </ul>
    @else
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('crm::health.all_good') }}</p>
    @endif
    <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('crm::health.rules_note') }}</p>
</section>
