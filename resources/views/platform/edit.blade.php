{{-- ⭐ প্ল্যাটফর্ম › কোম্পানির তথ্য সম্পাদনা — এক পাতায় পরিচয়, আইনি নম্বর, যোগাযোগ, বিল (১৫ ডিসেম্বর ২০২৬); প্রতিটা বদল কাজের খাতায় --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $v = fn (string $f) => old($f, $company->getAttribute($f));
    $text = function (string $f, string $type = 'text', bool $required = false) use ($field, $v) {
        return '<label class="block text-sm">'.e(__('platform.edit.'.$f)).'<input type="'.$type.'" name="'.$f.'" value="'.e((string) $v($f)).'"'.($required ? ' required' : '').' class="'.$field.'"></label>';
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.edit.title') }} — {{ $company->name() }}</x-slot:title>
    @include('platform._nav')

    <h1 data-page-title class="mb-4 text-xl font-semibold">{{ __('platform.edit.title') }} — {{ $company->name() }} <span class="text-sm font-normal text-(--color-ink-muted)">{{ $company->code }}</span></h1>

    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif

    <form method="POST" action="{{ route('platform.company.update', $company) }}" data-platform-company-edit>
        @csrf
        @method('PUT')
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="{{ $card }} space-y-3">
                <h2 class="font-semibold">{{ __('platform.edit.identity') }}</h2>
                {!! $text('name_en', 'text', true) !!}
                {!! $text('name_bn') !!}
                {!! $text('legal_name') !!}
                {{-- ⓘ ধরন এখানে বদলায় না — বদলালে মডিউল, ভূমিকা, সেটিংও বদলায়, তাই আগে দেখে আলাদা পাতায় (২০ ডিসেম্বর ২০২৬) --}}
                <p class="text-sm" data-platform-edit-kind>{{ __('platform.col_type') }}: {{ $company->business_type ? __('platform.types.'.$company->business_type) : '—' }}
                    · <a href="{{ route('platform.company.kind', $company) }}" class="text-(--color-link) hover:underline">{{ __('platform.kind.change') }}</a></p>
            </section>
            <section class="{{ $card }} space-y-3">
                <h2 class="font-semibold">{{ __('platform.edit.legal') }}</h2>
                {!! $text('bin') !!}
                {!! $text('tin') !!}
                {!! $text('trade_licence') !!}
            </section>
            <section class="{{ $card }} space-y-3">
                <h2 class="font-semibold">{{ __('platform.edit.contact') }}</h2>
                {!! $text('address_bn') !!}
                {!! $text('address_en') !!}
                {!! $text('district') !!}
                <div class="grid gap-3 sm:grid-cols-2">{!! $text('phone', 'tel') !!}{!! $text('email', 'email') !!}</div>
            </section>
            <section class="{{ $card }} space-y-3">
                <h2 class="font-semibold">{{ __('platform.edit.billing') }}</h2>
                <label class="block text-sm">{{ __('platform.col_plan') }}
                    <select name="platform_plan_id" class="{{ $field }}"><option value="">—</option>
                        @foreach ($plans as $p)<option value="{{ $p->id }}" @selected((string) $v('platform_plan_id') === (string) $p->id)>{{ $p->name() }} — ৳{{ $p->monthly_price }}</option>@endforeach
                    </select></label>
                <label class="block text-sm">{{ __('platform.edit.billing_cycle') }}
                    <select name="billing_cycle" class="{{ $field }}">
                        @foreach (['monthly', 'yearly'] as $c)<option value="{{ $c }}" @selected(($v('billing_cycle') ?: 'monthly') === $c)>{{ __('platform.edit.'.$c) }}</option>@endforeach
                    </select></label>
                <div class="grid gap-3 sm:grid-cols-2">{!! $text('billing_email', 'email') !!}{!! $text('billing_phone', 'tel') !!}</div>
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.edit.billing_hint') }}</p>
            </section>
        </div>
        <div class="mt-4 flex gap-2">
            <x-ui.button type="submit">{{ __('platform.edit.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('platform.company.show', $company)">{{ __('platform.edit.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
