{{-- ⭐ আমার সাবস্ক্রিপশন — প্ল্যান, অবস্থা, ট্রায়াল, সীমার ব্যবহার; কেবল দেখা ([[PlatformSubscriptionController]]) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $plan = $company->platformPlan;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.my_subscription') }}</x-slot:title>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ __('platform.my_subscription') }}</h1>
        <x-platform-status :status="(string) $company->platform_status" />
    </div>

    @foreach ($near as $kind => $l)
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)" data-limit-near="{{ $kind }}">
            {{ __('platform.limit_near.'.$kind, ['used' => $l['used'], 'max' => $l['max']]) }} {{ __('platform.subscription_note') }}
        </div>
    @endforeach

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-subscription>
        <div class="{{ $card }}">
            <p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_plan') }}</p>
            <p class="text-lg font-semibold">{{ $plan?->name() ?? __('platform.no_plan') }}</p>
            @if ($plan)<p class="text-xs text-(--color-ink-muted)"><x-ui.amount :value="$plan->monthly_price" />{{ __('platform.per_month') }}</p>@endif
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
                <p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_'.($kind === 'users' ? 'people' : 'branches')) }}</p>
                <p class="text-lg font-semibold tabular-nums">{{ $l['used'] }} / {{ $l['max'] ?? __('platform.unlimited') }}</p>
                @if ($l['max'])
                    <meter class="mt-2 h-2 w-full" min="0" max="{{ $l['max'] }}" low="{{ intdiv($l['max'] * 4, 5) }}" high="{{ intdiv($l['max'] * 4, 5) }}" optimum="0" value="{{ $l['used'] }}"
                           aria-label="{{ __('platform.usage') }}">{{ $l['used'] }} / {{ $l['max'] }}</meter>
                @endif
            </div>
        @endforeach
    </div>
    <p class="mt-4 text-sm text-(--color-ink-muted)">{{ __('platform.subscription_note') }}</p>
</x-layouts.app>
