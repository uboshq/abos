{{-- ⭐ প্ল্যাটফর্ম › একটা কোম্পানির পাতা — সারসংক্ষেপ, জীবনচক্র, ইতিহাস (নমুনা ২; মডিউল-গাছ ও সীমা পরের ধাপে) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $plan = $company->platformPlan;
    $maxUsers = $company->max_users ?? $plan?->max_users;
    $ownPrice = $company->monthly_price;
    $maxBranches = $company->max_branches ?? $plan?->max_branches;
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $company->name() }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ $company->name() }}</h1>
        <x-platform-status :status="(string) $company->platform_status" />
        <span class="text-sm text-(--color-ink-muted)">{{ $company->code }}</span>
        <x-ui.button tone="secondary" class="ms-auto" :href="route('platform.company.modules', $company)" data-platform-modules-link>{{ __('platform.modules') }}</x-ui.button>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-platform-summary>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_plan') }}</p><p class="text-lg font-semibold">{{ $plan?->name() ?? '—' }}</p>
            @if ($plan)<p class="text-xs text-(--color-ink-muted)" data-platform-price><x-ui.amount :value="$ownPrice ?? $plan->monthly_price" />{{ __('platform.per_month') }}@if ($ownPrice !== null) · {{ __('platform.plan_price') }} <x-ui.amount :value="$plan->monthly_price" />@endif</p>
                @if ($company->price_note)<p class="text-xs text-(--color-ink-muted)">{{ $company->price_note }}</p>@endif
            @endif</div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_people') }}</p><p class="text-lg font-semibold tabular-nums">{{ $people }} / {{ $maxUsers ?? '—' }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_branches') }}</p><p class="text-lg font-semibold tabular-nums">{{ $branches }} / {{ $maxBranches ?? '—' }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.opened_from') }}</p><p class="text-lg font-semibold">{{ $company->platform_origin ? __('platform.origin.'.$company->platform_origin) : '—' }}</p>
            @if ($company->platform_status === 'trial' && $company->trial_ends_at)<p class="text-xs text-(--color-ink-muted)">{{ __('platform.trial_until') }}: {{ \Illuminate\Support\Carbon::parse($company->trial_ends_at)->translatedFormat('j M Y') }}</p>@endif</div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section id="lifecycle" class="{{ $card }} scroll-mt-20" data-platform-lifecycle>
            <h2 class="mb-1 font-semibold">{{ __('platform.lifecycle') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.suspend_note') }}</p>
            @if ($company->status_reason)<p class="mb-3 text-sm"><span class="text-(--color-ink-muted)">{{ __('platform.reason') }}:</span> {{ $company->status_reason }}</p>@endif
            @if ($company->platform_status !== 'vendor')
                @can('platform.lifecycle')
                    <form method="POST" action="{{ route('platform.company.status', $company) }}" class="space-y-2">
                        @csrf
                        <input name="reason" required maxlength="500" placeholder="{{ __('platform.reason') }}" aria-label="{{ __('platform.reason') }}"
                               class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3">
                        <div class="flex flex-wrap gap-2">
                            @if ($company->platform_status !== 'active')<x-ui.button tone="success" type="submit" name="to" value="active">{{ __('platform.to_active') }}</x-ui.button>@endif
                            @if (! in_array($company->platform_status, ['suspended', 'closed'], true))<x-ui.button tone="warning" type="submit" name="to" value="suspended">{{ __('platform.to_suspended') }}</x-ui.button>@endif
                            @if ($company->platform_status !== 'closed')<x-ui.button tone="danger" type="submit" name="to" value="closed">{{ __('platform.to_closed') }}</x-ui.button>@endif
                        </div>
                    </form>
                @endcan
            @endif
        </section>

        <section id="limits" class="{{ $card }} scroll-mt-20" data-platform-limits>
            <h2 class="mb-1 font-semibold">{{ __('platform.limits') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.limits_note') }}</p>
            <form method="POST" action="{{ route('platform.company.limits', $company) }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                @csrf
                @method('PUT')
                @foreach (['users' => $plan?->max_users, 'branches' => $plan?->max_branches] as $kind => $fromPlan)
                    <label class="text-sm">
                        <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.limit_'.$kind) }}</span>
                        <input type="number" min="1" name="max_{{ $kind }}" value="{{ old('max_'.$kind, $company->{'max_'.$kind}) }}" placeholder="{{ $fromPlan ?? '—' }}" @disabled(! auth()->user()->can('platform.shape'))
                               class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 tabular-nums">
                    </label>
                @endforeach
                @can('platform.shape')<x-ui.button tone="primary" type="submit">{{ __('platform.save') }}</x-ui.button>@endcan
            </form>
        </section>

        {{-- ⭐ নিজের মাসিক দাম — ছাড় দিলে এখানে; খালি = প্ল্যানের দাম (মালিক, ১৪ ডিসেম্বর ২০২৬) --}}
        <section class="{{ $card }}" data-platform-own-price>
            <h2 class="mb-1 font-semibold">{{ __('platform.own_price') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.own_price_note') }}</p>
            <form method="POST" action="{{ route('platform.company.price', $company) }}" class="grid gap-3 sm:grid-cols-[1fr_2fr_auto] sm:items-end">
                @csrf
                @method('PUT')
                <label class="text-sm">
                    <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.monthly_price') }}</span>
                    <input type="number" min="0" step="0.01" name="monthly_price" value="{{ old('monthly_price', $ownPrice) }}" placeholder="{{ $plan?->monthly_price ?? '—' }}" @disabled(! auth()->user()->can('platform.plans'))
                           class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 tabular-nums">
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.price_reason') }}</span>
                    <input type="text" maxlength="200" name="price_note" value="{{ old('price_note', $company->price_note) }}" @disabled(! auth()->user()->can('platform.plans'))
                           class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3">
                </label>
                @can('platform.plans')<x-ui.button tone="primary" type="submit">{{ __('platform.save') }}</x-ui.button>@endcan
            </form>
        </section>

        <section class="{{ $card }}" data-platform-history>
            <h2 class="mb-3 font-semibold">{{ __('platform.history') }}</h2>
            @if ($events->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.no_history') }}</p>
            @else
                <div class="overflow-x-auto"><table class="ui-list w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.col_when') }}</th><th class="{{ $th }}">{{ __('platform.col_name') }}</th><th class="{{ $th }}">{{ __('platform.col_status') }}</th><th class="{{ $th }}">{{ __('platform.reason') }}</th></tr></thead>
                    <tbody>
                    @foreach ($events as $e)
                        <tr><td class="{{ $td }} whitespace-nowrap">{{ $e->created_at?->translatedFormat('j M Y, H:i') }}</td><td class="{{ $td }}">{{ $e->user?->name ?? '—' }}</td>
                            @php $isStatus = in_array($e->action, ['opened', 'status'], true); @endphp
                            <td class="{{ $td }}">@unless ($isStatus)<span class="text-xs text-(--color-ink-muted)">{{ __('platform.event.'.$e->action) }} · {{ $e->field }}</span><br>@endunless{{ $e->before ? ($isStatus ? __('platform.status.'.$e->before) : $e->before) : '' }} → {{ $e->after ? ($isStatus ? __('platform.status.'.$e->after) : $e->after) : '' }}</td><td class="{{ $td }}">{{ $e->reason }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</x-layouts.app>
