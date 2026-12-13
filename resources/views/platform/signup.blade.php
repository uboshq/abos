{{--
    ⭐ নিজে নিবন্ধন আর অনুরোধ — গ্রাহকের দুই পথ (মালিক, ১৩ ডিসেম্বর ২০২৬; নমুনা ৬)।
    ⓘ নিবন্ধন সাথে সাথে ১৪ দিনের ট্রায়াল খোলে; অনুরোধ প্ল্যাটফর্মের অনুমোদনের সারিতে যায়।
    ⛔ `website` ঘরটা মানুষের চোখে লুকানো ফাঁদ — যন্ত্র ভরলে কিছুই হয় না।
--}}
@php
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $label = 'mb-1 block text-sm font-medium';
@endphp
<x-auth.plain :title="__('platform.signup_title')" :lead="__('platform.signup_lede')">
    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">
            <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if (session('requested'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ __('platform.requested') }}</div>
    @endif

    <form method="POST" action="{{ route('platform.signup.store') }}" class="space-y-3" data-platform-signup>
        @csrf
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden">
        <label class="block"><span class="{{ $label }}">{{ __('platform.business_name') }}</span>
            <input name="business_name" required maxlength="160" value="{{ old('business_name') }}" class="{{ $field }}"></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.business_type') }}</span>
            <select name="business_type" class="{{ $field }}">@foreach ($types as $t)<option value="{{ $t }}" @selected(old('business_type') === $t)>{{ __('platform.types.'.$t) }}</option>@endforeach</select></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.plan') }}</span>
            <select name="plan_id" class="{{ $field }}">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan_id') === $p->id)>{{ $p->name() }} — ৳{{ \App\Core\Support\Money::format($p->monthly_price, 0) }}{{ __('platform.per_month') }} · {{ __('platform.people_n', ['n' => $p->max_users]) }} · {{ __('platform.branches_n', ['n' => $p->max_branches]) }}</option>@endforeach</select></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.your_name') }}</span>
            <input name="contact_name" required maxlength="120" value="{{ old('contact_name') }}" autocomplete="name" class="{{ $field }}"></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.mobile') }}</span>
            <input name="mobile" type="tel" required maxlength="25" value="{{ old('mobile') }}" autocomplete="tel" class="{{ $field }}"></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.email') }}</span>
            <input name="email" type="email" required maxlength="191" value="{{ old('email') }}" autocomplete="email" class="{{ $field }}"></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.password') }}</span>
            <input name="password" type="password" required minlength="12" autocomplete="new-password" aria-describedby="pw-hint" class="{{ $field }}">
            <span id="pw-hint" class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('platform.password_hint') }}</span></label>
        <label class="block"><span class="{{ $label }}">{{ __('platform.password_again') }}</span>
            <input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="{{ $field }}"></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="terms" value="1" required> {{ __('platform.terms') }}</label>
        <x-ui.button tone="primary" type="submit" class="w-full">{{ __('platform.signup_go') }}</x-ui.button>
    </form>

    <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-(--color-brand-600) hover:underline">{{ __('platform.have_account') }}</a></p>

    <details class="mt-6 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-platform-request-form>
        <summary class="cursor-pointer font-medium">{{ __('platform.request_title') }}</summary>
        <p class="my-2 text-sm text-(--color-ink-muted)">{{ __('platform.request_note') }}</p>
        <form method="POST" action="{{ route('platform.request.store') }}" class="space-y-3">
            @csrf
            <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden">
            <input name="business_name" required maxlength="160" placeholder="{{ __('platform.business_name') }}" aria-label="{{ __('platform.business_name') }}" class="{{ $field }}">
            <select name="business_type" aria-label="{{ __('platform.business_type') }}" class="{{ $field }}">@foreach ($types as $t)<option value="{{ $t }}">{{ __('platform.types.'.$t) }}</option>@endforeach</select>
            <input name="contact_name" required maxlength="120" placeholder="{{ __('platform.your_name') }}" aria-label="{{ __('platform.your_name') }}" class="{{ $field }}">
            <input name="mobile" type="tel" required maxlength="25" placeholder="{{ __('platform.mobile') }}" aria-label="{{ __('platform.mobile') }}" class="{{ $field }}">
            <input name="email" type="email" required maxlength="191" placeholder="{{ __('platform.email') }}" aria-label="{{ __('platform.email') }}" class="{{ $field }}">
            <input name="note" maxlength="500" placeholder="{{ __('platform.note') }}" aria-label="{{ __('platform.note') }}" class="{{ $field }}">
            <x-ui.button tone="secondary" type="submit" class="w-full">{{ __('platform.request_go') }}</x-ui.button>
        </form>
    </details>
</x-auth.plain>
