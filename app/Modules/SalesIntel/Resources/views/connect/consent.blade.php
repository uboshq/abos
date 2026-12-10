{{--
    ⭐ ডিপোর সম্মতি — লগইন ছাড়া পাতা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬; [[ConsentController]])।
    ⓘ উপরে কী চাওয়া হচ্ছে (তথ্যের তালিকা), নিচে উত্তর: অপেক্ষায় থাকলে নাম-ফোন-টিক আর "হ্যাঁ"; চালু থাকলে "বন্ধ করুন"; বন্ধ হলে কেবল কবে।
    ⓘ "হ্যাঁ"-র আগে চাওয়া প্রতিটা জিনিসে টিক — টিক তুলে দিলে কম দেওয়া হয় (কিছু বাদ দিয়ে হ্যাঁ, ১০ ডিসেম্বর ২০২৬)।
    ⛔ খুললেই কিছু বদলায় না — কেবল বোতামে।
--}}
@php
    $state = $key->revoked_at !== null ? 'revoked' : $key->consent;
    $tone = ['pending' => 'warning', 'granted' => 'success', 'withdrawn' => 'draft', 'revoked' => 'draft'][$state] ?? 'draft';
    $rows = [
        __('sales_intel::connect.consent.asks') => $company,
        __('sales_intel::connect.consent.for') => $distributor ? $distributor->code.' · '.$distributor->name : '—',
        __('sales_intel::connect.consent.software') => $key->name,
        __('sales_intel::connect.consent.may') => $scopes,
        __('sales_intel::connect.limits.data_from') => $key->data_from?->format('d-m-Y') ?? __('sales_intel::connect.consent.any_date'),
        __('sales_intel::connect.limits.brands') => $brands === [] ? __('sales_intel::connect.consent.all_brands') : implode(', ', $brands),
        __('sales_intel::connect.limits.per_day') => $key->per_day !== null ? __('sales_intel::connect.consent.times', ['n' => $key->per_day]) : __('sales_intel::connect.consent.no_day_limit'),
    ];
@endphp

<x-auth.plain :title="__('sales_intel::connect.consent.title')" :lead="__('sales_intel::connect.consent.lead', ['company' => $company])">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p class="mb-3 flex items-center gap-2 text-sm">
        <span class="text-(--color-ink-muted)">{{ __('sales_intel::connect.consent.now') }}</span>
        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold bg-(--color-badge-{{ $tone }}-bg) text-(--color-badge-{{ $tone }}-ink)">
            {{ __('sales_intel::connect.consent.state.'.$state) }}
        </span>
    </p>

    <dl class="divide-y divide-(--color-border) text-sm">
        @foreach ($rows as $label => $value)
            <div class="grid grid-cols-[9rem_1fr] gap-3 py-2">
                <dt class="text-(--color-ink-muted)">{{ $label }}</dt>
                <dd class="min-w-0 break-words font-medium">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($state === 'pending')
        <form method="POST" action="{{ route('sales_intel.consent.answer', ['token' => $token]) }}" class="mt-5 space-y-3">
            @csrf
            <input type="hidden" name="answer" value="yes">
            <input type="hidden" name="pick" value="1">
            <x-ui.errors />
            {{-- ⭐ কিছু বাদ দিয়ে হ্যাঁ (পর্দা ২৪) — চাওয়া প্রতিটা জিনিস টিক দেওয়া; টিক তুললে সেটা যাবে না। কম দেওয়া যায়, বেশি নয় --}}
            <fieldset class="rounded-(--radius-field) border border-(--color-border) px-3 py-2">
                <legend class="px-1 text-sm font-medium">{{ __('sales_intel::connect.consent.pick') }}</legend>
                <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.consent.pick_help') }}</p>
                @foreach ((array) $key->scopes as $scope)
                    <label class="flex items-center gap-2 py-1 text-sm">
                        <input type="checkbox" name="scopes[]" value="{{ $scope }}" class="size-4"
                               @checked(old('scopes') === null || in_array($scope, (array) old('scopes'), true))>
                        <span>{{ __('sales_intel::connect.scope.'.$scope) }}</span>
                    </label>
                @endforeach
            </fieldset>
            <x-ui.field name="name" :label="__('sales_intel::connect.consent.your_name')" :value="old('name')" autocomplete="name" required />
            <x-ui.field name="phone" type="tel" inputmode="tel" :label="__('sales_intel::connect.consent.your_phone')" :value="old('phone')"
                        autocomplete="tel" spellcheck="false" placeholder="01711-000000…" required />
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="agree" value="1" class="mt-0.5 size-4" required @checked(old('agree'))>
                <span>{{ __('sales_intel::connect.consent.agree', ['company' => $company]) }}</span>
            </label>
            <x-ui.button type="submit" tone="primary" class="w-full">{{ __('sales_intel::connect.consent.yes') }}</x-ui.button>
        </form>
    @endif

    @if (in_array($state, ['pending', 'granted'], true))
        <form method="POST" action="{{ route('sales_intel.consent.answer', ['token' => $token]) }}" class="mt-3"
              data-confirm="{{ __('sales_intel::connect.consent.stop_confirm') }}">
            @csrf
            <input type="hidden" name="answer" value="stop">
            <x-ui.button type="submit" tone="secondary" class="w-full">{{ __('sales_intel::connect.consent.stop_'.$state) }}</x-ui.button>
        </form>
    @endif

    @if ($state === 'granted' && ! empty($key->asked_scopes))
        <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.consent.less_than_asked', ['asked' => collect($key->asked_scopes)->map(fn ($s) => __('sales_intel::connect.scope.'.$s))->implode(' · ')]) }}</p>
    @endif
    @if ($state === 'granted')
        <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.consent.granted_by', ['name' => $key->consent_name, 'at' => $key->consented_at?->format('d-m-Y H:i')]) }}</p>
    @elseif ($state === 'withdrawn')
        <p class="mt-3 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.consent.withdrawn_at', ['at' => $key->withdrawn_at?->format('d-m-Y H:i')]) }}</p>
    @endif
</x-auth.plain>
