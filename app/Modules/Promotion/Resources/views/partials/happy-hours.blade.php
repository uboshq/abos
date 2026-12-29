{{--
    ⭐ হ্যাপি আওয়ার — অফারের রোজকার সময়ের জানালা আর বার ([[HappyHours]])।
    ⓘ না বসালে অফার মেয়াদের ভিতরে সারাদিন খোলা। ⛔ বসানো/সরানো কেবল খসড়ায় — অনুমোদনকারী যা দেখে সই দেন সেটাই চলে।
--}}
@php($window = app(\App\Modules\Promotion\Services\HappyHours::class)->windowOf($offer))
@php($isDraft = $offer->status === \App\Modules\Promotion\Support\PromotionStatus::DRAFT)
<section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-1 font-semibold">{{ __('promotion::hours.title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::hours.hint') }}</p>

    @if ($window)
        <p class="text-sm">{{ substr((string) $window->from_time, 0, 5) }} – {{ substr((string) $window->to_time, 0, 5) }}
            · @if ($window->weekdays){{ collect(str_split((string) $window->weekdays))->map(fn ($d) => __('promotion::hours.day.'.$d))->implode(', ') }}@else{{ __('promotion::hours.every_day') }}@endif</p>
        @if ($isDraft)
            @can('promotion.update')
                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('promotion.hours.destroy', $offer) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" tone="danger">{{ __('promotion::hours.clear') }}</x-ui.button>
                </form>
            @endcan
        @endif
    @else
        <p class="text-sm text-(--color-ink-muted)">{{ __('promotion::hours.all_day') }}</p>
    @endif

    @if ($isDraft)
        @can('promotion.update')
            <form method="POST" action="{{ route('promotion.hours.store', $offer) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                @csrf
                <x-ui.field name="from_time" id="hours_from" type="time" :label="__('promotion::hours.from')" required />
                <x-ui.field name="to_time" id="hours_to" type="time" :label="__('promotion::hours.to')" required />
                <fieldset class="sm:col-span-3">
                    <legend class="text-sm font-medium">{{ __('promotion::hours.days') }}</legend>
                    <div class="mt-1 flex flex-wrap gap-3">
                        @foreach ([1, 2, 3, 4, 5, 6, 7] as $d)
                            <label class="flex min-h-(--spacing-touch) items-center gap-1 text-sm"><input type="checkbox" name="weekdays[]" value="{{ $d }}" class="size-4"> {{ __('promotion::hours.day.'.$d) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div><x-ui.button type="submit" tone="secondary">{{ __('promotion::hours.save') }}</x-ui.button></div>
            </form>
        @endcan
    @endif
</section>
