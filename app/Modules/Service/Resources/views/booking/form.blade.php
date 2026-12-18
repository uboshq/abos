{{-- ⭐ ১৮ ডিসেম্বর — অনলাইনে মেরামতের অনুরোধ, লগইন ছাড়া ([[BookingController::form()]]) --}}
@php
    use App\Modules\Service\Models\Booking;

    $here ??= null;
@endphp
<x-auth.plain :title="$here ? __('service::field.self_intake_title') : __('service::field.book_title')" :lead="($company?->name() ?? '').' · '.($here ? __('service::field.self_intake_lead') : __('service::field.book_lead'))">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <form method="POST" action="{{ $here ? route('service.book.here.store', ['company' => $code, 'branch' => $here]) : route('service.book.store', ['company' => $code]) }}" class="grid gap-3">
        @csrf
        {{-- ⓘ ফাঁদ-ঘর: মানুষ দেখেন না, যন্ত্র ভরে --}}
        <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <x-ui.field name="name" :label="__('service::field.customer_name')" required />
        <x-ui.field name="phone" type="tel" :label="__('service::field.customer_phone')" required />
        <div class="grid grid-cols-2 gap-2">
            <x-ui.field name="brand" :label="__('service::field.brand')" />
            <x-ui.field name="model" :label="__('service::field.model')" />
        </div>
        <div>
            <label for="problem" class="text-sm font-medium">{{ __('service::field.problem') }}</label>
            <textarea id="problem" name="problem" rows="3" required maxlength="2000"
                class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('problem') }}</textarea>
            @error('problem')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
        </div>
        @unless ($here)
        <div class="grid grid-cols-2 gap-2">
            <x-ui.field name="preferred_on" type="date" :label="__('service::field.preferred_on')" />
            <x-ui.select name="preferred_slot" :label="__('service::field.preferred_slot')" :placeholder="'—'"
                :options="collect(Booking::SLOTS)->mapWithKeys(fn ($s) => [$s => __('service::field.slot_is.'.$s)])->all()" />
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="home_visit" value="1" @checked(old('home_visit'))> {{ __('service::field.home_visit') }}</label>
        <x-ui.field name="address" :label="__('service::field.address')" />
        @endunless
        <x-ui.button type="submit" tone="primary" class="w-full">{{ __('service::field.book_button') }}</x-ui.button>
    </form>
</x-auth.plain>
