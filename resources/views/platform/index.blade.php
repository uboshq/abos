{{-- ⭐ প্ল্যাটফর্ম › সব কোম্পানি ও অনুমোদনের অপেক্ষা — নমুনা ১ (মালিক, ১৩ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.title') }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-platform-kpis>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.k_live') }}</p><p class="text-2xl font-bold">{{ (int) ($counts['active'] ?? 0) }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.k_trial') }}</p><p class="text-2xl font-bold">{{ (int) ($counts['trial'] ?? 0) }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.k_requests') }}</p><p class="text-2xl font-bold text-(--color-badge-pending-ink)">{{ $requests->count() }}</p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.k_monthly') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$monthly" /></p><p class="text-xs text-(--color-ink-muted)">{{ __('platform.k_monthly_note') }}</p></div>
    </div>

    <section class="{{ $card }} mb-4" data-platform-requests>
        <h2 class="font-semibold">{{ __('platform.waiting') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.waiting_note') }}</p>
        @if ($requests->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.no_requests') }}</p>
        @else
            <div class="overflow-x-auto"><table class="ui-list w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.col_type') }}</th><th class="{{ $th }}">{{ __('platform.col_plan') }}</th><th class="{{ $th }}">{{ __('platform.col_contact') }}</th><th class="{{ $th }}">{{ __('platform.col_when') }}</th><th class="{{ $th }}"></th></tr></thead>
                <tbody>
                @foreach ($requests as $r)
                    <tr data-request="{{ $r->id }}">
                        <td class="{{ $td }} font-medium">@if ($r->source === 'raise')<span class="block text-xs font-semibold text-(--color-brand-600)" data-raise-request>{{ __('platform.raise_title') }}</span><a href="{{ route('platform.company.show', $r->company_id) }}" class="underline-offset-2 hover:underline">{{ $r->business_name }}</a>@if ($r->note)<span class="block text-xs font-normal text-(--color-ink-muted)">{{ $r->note }}</span>@endif @else {{ $r->business_name }} @endif @if ($r->district)<span class="block text-xs text-(--color-ink-muted)">{{ $r->district }}</span>@endif</td>
                        <td class="{{ $td }}">{{ __('platform.types.'.$r->business_type) }}</td>
                        <td class="{{ $td }}">{{ $r->plan?->name() ?? '—' }}</td>
                        <td class="{{ $td }}">{{ $r->contact_name }} · {{ $r->mobile }}<span class="block text-xs text-(--color-ink-muted)">{{ $r->email }}</span></td>
                        <td class="{{ $td }}">{{ $r->created_at?->diffForHumans() }}</td>
                        <td class="{{ $td }}">
                            @can('platform.open')
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    @if ($r->source !== 'raise')
                                    <form method="POST" action="{{ route('platform.request.approve', $r) }}" class="flex items-center gap-2">
                                        @csrf
                                        <select name="start" aria-label="{{ __('platform.start') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                                            <option value="trial">{{ __('platform.start_trial') }}</option><option value="active">{{ __('platform.start_active') }}</option>
                                        </select>
                                        <x-ui.button tone="primary" type="submit">{{ __('platform.approve') }}</x-ui.button>
                                    </form>
                                    @endif
                                    <form method="POST" action="{{ route('platform.request.reject', $r) }}" class="flex items-center gap-2">
                                        @csrf
                                        <input name="note" required maxlength="500" placeholder="{{ __('platform.reject_reason') }}" aria-label="{{ __('platform.reject_reason') }}"
                                               class="h-(--spacing-field) w-40 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                                        <x-ui.button tone="secondary" type="submit">{{ $r->source === 'raise' ? __('platform.raise_close') : __('platform.reject') }}</x-ui.button>
                                    </form>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    <section class="{{ $card }}" data-platform-companies>
        <h2 class="font-semibold">{{ __('platform.companies') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.all_note') }}</p>
        {{-- ⭐ খোঁজা, ছাঁকনি, Excel (১৫ ডিসেম্বর ২০২৬) --}}
        @php $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3'; @endphp
        <form method="GET" class="mb-3 flex flex-wrap gap-2" data-platform-company-filter>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('platform.find_company') }}" aria-label="{{ __('platform.find_company') }}" class="{{ $fl }} w-64">
            <select name="status" aria-label="{{ __('platform.col_status') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }} — {{ __('platform.col_status') }}</option>
                @foreach (['trial', 'active', 'suspended', 'closed', 'vendor'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ __('platform.status.'.$s) }}</option>@endforeach</select>
            <select name="plan" aria-label="{{ __('platform.col_plan') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }} — {{ __('platform.col_plan') }}</option>
                @foreach (\App\Core\Platform\Models\PlatformPlan::query()->orderBy('sort')->get() as $pp)<option value="{{ $pp->id }}" @selected((string) request('plan') === (string) $pp->id)>{{ $pp->name() }}</option>@endforeach</select>
            <select name="type" aria-label="{{ __('platform.col_type') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }} — {{ __('platform.col_type') }}</option>
                @foreach (\App\Core\Platform\PlatformDesk::BUSINESS_TYPES as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ __('platform.types.'.$t) }}</option>@endforeach</select>
            <x-ui.button tone="secondary" type="submit">{{ __('platform.activity.filter') }}</x-ui.button>
            <x-ui.button tone="secondary" class="ms-auto" :href="route('platform.company.export', request()->query())" data-platform-export>{{ __('platform.export_excel') }}</x-ui.button>
        </form>
        <div class="overflow-x-auto"><table class="ui-list w-full">
            <thead><tr><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.col_status') }}</th><th class="{{ $th }}">{{ __('platform.col_plan') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_people') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_branches') }}</th><th class="{{ $th }}">{{ __('platform.col_until') }}</th><th class="{{ $th }}">{{ __('platform.col_origin') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_action') }}</th></tr></thead>
            <tbody>
            @foreach ($companies as $c)
                @php $plan = $c->platformPlan; @endphp
                <tr data-company="{{ $c->id }}">
                    <td class="{{ $td }}"><a href="{{ route('platform.company.show', $c) }}" class="font-medium text-(--color-brand-600) hover:underline">{{ $c->name() }}</a><span class="block text-xs text-(--color-ink-muted)">{{ $c->code }}</span></td>
                    <td class="{{ $td }}"><x-platform-status :status="(string) $c->platform_status" /></td>
                    <td class="{{ $td }}">{{ $plan?->name() ?? '—' }}</td>
                    <td class="{{ $td }} text-right tabular-nums">{{ (int) ($people[$c->id] ?? 0) }} / {{ (int) ($c->max_users ?? $plan?->max_users ?? 0) }}</td>
                    <td class="{{ $td }} text-right tabular-nums">{{ (int) ($branches[$c->id] ?? 0) }} / {{ (int) ($c->max_branches ?? $plan?->max_branches ?? 0) }}</td>
                    <td class="{{ $td }}">{{ $c->platform_status === 'trial' && $c->trial_ends_at ? \Illuminate\Support\Carbon::parse($c->trial_ends_at)->translatedFormat('j M Y') : '—' }}</td>
                    <td class="{{ $td }}">{{ $c->platform_origin ? __('platform.origin.'.$c->platform_origin) : '—' }}</td>
                    {{-- ⭐ ⋮ অ্যাকশন — দেখা, সম্পাদনা, মডিউল, অবস্থা বদল (মালিক, ১৫ ডিসেম্বর ২০২৬: "3টা ডট দিয়ে অ্যাকশন বাটন … এডিট, আপডেট, ডিলিট").
                         ⛔ মোছা নয়, "বন্ধ" — কোম্পানির খাতায় হিসাব থাকে, মুছলে ফেরে না; বন্ধ/স্থগিত কারণসহ বিস্তারিত পাতায় --}}
                    <td class="{{ $td }} text-right" data-company-actions>
                        <x-ui.row-actions :items="array_values(array_filter([
                            ['label' => __('platform.act_open'), 'url' => route('platform.company.show', $c), 'icon' => 'eye', 'peek' => false],
                            ['label' => __('platform.act_edit'), 'url' => route('platform.company.show', $c).'#limits', 'icon' => 'edit', 'peek' => false],
                            ['label' => __('platform.act_modules'), 'url' => route('platform.company.modules', $c), 'icon' => 'grid', 'peek' => false],
                            ['line' => true],
                            $c->platform_status === 'suspended'
                                ? ['label' => __('platform.act_resume'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'refresh', 'tone' => 'success', 'peek' => false]
                                : ['label' => __('platform.act_suspend'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'pause', 'peek' => false],
                            $c->platform_status === 'closed' ? null
                                : ['label' => __('platform.act_close'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'trash', 'tone' => 'danger', 'peek' => false],
                        ]))" />
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-ui.list-totals :rows="$companies" />
            <x-ui.pager :rows="$companies" />
    </section>
</x-layouts.app>
