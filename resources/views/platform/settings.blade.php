{{-- ⭐ প্ল্যাটফর্ম › সেটিং — বিলের দিন, বকেয়ার ধাপ, বিক্রেতার পরিচয়, ভয়েস সেবাদাতা (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $groups = [
        'billing' => ['due_days', 'remind_before_days', 'remind_after_days'],
        'dunning' => ['warn_after_days', 'suspend_after_days', 'auto_suspend'],
        'safety' => ['two_person'],
        'seller' => ['seller_name', 'seller_address', 'seller_bin', 'seller_phone', 'seller_email', 'pay_instructions'],
        'voice' => ['voice_provider', 'voice_http_url', 'voice_sender'],
    ];
    $types = \App\Core\Platform\Models\PlatformSetting::FIELDS;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.settings.title') }}</x-slot:title>
    @include('platform._nav')
    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif
    <form method="POST" action="{{ route('platform.settings.update') }}" data-platform-settings>
        @csrf
        @method('PUT')
        {{-- ⭐ এক লাইনের মাথা: নাম বাঁয়ে, রাখুন ডানে (মালিক, ১৬ ডিসেম্বর ২০২৬: "সেটিংসেও সেম সমস্যা") --}}
        <div class="sticky top-0 z-10 mb-4 flex min-h-(--spacing-command) items-center gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-3">
            <h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.settings.title') }}</h1>
            <span class="ms-auto"></span>
            <x-ui.button type="submit" icon="check">{{ __('platform.edit.save') }}</x-ui.button>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($groups as $g => $keys)
                <section class="{{ $card }} space-y-3">
                    <h2 class="font-semibold">{{ __('platform.settings.g_'.$g) }}</h2>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('platform.settings.n_'.$g) }}</p>
                    @foreach ($keys as $k)
                        @php $t = $types[$k][1]; @endphp
                        <label class="block text-sm">{{ __('platform.settings.'.$k) }}
                            @if (str_starts_with($t, 'select:'))
                                <select name="{{ $k }}" class="{{ $field }}">@foreach (explode(',', substr($t, 7)) as $opt)<option value="{{ $opt }}" @selected(old($k, $values[$k]) === $opt)>{{ __('platform.settings.opt_'.$k.'_'.$opt) }}</option>@endforeach</select>
                            @else
                                <input name="{{ $k }}" type="{{ $t === 'int' ? 'number' : ($t === 'email' ? 'email' : ($t === 'phone' ? 'tel' : 'text')) }}" @if ($t === 'int') min="0" max="365" @endif value="{{ old($k, $values[$k]) }}" class="{{ $field }}">
                            @endif
                        </label>
                    @endforeach
                </section>
            @endforeach
        </div>
    </form>
    @include('platform._audit', ['actions' => ['setting']])
</x-layouts.app>
