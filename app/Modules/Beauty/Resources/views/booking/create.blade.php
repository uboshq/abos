{{--
    ⭐ রিসেপশন থেকে নতুন বুকিং — ধাপ ১: সেবা, কর্মী, দিন → খালি সময়; ধাপ ২: সময় বেছে গ্রাহকের ফোন দিয়ে বুক (নমুনা B0, ট্যাব ৪)।
    ⓘ খালি সময় বুকিং ইঞ্জিনের; এখানে কোনো হিসাব নেই।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.new_booking') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::menu.new_booking')" />
    <x-ui.errors />

    <form method="GET" class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 sm:grid-cols-4 sm:items-end" data-boxed data-booking-find>
        <x-ui.select name="service_id" :label="__('beauty::desk.service')" :options="$services" :selected="$serviceId" required />
        <x-ui.select name="professional_id" :label="__('beauty::desk.professional')" :options="$pros" :selected="$proId" :placeholder="__('beauty::desk.any_pro')" />
        <div>
            <label class="mb-1 block text-sm" for="booking-date">{{ __('beauty::desk.date') }}</label>
            <x-ui.date name="date" id="booking-date" :value="$date" />
        </div>
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::desk.find') }}</x-ui.button>
    </form>

    @if ($serviceId !== null)
        @if ($starts === [])
            <x-ui.empty-state :message="__('beauty::desk.none_free')" />
        @else
            <form method="POST" action="{{ route('beauty.booking.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-boxed data-booking-make>
                @csrf
                <input type="hidden" name="service_id" value="{{ $serviceId }}">
                <input type="hidden" name="professional_id" value="{{ $proId }}">
                <input type="hidden" name="form_key" value="{{ $formKey }}">

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">{{ __('beauty::desk.pick_time') }}</legend>
                    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::desk.snug_hint') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($starts as $i => $s)
                            <label class="flex cursor-pointer items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm" data-free-start="{{ $s['label'] }}">
                                <input type="radio" name="starts_at" value="{{ $s['value'] }}" @checked($i === 0) required>
                                <span><b>{{ $s['label'] }}</b>@if ($proId === null && $s['pro'] !== '') · {{ $s['pro'] }}@endif @if ($s['snug'])<span class="text-(--color-success)" data-snug>★ {{ __('beauty::desk.snug') }}</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-3">
                    <x-ui.field name="phone" :label="__('beauty::desk.phone')" type="tel" />
                    <x-ui.field name="name" :label="__('beauty::desk.name')" />
                    <x-ui.field name="notes" :label="__('beauty::desk.notes')" />
                </div>

                {{-- ⭐ নিয়মিত বুকিং — খালি রাখলে একবারই --}}
                <div class="grid gap-3 sm:grid-cols-3" data-booking-repeat>
                    <x-ui.select name="repeat_weeks" :label="__('beauty::desk.repeat.every')" :options="$repeatWeeks" placeholder="-" />
                    <x-ui.field name="repeat_times" :label="__('beauty::desk.repeat.times')" type="number" inputmode="numeric" min="2" max="12" />
                </div>

                {{-- ⭐ দলগত/কাপল বুকিং — সঙ্গীরা একই সময়ে, প্রত্যেকের নিজের কর্মী; খালি রাখলে একজনই --}}
                <fieldset class="grid gap-3" data-booking-group>
                    <legend class="text-sm font-semibold">{{ __('beauty::desk.group.title') }}</legend>
                    <p class="text-sm text-(--color-text-muted)">{{ __('beauty::desk.group.hint') }}</p>
                    @for ($g = 0; $g < 3; $g++)
                        <div class="grid gap-3 sm:grid-cols-4">
                            <x-ui.select name="guests[{{ $g }}][service_id]" :label="__('beauty::desk.service')" :options="$services" placeholder="-" />
                            <x-ui.select name="guests[{{ $g }}][professional_id]" :label="__('beauty::desk.professional')" :options="$pros" :placeholder="__('beauty::desk.any_pro')" />
                            <x-ui.field name="guests[{{ $g }}][name]" :label="__('beauty::desk.name')" />
                            <x-ui.field name="guests[{{ $g }}][phone]" :label="__('beauty::desk.phone')" type="tel" />
                        </div>
                    @endfor
                    <label class="flex items-center gap-2"><input type="checkbox" name="same_room" value="1" @checked(old('same_room'))> <span>{{ __('beauty::desk.group.same_room') }}</span></label>
                </fieldset>

                <div>
                    <x-ui.button type="submit">{{ __('beauty::desk.book') }}</x-ui.button>
                </div>
            </form>
        @endif
    @endif
</x-layouts.app>
