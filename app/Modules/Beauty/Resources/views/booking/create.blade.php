{{--
    ⭐ রিসেপশন থেকে নতুন বুকিং — ধাপ ১: সেবা, কর্মী, দিন → খালি সময়; ধাপ ২: সময় বেছে গ্রাহকের ফোন দিয়ে বুক (নমুনা B0, ট্যাব ৪)।
    ⓘ খালি সময় বুকিং ইঞ্জিনের; এখানে কোনো হিসাব নেই।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.new_booking') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::menu.new_booking')" />
    <x-ui.errors />

    <form method="GET" class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 sm:grid-cols-4 sm:items-end" data-boxed data-booking-find>
        <x-ui.select name="service_id" :label="__('beauty::booking.service')" :options="$services" :selected="$serviceId" required />
        <x-ui.select name="professional_id" :label="__('beauty::booking.professional')" :options="$pros" :selected="$proId" :placeholder="__('beauty::booking.any_pro')" />
        <div>
            <label class="mb-1 block text-sm" for="booking-date">{{ __('beauty::booking.date') }}</label>
            <x-ui.date name="date" id="booking-date" :value="$date" />
        </div>
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::booking.find') }}</x-ui.button>
    </form>

    @if ($serviceId !== null)
        @if ($starts === [])
            <x-ui.empty-state :message="__('beauty::booking.none_free')" />
        @else
            <form method="POST" action="{{ route('beauty.booking.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-boxed data-booking-make>
                @csrf
                <input type="hidden" name="service_id" value="{{ $serviceId }}">
                <input type="hidden" name="professional_id" value="{{ $proId }}">
                <input type="hidden" name="form_key" value="{{ $formKey }}">

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">{{ __('beauty::booking.pick_time') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($starts as $i => $s)
                            <label class="flex cursor-pointer items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm" data-free-start="{{ $s['label'] }}">
                                <input type="radio" name="starts_at" value="{{ $s['value'] }}" @checked($i === 0) required>
                                <span><b>{{ $s['label'] }}</b>@if ($proId === null && $s['pro'] !== '') · {{ $s['pro'] }}@endif</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-3">
                    <x-ui.field name="phone" :label="__('beauty::booking.phone')" type="tel" />
                    <x-ui.field name="name" :label="__('beauty::booking.name')" />
                    <x-ui.field name="notes" :label="__('beauty::booking.notes')" />
                </div>

                <div>
                    <x-ui.button type="submit">{{ __('beauty::booking.book') }}</x-ui.button>
                </div>
            </form>
        @endif
    @endif
</x-layouts.app>
