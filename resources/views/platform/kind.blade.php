{{-- ⭐ প্ল্যাটফর্ম › কোম্পানি › ব্যবসার ধরন — আগে কী বদলাবে দেখা, তারপর বসানো (মালিক, ২০ ডিসেম্বর ২০২৬; [[SetsUpABusinessKind]]) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $chip = 'rounded-full border border-(--color-border) px-2 py-0.5 text-xs';
    $value = fn ($v) => is_bool($v) ? ($v ? __('platform.kind.on') : __('platform.kind.off')) : ($v === null || $v === '' ? '—' : (string) $v);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.kind.title') }} — {{ $company->name() }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-2 flex flex-wrap items-center gap-3">
        <a href="{{ route('platform.company.show', $company) }}" class="text-sm text-(--color-ink-muted) underline-offset-2 hover:underline">{{ $company->name() }}</a>
        <span aria-hidden="true" class="text-(--color-ink-muted)">›</span>
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.kind.title') }}</h1>
    </div>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.kind.preview_note') }}</p>

    <form method="GET" action="{{ route('platform.company.kind', $company) }}" class="{{ $card }} mb-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end" data-platform-kind-pick>
        <label class="text-sm">
            <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.kind.now') }}: <strong>{{ $plan['from_kinds'] !== [] ? \App\Http\Controllers\Platform\PlatformBusinessKindController::names($plan['from_kinds']) : '—' }}</strong></span>
            {{-- ⭐ several kinds at once (owner, 20 Dec 2026) - one plan, their union --}}
            <span class="mb-1 block text-xs text-(--color-ink-muted)">{{ __('platform.kind.pick_several') }}</span>
            <span class="grid gap-1 sm:grid-cols-3" role="group" aria-label="{{ __('platform.col_type') }}" data-platform-kind-choices>
                @foreach ($types as $t)
                    <label class="flex items-center gap-2"><input type="checkbox" name="kinds[]" value="{{ $t }}" @checked(in_array($t, $chosen, true))> {{ __('platform.types.'.$t) }}</label>
                @endforeach
            </span>
        </label>
        <x-ui.button tone="secondary" type="submit">{{ __('platform.kind.see_changes') }}</x-ui.button>
    </form>

    <section class="{{ $card }}" data-platform-kind-preview data-kind="{{ implode(',', $chosen) }}">
        <h2 class="mb-1 font-semibold">{{ __('platform.kind.what_changes', ['kind' => \App\Http\Controllers\Platform\PlatformBusinessKindController::names($chosen)]) }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.kind.family') }}: {{ __('platform.kind.family_'.$plan['family']) }}</p>

        @if ($nothing)
            <p class="text-sm" data-platform-kind-nothing>{{ __('platform.kind.nothing') }}</p>
        @else
            <dl class="grid gap-3 text-sm sm:grid-cols-[12rem_1fr]">
                @if ($plan['modules_on'] !== [])
                    <dt class="text-(--color-ink-muted)">{{ __('platform.kind.modules_on') }}</dt>
                    <dd class="flex flex-wrap gap-1" data-kind-modules-on>@foreach ($plan['modules_on'] as $m)<span class="{{ $chip }}">{{ $labels['modules'][$m] ?? $m }}</span>@endforeach</dd>
                @endif
                @if ($plan['modules_off'] !== [])
                    <dt class="text-(--color-ink-muted)">{{ __('platform.kind.modules_off') }}</dt>
                    <dd class="flex flex-wrap gap-1" data-kind-modules-off>@foreach ($plan['modules_off'] as $m)<span class="{{ $chip }} line-through">{{ $labels['modules'][$m] ?? $m }}</span>@endforeach</dd>
                @endif
                @if ($plan['pos_on'] !== [] || $plan['pos_off'] !== [])
                    <dt class="text-(--color-ink-muted)">{{ __('platform.kind.counter_kinds') }}</dt>
                    <dd class="flex flex-wrap gap-1" data-kind-pos>
                        @foreach ($plan['pos_on'] as $k)<span class="{{ $chip }}">+ {{ $labels['pos'][$k] ?? $k }}</span>@endforeach
                        @foreach ($plan['pos_off'] as $k)<span class="{{ $chip }} line-through">{{ $labels['pos'][$k] ?? $k }}</span>@endforeach
                    </dd>
                @endif
                <dt class="text-(--color-ink-muted)">{{ __('platform.kind.seats') }}</dt>
                <dd data-kind-seats>{{ $plan['seats']['to'] ?? '—' }} · {{ __('platform.kind.seats_from_'.$plan['seats']['source']) }}</dd>
                @if ($plan['roles'] !== [])
                    <dt class="text-(--color-ink-muted)">{{ __('platform.kind.roles') }}</dt>
                    <dd class="flex flex-wrap gap-1" data-kind-roles>@foreach ($plan['roles'] as $r)<span class="{{ $chip }}">+ {{ $labels['roles'][$r] ?? $r }}</span>@endforeach</dd>
                @endif
                @if ($plan['settings'] !== [])
                    <dt class="text-(--color-ink-muted)">{{ __('platform.kind.settings') }}</dt>
                    <dd data-kind-settings>@foreach ($plan['settings'] as $key => $change)<p>{{ $labels['settings'][$key] ?? $key }}: {{ $value($change['from']) }} → <strong>{{ $value($change['to']) }}</strong></p>@endforeach</dd>
                @endif
            </dl>
            <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('platform.kind.keeps') }}</p>
            @can('platform.shape')
                <form method="POST" action="{{ route('platform.company.kind.update', $company) }}" class="mt-3" data-platform-kind-apply>
                    @csrf
                    @method('PUT')
                    @foreach ($chosen as $k)<input type="hidden" name="kinds[]" value="{{ $k }}">@endforeach
                    <x-ui.button tone="primary" type="submit">{{ __('platform.kind.apply') }}</x-ui.button>
                </form>
            @endcan
        @endif
    </section>
</x-layouts.app>
