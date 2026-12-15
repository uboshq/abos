{{-- ⭐ প্ল্যাটফর্ম › সব কোম্পানি ও অনুমোদনের অপেক্ষা — নমুনা ১ (মালিক, ১৩ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.title') }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-platform-kpis data-figures>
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

    {{-- ⭐ সব কোম্পানি — এক-লাইনের বার: খোঁজা · ছাঁকনি (প্যানেলে) · সাজানো · প্রিন্ট · Excel (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
    @php
        $companyColumns = [
            ['key' => 'company', 'label' => __('platform.col_company'),
                'render' => fn ($c) => new \Illuminate\Support\HtmlString('<a href="'.e(route('platform.company.show', $c)).'" class="font-medium text-(--color-link) hover:underline">'.e($c->name()).'</a><span class="block text-xs text-(--color-ink-muted)">'.e($c->code).'</span>')],
            ['key' => 'status', 'label' => __('platform.col_status'), 'width' => '9rem',
                'render' => fn ($c) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-platform-status :status="$s" />', ['s' => (string) $c->platform_status]))],
            ['key' => 'plan', 'label' => __('platform.col_plan'), 'render' => fn ($c) => $c->platformPlan?->name() ?? '—'],
            ['key' => 'people', 'label' => __('platform.col_people'), 'numeric' => true, 'width' => '7rem',
                'render' => fn ($c) => (int) ($people[$c->id] ?? 0).' / '.(int) ($c->max_users ?? $c->platformPlan?->max_users ?? 0)],
            ['key' => 'branches', 'label' => __('platform.col_branches'), 'numeric' => true, 'width' => '7rem',
                'render' => fn ($c) => (int) ($branches[$c->id] ?? 0).' / '.(int) ($c->max_branches ?? $c->platformPlan?->max_branches ?? 0)],
            ['key' => 'until', 'label' => __('platform.col_until'), 'width' => '8rem',
                'render' => fn ($c) => $c->platform_status === 'trial' && $c->trial_ends_at ? \Illuminate\Support\Carbon::parse($c->trial_ends_at)->translatedFormat('j M Y') : '—'],
            ['key' => 'origin', 'label' => __('platform.col_origin'), 'render' => fn ($c) => $c->platform_origin ? __('platform.origin.'.$c->platform_origin) : '—'],
        ];
    @endphp
    <section class="mb-1" data-platform-companies>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest', 'oldest'])" :facets="$filters"
                              :columns="$companyColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.companies') }}</h1></x-slot:start>
                    @can('platform.open')
                        <x-slot:end><x-ui.button tone="primary" icon="plus" :href="route('platform.company.create')">{{ __('platform.new_company') }}</x-ui.button></x-slot:end>
                    @endcan
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$companies" :columns="$companyColumns" :empty="__('platform.dash.none')"
                        :row-menu="fn ($c) => view('platform._company-row-menu', ['c' => $c])" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$companies" /></div>
        <x-ui.list-totals :rows="$companies" :columns="$companyColumns" />
    </section>
</x-layouts.app>
