{{-- ⭐ আমার প্যাকেজ — প্ল্যান, মাসের দাম, পরের বিল, সীমার ব্যবহার (মানুষ, শাখা, কোম্পানি, জায়গা), "প্যাকেজ বাড়ান"
     ([[PlatformSubscriptionController]]; CO, মালিকের OK ২০ ডিসেম্বর ২০২৬)। ⓘ সিস্টেম → আমার প্যাকেজ আর পুরনো "আমার সাবস্ক্রিপশন" একই পাতা। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $plan = $company->platformPlan;
    $label = ['users' => __('platform.col_people'), 'branches' => __('platform.col_branches'), 'companies' => __('platform.col_companies')];
    $bytes = fn (?int $b): string => $b === null ? __('platform.unlimited') : \Illuminate\Support\Number::fileSize($b, 1);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.my_package') }}</x-slot:title>
    {{-- ⭐ সাহায্য লাগলে — প্ল্যাটফর্মের সাপোর্ট টিকিট (১৫ ডিসেম্বর ২০২৬) --}}
    <div class="mb-3 flex justify-end"><x-ui.button tone="secondary" :href="route('platform.support')" data-support-link>{{ __('platform.ticket.support') }}</x-ui.button></div>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.my_package') }}</h1>
        <x-platform-status :status="(string) $company->platform_status" />
    </div>

    @foreach ($near as $kind => $l)
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)" data-limit-near="{{ $kind }}">
            {{ __('platform.limit_near.'.$kind, ['used' => $l['used'], 'max' => $l['max']]) }} {{ __('platform.subscription_note') }}
        </div>
    @endforeach

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-subscription data-package>
        <div class="{{ $card }}" data-package-plan>
            <p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_plan') }}</p>
            <p class="text-lg font-semibold">{{ $plan?->name() ?? __('platform.no_plan') }}</p>
            @if ($plan)<p class="text-xs text-(--color-ink-muted)"><x-ui.amount :value="$company->monthly_price ?? $plan->monthly_price" />{{ __('platform.per_month') }}</p>@endif
        </div>
        <div class="{{ $card }}" data-package-next-bill>
            <p class="text-xs text-(--color-ink-muted)">{{ __('platform.next_bill') }}</p>
            <p class="text-lg font-semibold">{{ $nextBill ? $nextBill->translatedFormat('j M Y') : '—' }}</p>
            @if ($nextBill)
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.next_bill_about') }} <x-ui.amount :value="$nextTotal" /></p>
            @endif
        </div>
        <div class="{{ $card }}">
            <p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_status') }}</p>
            <p class="text-lg font-semibold">{{ __('platform.status.'.$company->platform_status) }}</p>
            @if ($company->platform_status === 'trial' && $company->trial_ends_at)
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.trial_until') }}: {{ \Illuminate\Support\Carbon::parse($company->trial_ends_at)->translatedFormat('j M Y') }}</p>
            @elseif ($company->paid_until)
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.paid_until') }}: {{ \Illuminate\Support\Carbon::parse($company->paid_until)->translatedFormat('j M Y') }}</p>
            @endif
        </div>
        @foreach ($usage as $kind => $l)
            <div class="{{ $card }}" data-usage="{{ $kind }}">
                <p class="text-xs text-(--color-ink-muted)">{{ $label[$kind] ?? $kind }}</p>
                <p class="text-lg font-semibold tabular-nums">{{ $l['used'] }} / {{ $l['max'] ?? __('platform.unlimited') }}</p>
                @if ($l['max'])
                    <meter class="mt-2 h-2 w-full" min="0" max="{{ $l['max'] }}" low="{{ intdiv($l['max'] * 4, 5) }}" high="{{ intdiv($l['max'] * 4, 5) }}" optimum="0" value="{{ min($l['used'], $l['max']) }}"
                           aria-label="{{ __('platform.usage') }}">{{ $l['used'] }} / {{ $l['max'] }}</meter>
                @endif
            </div>
        @endforeach
        {{-- ⓘ জায়গা — abos-64-এর হিসাব মেলানো থাকলে তবেই ([[StorageUsage]]) --}}
        @if ($storage)
            <div class="{{ $card }}" data-usage="storage">
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_storage') }}</p>
                <p class="text-lg font-semibold tabular-nums">{{ $bytes($storage['used']) }} / {{ $bytes($storage['max']) }}</p>
                @if ($storage['max'])
                    <meter class="mt-2 h-2 w-full" min="0" max="{{ $storage['max'] }}" low="{{ intdiv($storage['max'] * 4, 5) }}" high="{{ intdiv($storage['max'] * 4, 5) }}" optimum="0"
                           value="{{ min($storage['used'], $storage['max']) }}" aria-label="{{ __('platform.usage') }}">{{ $bytes($storage['used']) }}</meter>
                @endif
            </div>
        @endif
    </div>
    <p class="mt-2 text-xs text-(--color-ink-muted)" data-limit-mode="{{ $limitMode }}">{{ __('platform.limit_mode_note.'.$limitMode) }}</p>

    @if (session('saved'))
        <div role="status" class="mt-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <section class="{{ $card }} mt-4 max-w-2xl" data-raise>
        <h2 class="mb-1 font-semibold">{{ __('platform.raise_package') }}</h2>
        @if ($asked)
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.raise_waiting', ['when' => $asked->created_at?->diffForHumans()]) }}</p>
            <p class="mt-1 text-sm">{{ $asked->note }}</p>
        {{-- ⓘ অনুরোধ কেবল ব্যবসার সুপার অ্যাডমিনের ([[PlatformSubscriptionController::raise()]]) — অ্যাডমিন দেখেন কাকে বলতে হবে, বোতাম নয়
             (ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: অ্যাডমিন চাপলে ৪০৩) --}}
        @elseif (! auth()->user()?->hasRole(\App\Core\Services\PermissionSyncer::SUPER_ADMIN_ROLE))
            <p class="text-sm text-(--color-ink-muted)" data-raise-owner-only>{{ __('platform.raise_owner_only') }}</p>
        @else
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.subscription_note') }}</p>
            <form method="POST" action="{{ route('platform.subscription.raise.store') }}" class="space-y-2">
                @csrf
                <textarea name="note" maxlength="500" rows="2" aria-label="{{ __('platform.raise_title') }}" placeholder="{{ __('platform.raise_placeholder') }}"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('note') }}</textarea>
                @error('note')<p class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                <x-ui.button tone="primary" type="submit" data-raise-package>{{ __('platform.raise_package') }}</x-ui.button>
            </form>
        @endif
    </section>
</x-layouts.app>
