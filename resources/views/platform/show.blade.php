{{-- ⭐ প্ল্যাটফর্ম › একটা কোম্পানির পাতা — সারসংক্ষেপ, জীবনচক্র, ইতিহাস (নমুনা ২; মডিউল-গাছ ও সীমা পরের ধাপে) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $plan = $company->platformPlan;
    $maxUsers = $company->max_users ?? $plan?->max_users;
    $ownPrice = $company->monthly_price;
    $maxBranches = $company->max_branches ?? $plan?->max_branches;
    // ⭐ স্টোরেজ — "320 MB / 1 GB" (মালিক, ২০ ডিসেম্বর ২০২৬; [[StorageUsage]])
    $storage = \App\Core\Platform\StorageUsage::for($company);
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
        @can('platform.shape')<x-ui.button tone="primary" class="ms-auto" :href="route('platform.company.edit', $company)" data-platform-edit-link>{{ __('platform.edit.button') }}</x-ui.button>@endcan
        <x-ui.button tone="secondary" :href="route('platform.company.modules', $company)" data-platform-modules-link>{{ __('platform.modules') }}</x-ui.button>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-platform-summary data-figures>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_plan') }}</p><p class="text-lg font-semibold">{{ $plan?->name() ?? '—' }}</p>
            @if ($plan)<p class="text-xs text-(--color-ink-muted)" data-platform-price><x-ui.amount :value="$ownPrice ?? $plan->monthly_price" />{{ __('platform.per_month') }}@if ($ownPrice !== null) · {{ __('platform.plan_price') }} <x-ui.amount :value="$plan->monthly_price" />@endif</p>
                @if ($company->price_note)<p class="text-xs text-(--color-ink-muted)">{{ $company->price_note }}</p>@endif
            @endif</div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_people') }}</p><p class="text-lg font-semibold tabular-nums">{{ $people }} / {{ $maxUsers ?? '—' }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.col_branches') }}</p><p class="text-lg font-semibold tabular-nums">{{ $branches }} / {{ $maxBranches ?? '—' }}</p></div>
        <div class="{{ $card }}" data-platform-storage><p class="text-xs text-(--color-ink-muted)">{{ __('platform.storage.title') }}</p><p class="text-lg font-semibold tabular-nums">{{ \App\Core\Platform\StorageUsage::human($storage['used']) }} / {{ $storage['max'] === null ? __('platform.storage.no_limit') : \App\Core\Platform\StorageUsage::human($storage['max']) }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.opened_from') }}</p><p class="text-lg font-semibold">{{ $company->platform_origin ? __('platform.origin.'.$company->platform_origin) : '—' }}</p>
            @if ($company->platform_status === 'trial' && $company->trial_ends_at)<p class="text-xs text-(--color-ink-muted)">{{ __('platform.trial_until') }}: {{ \Illuminate\Support\Carbon::parse($company->trial_ends_at)->translatedFormat('j M Y') }}</p>@endif</div>
    </div>

    {{-- ⭐ ব্যবসার ধরন, প্যাকেজ, ইউজার, মডিউল এক জায়গায়; ধরন বদলালে আগে কী বদলাবে দেখে তারপর বসে (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
    <section id="kind" class="{{ $card }} mb-4 scroll-mt-20" data-platform-kind>
        <div class="mb-2 flex flex-wrap items-center gap-3">
            <h2 class="font-semibold">{{ __('platform.kind.title') }}</h2>
            <span class="text-sm" data-platform-kind-now>{{ $company->businessKinds() !== [] ? \App\Http\Controllers\Platform\PlatformBusinessKindController::names($company->businessKinds()) : '—' }}</span>
            <x-ui.button tone="secondary" class="ms-auto" :href="route('platform.company.kind', $company)" data-platform-kind-link>{{ __('platform.kind.change') }}</x-ui.button>
        </div>
        <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('platform.col_plan') }}: {{ $plan?->name() ?? '—' }} · {{ __('platform.col_people') }}: {{ $people }} / {{ $maxUsers ?? '—' }}</p>
        <div class="flex flex-wrap gap-1" data-platform-kind-modules>
            @foreach ($modulesOn as $label)<span class="rounded-full border border-(--color-border) px-2 py-0.5 text-xs">{{ $label }}</span>@endforeach
        </div>
    </section>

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
            {{-- ⭐ ব্যবহার — মানুষ, শাখা, কোম্পানি; ৮০%-এ হলুদ, সীমায় পৌঁছালে কী হয় প্ল্যান বলে ([[PlatformLimits]]) --}}
            <div class="mb-4 grid gap-3 sm:grid-cols-3" data-usage-meters>
                @foreach ($usage as $kind => $l)
                    <div data-usage="{{ $kind }}" @class(['rounded-(--radius-field) border border-(--color-border) p-3', 'bg-(--color-badge-warning-bg)' => $l['max'] && $l['used'] * 5 >= $l['max'] * 4])>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('platform.limit_'.$kind) }}</p>
                        <p class="text-lg font-semibold tabular-nums">{{ $l['used'] }} / {{ $l['max'] ?? __('platform.unlimited') }}</p>
                        @if ($l['max'])
                            <meter class="mt-1 h-2 w-full" min="0" max="{{ $l['max'] }}" low="{{ intdiv($l['max'] * 4, 5) }}" high="{{ intdiv($l['max'] * 4, 5) }}" optimum="0" value="{{ min($l['used'], $l['max']) }}"
                                   aria-label="{{ __('platform.usage') }}">{{ $l['used'] }} / {{ $l['max'] }}</meter>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="mb-3 text-xs text-(--color-ink-muted)" data-limit-mode="{{ $limitMode }}">{{ __('platform.limit_mode') }}: {{ __('platform.limit_modes.'.$limitMode) }}</p>
            <form method="POST" action="{{ route('platform.company.limits', $company) }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
                @csrf
                @method('PUT')
                @foreach (['users' => $plan?->max_users, 'branches' => $plan?->max_branches, 'companies' => $plan?->max_companies] as $kind => $fromPlan)
                    <label class="text-sm">
                        <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.limit_'.$kind) }}</span>
                        <input type="number" min="1" name="max_{{ $kind }}" value="{{ old('max_'.$kind, $company->{'max_'.$kind}) }}" placeholder="{{ $fromPlan ?? '—' }}" @disabled(! auth()->user()->can('platform.shape'))
                               class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 tabular-nums">
                    </label>
                @endforeach
                <label class="text-sm">
                    <span class="mb-1 block text-(--color-ink-muted)">{{ __('platform.limit_storage') }}</span>
                    <input type="number" min="100" name="storage_mb" value="{{ old('storage_mb', $company->storage_mb) }}" placeholder="{{ $plan?->storage_mb ?? '—' }}" @disabled(! auth()->user()->can('platform.shape'))
                           class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 tabular-nums" data-platform-storage-limit>
                </label>
                @can('platform.shape')<x-ui.button tone="primary" type="submit">{{ __('platform.save') }}</x-ui.button>@endcan
            </form>
        </section>

        {{-- ⭐ প্ল্যান বদলের ইতিহাস — কে, কবে, কোন প্ল্যান থেকে কোনটায় (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬) --}}
        <section class="{{ $card }}" data-plan-history>
            <h2 class="mb-2 font-semibold">{{ __('platform.plan_history') }}</h2>
            @if ($planHistory->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.plan_history_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($planHistory as $e)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>{{ $planNames[(string) $e->before] ?? ($e->before ?: '—') }} → <span class="font-medium">{{ $planNames[(string) $e->after] ?? ($e->after ?: '—') }}</span></span>
                            <span class="text-xs text-(--color-ink-muted)">{{ $e->user?->name ?? __('platform.activity.system') }} · {{ $e->created_at?->translatedFormat('j M Y, g:i A') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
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

        {{-- ⭐ সুপার অ্যাডমিন সামলানো + রোলের সারাংশ (১৫ ডিসেম্বর ২০২৬) — প্রতিটা কাজে কারণ, খাতায় লাল --}}
        <section id="super-admin" class="{{ $card }} scroll-mt-20" data-platform-super-admin>
            <h2 class="mb-1 font-semibold">{{ __('platform.sa.title') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.sa.note') }}</p>
            @forelse ($owners as $o)
                <div class="mb-3 rounded-(--radius-field) border border-(--color-border) p-2 text-sm">
                    <p class="font-semibold">{{ $o->name }} <span class="font-normal text-(--color-ink-muted)">{{ $o->email }}</span></p>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('platform.sa.two_step') }}: {{ $o->mfa_confirmed_at ? __('platform.sa.on') : __('platform.sa.off') }} · {{ __('platform.sa.last_login') }}: {{ $o->last_login_at ? \Illuminate\Support\Carbon::parse($o->last_login_at)->translatedFormat('j M Y, g:i A') : '—' }}</p>
                    @can('platform.lifecycle')
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <form method="POST" action="{{ route('platform.sa.invite', [$company, $o]) }}" class="flex gap-1">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.reason') }}" aria-label="{{ __('platform.reason') }}" class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2"><x-ui.button tone="secondary" type="submit">{{ __('platform.sa.invite') }}</x-ui.button></form>
                            @if ($o->mfa_confirmed_at)
                                <form method="POST" action="{{ route('platform.sa.two_step', [$company, $o]) }}" class="flex gap-1">@csrf<input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.reason') }}" aria-label="{{ __('platform.reason') }}" class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2"><x-ui.button tone="warning" type="submit">{{ __('platform.sa.reset_two_step') }}</x-ui.button></form>
                            @endif
                        </div>
                    @endcan
                </div>
            @empty
                <p class="mb-3 text-sm text-(--color-danger)">{{ __('platform.sa.no_owner') }}</p>
            @endforelse
            @can('platform.lifecycle')
                @if ($owners->isNotEmpty() && $members->count() > 1)
                    <form method="POST" action="{{ route('platform.sa.change', $company) }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        @csrf
                        <label class="text-sm">{{ __('platform.sa.new_owner') }}<select name="user_id" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2">
                            @foreach ($members as $m)@unless ($owners->contains('id', $m->id))<option value="{{ $m->id }}">{{ $m->name }} — {{ $m->email }}</option>@endunless @endforeach</select></label>
                        <label class="text-sm">{{ __('platform.reason') }}<input name="reason" required minlength="5" maxlength="500" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2"></label>
                        <x-ui.button tone="danger" type="submit">{{ __('platform.sa.change') }}</x-ui.button>
                    </form>
                @endif
            @endcan
            <h3 class="mt-4 mb-1 text-sm font-semibold">{{ __('platform.sa.roles') }}</h3>
            <div class="flex flex-wrap gap-2 text-xs" data-platform-role-summary>
                @forelse ($roleCounts as $r => $n)<span class="rounded-full border border-(--color-border) px-2 py-0.5">{{ \App\Core\Support\RoleLabel::for((string) $r) }} · {{ $n }}</span>@empty<span class="text-(--color-ink-muted)">—</span>@endforelse
            </div>
        </section>

        {{-- ⭐ বিশেষ ছাড় — কত, কবে থেকে কবে, কেন (মালিক, ১৫ ডিসেম্বর ২০২৬) --}}
        <section id="discounts" class="{{ $card }} scroll-mt-20" data-platform-discounts>
            <h2 class="mb-1 font-semibold">{{ __('platform.discount.title') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.discount.note') }}</p>
            @forelse ($discounts as $d)
                @php
                    $state = $d->revoked_at ? 'revoked' : ($d->starts_on?->isFuture() ? 'future' : ($d->ends_on && $d->ends_on->lt(today()) ? 'over' : 'active'));
                @endphp
                <div class="mb-2 rounded-(--radius-field) border border-(--color-border) p-2 text-sm" data-discount="{{ $state }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $d->kind === 'percent' ? rtrim(rtrim((string) $d->value, '0'), '.').'%' : '৳'.$d->value }}</span>
                        <span class="text-(--color-ink-muted)">{{ $d->starts_on?->translatedFormat('j M Y') }} → {{ $d->ends_on ? $d->ends_on->translatedFormat('j M Y') : __('platform.discount.until_revoked') }}</span>
                        <span @class(['ms-auto rounded-full px-2 text-xs', 'bg-(--color-success) text-white' => $state === 'active', 'border border-(--color-border)' => $state !== 'active'])>{{ __('platform.discount.state_'.$state) }}</span>
                    </div>
                    <p class="text-xs text-(--color-ink-muted)">{{ $d->reason }} · {{ __('platform.discount.by') }}: {{ $d->creator?->name ?? '—' }}@if ($d->revoke_reason) · {{ __('platform.discount.revoke_reason') }}: {{ $d->revoke_reason }}@endif</p>
                    @if (! $d->revoked_at && $state !== 'over')
                        @can('platform.plans')
                            <form method="POST" action="{{ route('platform.discount.revoke', $d) }}" class="mt-2 flex gap-2">@csrf
                                <input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.discount.revoke_reason') }}" aria-label="{{ __('platform.discount.revoke_reason') }}" class="h-(--spacing-field) flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3">
                                <x-ui.button tone="danger" type="submit">{{ __('platform.discount.revoke') }}</x-ui.button></form>
                        @endcan
                    @endif
                </div>
            @empty
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.discount.none') }}</p>
            @endforelse
            @can('platform.plans')
                <form method="POST" action="{{ route('platform.coupons.apply', $company) }}" class="mt-3 flex gap-2" data-platform-coupon-apply>@csrf
                    <input name="code" required maxlength="32" placeholder="{{ __('platform.coupon.code') }}" aria-label="{{ __('platform.coupon.code') }}" class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 font-mono uppercase">
                    <x-ui.button tone="secondary" type="submit">{{ __('platform.coupon.apply') }}</x-ui.button></form>
                <form method="POST" action="{{ route('platform.discount.store', $company) }}" class="mt-3 grid gap-2 sm:grid-cols-2" data-platform-discount-form>
                    @csrf
                    <label class="text-sm">{{ __('platform.discount.kind') }}<select name="kind" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3"><option value="percent">{{ __('platform.discount.percent') }}</option><option value="amount">{{ __('platform.discount.amount') }}</option></select></label>
                    <label class="text-sm">{{ __('platform.discount.value') }}<input name="value" required inputmode="decimal" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-right"></label>
                    <label class="text-sm">{{ __('platform.discount.starts_on') }}<x-ui.date name="starts_on" :value="today()->toDateString()" :required="true" /></label>
                    <label class="text-sm">{{ __('platform.discount.ends_on') }}<x-ui.date name="ends_on" /></label>
                    <label class="text-sm sm:col-span-2">{{ __('platform.discount.reason') }}<input name="reason" required minlength="5" maxlength="500" class="mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3"></label>
                    <div><x-ui.button type="submit">{{ __('platform.discount.add') }}</x-ui.button></div>
                </form>
            @endcan
        </section>

        {{-- ⭐ এই কোম্পানির বিল + পরের বিল কেমন হবে --}}
        <section id="bills" class="{{ $card }} scroll-mt-20" data-platform-company-bills>
            <h2 class="mb-2 font-semibold">{{ __('platform.bill.company_bills') }}</h2>
            <div class="mb-3 rounded-(--radius-field) border border-dashed border-(--color-border) p-2 text-sm" data-platform-bill-preview>
                <p class="mb-1 text-xs font-semibold text-(--color-ink-muted)">{{ __('platform.bill.preview') }}</p>
                @foreach ($preview['lines'] as $line)<div class="flex justify-between"><span>{{ $line['label'] }}</span><x-ui.amount :value="(string) $line['amount']" /></div>@endforeach
                @if (bccomp((string) $preview['discount'], '0', 2) === 1)<div class="flex justify-between text-(--color-success)"><span>{{ __('platform.bill.discount') }} — {{ $preview['discount_note'] }}</span><span>−<x-ui.amount :value="(string) $preview['discount']" /></span></div>@endif
                <div class="flex justify-between"><span>{{ __('platform.bill.vat') }}</span><x-ui.amount :value="(string) $preview['vat']" /></div>
                <div class="flex justify-between font-semibold"><span>{{ __('platform.bill.total') }}</span><x-ui.amount :value="(string) $preview['total']" /></div>
            </div>
            @if ($bills->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('platform.bill.none') }}</p>
            @else
                <div class="overflow-x-auto"><table class="ui-grid w-full">
                    <thead><tr><th class="{{ $th }}">{{ __('platform.bill.no') }}</th><th class="{{ $th }}">{{ __('platform.bill.period') }}</th><th class="{{ $th }}">{{ __('platform.bill.due_on') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.total') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.paid') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.due') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th></tr></thead>
                    <tbody>@foreach ($bills as $inv) @include('platform._bill-row', ['inv' => $inv, 'withCompany' => false]) @endforeach</tbody>
                </table></div>
            @endif
        </section>

        {{-- ⭐ বিদায় ও পূর্ণ রপ্তানি (ধাপ B) — কোম্পানির সব তথ্য zip-এ; গোপন ঘর বাদ --}}
        <section id="exit" class="{{ $card }} scroll-mt-20" data-platform-exit>
            <h2 class="mb-1 font-semibold">{{ __('platform.exit.title') }}</h2>
            <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.exit.note') }}</p>
            @php $exports = collect(glob(\App\Core\Platform\CompanyExport::dir().'/'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $company->code).'-*.zip') ?: [])->sortDesc()->take(5); @endphp
            @foreach ($exports as $f)
                <a class="block text-sm text-(--color-link) hover:underline" href="{{ route('platform.company.export.download', [$company, basename($f)]) }}">{{ basename($f) }} · {{ number_format(filesize($f) / 1048576, 1) }} MB</a>
            @endforeach
            @can('platform.lifecycle')
                <form method="POST" action="{{ route('platform.company.export.full', $company) }}" class="mt-3 flex gap-2">@csrf
                    <input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.reason') }}" aria-label="{{ __('platform.reason') }}" class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3">
                    <x-ui.button tone="secondary" type="submit">{{ __('platform.exit.make') }}</x-ui.button></form>
            @endcan
        </section>

        @include('platform._company-controls')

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
                            <td class="{{ $td }}">@unless ($isStatus)<span class="text-xs text-(--color-ink-muted)">{{ \Illuminate\Support\Facades\Lang::has('platform.event.'.$e->action) ? __('platform.event.'.$e->action) : $e->action }} · {{ $e->field }}</span><br>@endunless{{ $e->before ? ($isStatus ? __('platform.status.'.$e->before) : $e->before) : '' }} → {{ $e->after ? ($isStatus ? __('platform.status.'.$e->after) : $e->after) : '' }}</td><td class="{{ $td }}">{{ $e->reason }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </section>
    </div>
</x-layouts.app>
