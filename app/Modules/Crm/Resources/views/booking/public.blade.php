{{-- ⭐ গ্রাহকের বুকিং-পাতা ([[BookingPublicController]]) — খালি সময় বেছে নাম আর ফোন --}}
<x-auth.plain :title="$page->title" :lead="($company?->name() ?? '') . ($owner ? ' · ' . $owner : '')">
    <x-ui.errors />

    @if ($slots->isEmpty())
        <p class="text-sm text-(--color-ink-muted)">{{ __('crm::booking.no_slots') }}</p>
    @else
        <form method="POST" action="{{ route('crm.book.take', $token) }}" class="grid gap-3">
            @csrf
            <p class="text-sm">{{ __('crm::booking.minutes', ['n' => $page->duration_minutes]) }} @if ($page->location) · {{ $page->location }}@endif</p>
            <fieldset class="grid gap-2">
                <legend class="mb-1 text-sm font-medium">{{ __('crm::booking.pick') }}</legend>
                @foreach ($slots as $day => $times)
                    <div>
                        <p class="mb-1 text-xs text-(--color-ink-muted)">{{ \Carbon\CarbonImmutable::parse($day)->format('D, d M Y') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($times as $t)
                                <label class="flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm tabular-nums">
                                    <input type="radio" name="slot" value="{{ $t->format('Y-m-d H:i') }}" required @checked(old('slot') === $t->format('Y-m-d H:i'))>
                                    {{ $t->format('H:i') }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </fieldset>
            <x-ui.field name="name" :label="__('crm::booking.your_name')" :value="old('name')" required />
            <x-ui.field name="phone" type="tel" :label="__('crm::booking.phone')" :value="old('phone')" />
            <x-ui.field name="email" type="email" :label="__('crm::booking.email')" :value="old('email')" />
            <div class="block">
                <label for="crm-booking-public-note" class="mb-1 block text-sm font-medium">{{ __('crm::booking.your_note') }}</label>
                <textarea id="crm-booking-public-note" name="note" rows="3" maxlength="1000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('note') }}</textarea>
            </div>
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('crm::booking.book') }}</x-ui.button>
        </form>
    @endif
</x-auth.plain>
