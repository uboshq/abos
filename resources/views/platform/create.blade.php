{{-- ⭐ প্ল্যাটফর্ম › নতুন কোম্পানি — নমুনা ৫ (মালিক, ১৩ ডিসেম্বর ২০২৬: "নতুন কোম্পানি শুধু আমি করব"); অ্যাডমিন আমন্ত্রণের লিংক পান --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $label = 'mb-1 block text-sm font-medium';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.new_company') }}</x-slot:title>
    @include('platform._nav')

    <form method="POST" action="{{ route('platform.company.store') }}" class="grid max-w-5xl gap-4 lg:grid-cols-2" data-platform-new>
        @csrf
        <section class="{{ $card }} space-y-3">
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.open_note') }}</p>
            <label class="block"><span class="{{ $label }}">{{ __('platform.business_name') }}</span>
                <input name="business_name" required maxlength="160" value="{{ old('business_name') }}" class="{{ $field }}"></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.business_type') }}</span>
                <select name="business_type" class="{{ $field }}">@foreach ($types as $t)<option value="{{ $t }}" @selected(old('business_type') === $t)>{{ __('platform.types.'.$t) }}</option>@endforeach</select></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.plan') }}</span>
                <select name="plan_id" class="{{ $field }}">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan_id') === $p->id)>{{ $p->name() }} — ৳{{ \App\Core\Support\Money::format($p->monthly_price, 0) }}{{ __('platform.per_month') }}</option>@endforeach</select></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.start') }}</span>
                <select name="start" class="{{ $field }}"><option value="trial">{{ __('platform.start_trial') }}</option><option value="active" @selected(old('start') === 'active')>{{ __('platform.start_active') }}</option></select></label>
        </section>
        <section class="{{ $card }} space-y-3">
            <label class="block"><span class="{{ $label }}">{{ __('platform.admin_name') }}</span>
                <input name="admin_name" required maxlength="120" value="{{ old('admin_name') }}" class="{{ $field }}"></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.email') }}</span>
                <input name="email" type="email" required maxlength="191" value="{{ old('email') }}" autocomplete="off" class="{{ $field }}"></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.mobile') }}</span>
                <input name="mobile" type="tel" maxlength="25" value="{{ old('mobile') }}" class="{{ $field }}"></label>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button tone="secondary" :href="route('platform.index')">{{ __('platform.cancel') }}</x-ui.button>
                <x-ui.button tone="primary" type="submit">{{ __('platform.open_and_invite') }}</x-ui.button>
            </div>
        </section>
    </form>
</x-layouts.app>
