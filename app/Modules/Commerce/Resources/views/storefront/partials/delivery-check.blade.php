{{-- ⭐ গ্যাপ ৪৮ — "আপনার এলাকায় ডেলিভারি": GET ফর্ম (কোনো JS নয়), ফল সার্ভারে [[DeliveryCheck]]; $check = null হলে কেবল ফর্ম --}}
<section data-delivery-check aria-labelledby="delivery-check-title" class="space-y-1 text-sm">
    <h2 id="delivery-check-title" class="font-medium">{{ __('commerce::delivery_check.title') }}</h2>
    <form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2">
        <label for="delivery-area" class="sr-only">{{ __('commerce::delivery_check.area') }}</label>
        <input id="delivery-area" type="text" name="area" list="delivery-areas" maxlength="{{ \App\Modules\Commerce\Services\DeliveryCheck::MAX_AREA }}"
               value="{{ $check['area'] ?? '' }}" placeholder="{{ __('commerce::delivery_check.area') }}" autocomplete="address-level2"
               class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
        <datalist id="delivery-areas">
            @foreach ($areas as $a)
                <option value="{{ $a }}"></option>
            @endforeach
        </datalist>
        <button type="submit" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1">{{ __('commerce::delivery_check.check') }}</button>
    </form>
    @if ($check)
        <p role="status" data-delivery-state="{{ $check['state'] }}" @class(['text-(--color-danger)' => $check['state'] === 'none', 'text-(--color-ink-muted)' => $check['state'] === 'ask'])>
            @if ($check['state'] === 'hub')
                {{ __('commerce::delivery_check.hub', ['area' => $check['area'], 'n' => $check['minutes']]) }}
            @elseif ($check['state'] === 'zone')
                {{ __('commerce::delivery_check.zone', ['area' => $check['area'], 'charge' => $shop->currency.' '.\App\Core\Support\Money::format($check['charge'], 2)]) }}
                @if ($check['on'])
                    {{ __('commerce::delivery_check.by', ['day' => \App\Modules\Commerce\Services\DeliveryCheck::day($check['on'])]) }}
                @endif
            @else
                {{ __('commerce::delivery_check.'.$check['state'], ['area' => $check['area']]) }}
            @endif
            @if ($check['free_over'] ?? null)
                <span data-delivery-free>{{ __('commerce::delivery_check.free_over', ['min' => $shop->currency.' '.\App\Core\Support\Money::format($check['free_over'], 2)]) }}</span>
            @endif
        </p>
    @endif
</section>
