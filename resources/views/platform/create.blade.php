{{-- ⭐ প্ল্যাটফর্ম › নতুন কোম্পানি — ৬ ঘর এক পাতায় (মালিক ১৫ ডিসেম্বর ২০২৬: "নতুন কোম্পানির ফর্মে অনেক ফিল্ড নাই"):
     ১ ব্যবসা · ২ আইনি নম্বর · ৩ ঠিকানা ও যোগাযোগ · ৪ প্ল্যান ও বিল (কুপন) · ৫ সুপার অ্যাডমিন · ৬ খোলার পরে (শুরুর তথ্য আনা) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $label = 'mb-1 block text-sm font-medium';
    $step = 'mb-2 flex items-center gap-2 font-semibold';
    $num = 'grid size-6 place-items-center rounded-full bg-(--color-brand-500) text-xs text-white';
    $in = fn (string $name, string $text, string $type = 'text', bool $req = false, int $max = 191) => '<label class="block"><span class="'.$label.'">'.e($text).($req ? ' *' : '').'</span><input name="'.$name.'" type="'.$type.'" maxlength="'.$max.'" value="'.e((string) old($name)).'"'.($req ? ' required' : '').' class="'.$field.'"></label>';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.new_company') }}</x-slot:title>
    @include('platform._nav')
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.open_note') }}</p>
    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif

    <form method="POST" action="{{ route('platform.company.store') }}" class="grid max-w-6xl gap-4 lg:grid-cols-2" data-platform-new>
        @csrf
        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">১</span>{{ __('platform.wiz.business') }}</h2>
            <label class="block"><span class="{{ $label }}">{{ __('platform.business_name') }} *</span>
                <input name="business_name" required maxlength="160" value="{{ old('business_name') }}" class="{{ $field }}"></label>
            {!! $in('name_bn', __('platform.edit.name_bn')) !!}
            {!! $in('legal_name', __('platform.edit.legal_name')) !!}
            <label class="block"><span class="{{ $label }}">{{ __('platform.business_type') }} *</span>
                <select name="business_type" class="{{ $field }}">@foreach ($types as $t)<option value="{{ $t }}" @selected(old('business_type') === $t)>{{ __('platform.types.'.$t) }}</option>@endforeach</select></label>
            {{-- ⭐ more kinds besides the main one (owner, 20 Dec 2026) - one set-up for all of them together --}}
            <fieldset data-platform-more-kinds>
                <legend class="{{ $label }}">{{ __('platform.kind.more_kinds') }}</legend>
                <span class="grid gap-1 text-sm sm:grid-cols-2">
                    @foreach ($types as $t)
                        <label class="flex items-center gap-2"><input type="checkbox" name="business_kinds[]" value="{{ $t }}" @checked(in_array($t, (array) old('business_kinds', []), true))> {{ __('platform.types.'.$t) }}</label>
                    @endforeach
                </span>
            </fieldset>
        </section>

        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">২</span>{{ __('platform.edit.legal') }}</h2>
            {!! $in('bin', __('platform.edit.bin'), 'text', false, 32) !!}
            {!! $in('tin', __('platform.edit.tin'), 'text', false, 32) !!}
            {!! $in('trade_licence', __('platform.edit.trade_licence'), 'text', false, 64) !!}
        </section>

        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">৩</span>{{ __('platform.edit.contact') }}</h2>
            {!! $in('address_bn', __('platform.edit.address_bn'), 'text', false, 500) !!}
            {!! $in('district', __('platform.edit.district'), 'text', false, 60) !!}
            <div class="grid gap-3 sm:grid-cols-2">{!! $in('company_phone', __('platform.edit.phone'), 'tel', false, 25) !!}{!! $in('company_email', __('platform.edit.email'), 'email') !!}</div>
        </section>

        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">৪</span>{{ __('platform.wiz.plan_billing') }}</h2>
            <label class="block"><span class="{{ $label }}">{{ __('platform.plan') }} *</span>
                <select name="plan_id" class="{{ $field }}">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected((int) old('plan_id') === $p->id)>{{ $p->name() }} — ৳{{ \App\Core\Support\Money::format($p->monthly_price, 0) }}{{ __('platform.per_month') }} · {{ __('platform.plan_limits_short', ['users' => $p->max_users, 'branches' => $p->max_branches, 'companies' => $p->max_companies ?? '∞']) }}</option>@endforeach</select></label>
            {{-- ⓘ প্ল্যানই সীমা ঠিক করে — মানুষ, শাখা, কোম্পানি; এক শাখার প্ল্যানে শাখার প্রশ্ন নেই, প্রধান শাখা নিজেই খোলে ([[PlatformDesk::open()]]) --}}
            <p class="text-xs text-(--color-ink-muted)" data-plan-sets-limits>{{ __('platform.plan_sets_limits') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block"><span class="{{ $label }}">{{ __('platform.start') }}</span>
                    <select name="start" class="{{ $field }}"><option value="trial">{{ __('platform.start_trial') }}</option><option value="active" @selected(old('start') === 'active')>{{ __('platform.start_active') }}</option></select></label>
                <label class="block"><span class="{{ $label }}">{{ __('platform.edit.billing_cycle') }}</span>
                    <select name="billing_cycle" class="{{ $field }}"><option value="monthly">{{ __('platform.edit.monthly') }}</option><option value="yearly" @selected(old('billing_cycle') === 'yearly')>{{ __('platform.edit.yearly') }}</option></select></label>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">{!! $in('billing_email', __('platform.edit.billing_email'), 'email') !!}{!! $in('billing_phone', __('platform.edit.billing_phone'), 'tel', false, 25) !!}</div>
            {!! $in('coupon', __('platform.coupon.code'), 'text', false, 32) !!}
        </section>

        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">৫</span>{{ __('platform.wiz.super_admin') }}</h2>
            <label class="block"><span class="{{ $label }}">{{ __('platform.admin_name') }} *</span>
                <input name="admin_name" required maxlength="120" value="{{ old('admin_name') }}" class="{{ $field }}"></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.email') }} *</span>
                <input name="email" type="email" required maxlength="191" value="{{ old('email') }}" autocomplete="off" class="{{ $field }}"></label>
            <label class="block"><span class="{{ $label }}">{{ __('platform.mobile') }}</span>
                <input name="mobile" type="tel" maxlength="25" value="{{ old('mobile') }}" class="{{ $field }}"></label>
        </section>

        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $step }}"><span class="{{ $num }}">৬</span>{{ __('platform.wiz.after') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.wiz.after_note') }}</p>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button tone="secondary" :href="route('platform.index')">{{ __('platform.cancel') }}</x-ui.button>
                <x-ui.button tone="primary" type="submit">{{ __('platform.open_and_invite') }}</x-ui.button>
            </div>
        </section>
    </form>
</x-layouts.app>
