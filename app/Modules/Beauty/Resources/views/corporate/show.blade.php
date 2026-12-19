{{-- ⭐ একটা প্রতিষ্ঠানের খাতা — কর্মী, সীমা, আর মাসের হিসাবের কাগজ (পরিকল্পনার সারি ৫৭; [[\App\Modules\Beauty\Customers\CorporateAccounts::statement()]]).
     ⓘ কর্মীর তালিকা ABOS ছাঁচে — ছাঁকনি, খোঁজা, ⋮ মেনু, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬). --}}
@php
    use App\Core\Support\Money;

    $memberColumns = [
        ['key' => 'name', 'label' => __('beauty::corporate.member_name'), 'width' => '16rem',
            'render' => fn ($m) => $m['key'] !== null
                ? new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.customer.show', $m['key'])).'" class="text-(--color-link) hover:underline">'.e($m['name']).'</a>')
                : $m['name']],
        ['key' => 'phone', 'label' => __('beauty::corporate.member_phone'), 'width' => '10rem'],
        ['key' => 'used', 'label' => __('beauty::corporate.used'), 'numeric' => true, 'width' => '10rem', 'total' => 'money',
            'raw' => fn ($m) => (string) $m['used'], 'render' => fn ($m) => Money::format((string) $m['used'])],
        ['key' => 'state', 'label' => __('beauty::corporate.state'), 'width' => '6rem', 'render' => fn ($m) => view('beauty::plans.partials.state', ['on' => (bool) $m['active']])],
    ];
    $billColumns = [
        ['key' => 'day', 'label' => __('beauty::corporate.day'), 'width' => '8rem', 'render' => fn ($r) => \Carbon\CarbonImmutable::parse($r['day'])->format('d/m/Y')],
        ['key' => 'no', 'label' => __('beauty::corporate.bill'), 'width' => '10rem'],
        ['key' => 'member', 'label' => __('beauty::corporate.member_name')],
        ['key' => 'total', 'label' => __('beauty::corporate.amount'), 'numeric' => true, 'width' => '10rem', 'total' => 'money',
            'raw' => fn ($r) => (string) $r['total'], 'render' => fn ($r) => Money::format((string) $r['total'])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $company?->name() ?? __('beauty::corporate.title') }}</x-slot:title>

    {{-- ⓘ "⋯" — সীমা বদল · মাসের হিসাব ছাপা · প্রতিষ্ঠানের গ্রাহক-পাতা (সম্পাদনা আর ইতিহাস সেখানে) — Tab2-এর House-Rules, CO ২০ ডিসেম্বর --}}
    <x-ui.page-header :more="array_values(array_filter([
        ['label' => __('beauty::list.crm.edit_limit'), 'url' => '#corporate-limit', 'icon' => 'edit', 'peek' => false],
        ['label' => __('beauty::list.crm.print'), 'url' => route('beauty.corporate.show', [$account->public_id, 'month' => $month->format('Y-m'), 'print' => 1]), 'icon' => 'printer', 'blank' => true],
        auth()->user()?->can('customer.view') && \Illuminate\Support\Facades\Route::has('customer.show') ? ['label' => __('beauty::list.crm.open_customer'), 'url' => route('customer.show', $account->customer_id), 'icon' => 'eye', 'peek' => false] : null,
    ]))" :title="$company?->name() ?? __('beauty::corporate.title')" :subtitle="__('beauty::corporate.statement_hint')" />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-corporate-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <div class="print-hide grid gap-3 md:grid-cols-2">
        <section data-boxed data-corporate-settings class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <form method="POST" action="{{ route('beauty.corporate.update', $account->public_id) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="member_monthly_limit" id="corporate-limit" inputmode="decimal" :label="__('beauty::corporate.limit')" :value="$account->member_monthly_limit !== null ? bcadd((string) $account->member_monthly_limit, '0', 2) : ''" />
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($account->is_active)> <span>{{ __('beauty::corporate.active') }}</span></label>
                <x-ui.button type="submit">{{ __('beauty::corporate.save') }}</x-ui.button>
            </form>
        </section>

        <section data-boxed data-corporate-add class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <form method="POST" action="{{ route('beauty.corporate.member.add', $account->public_id) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="phone" id="member-phone" type="tel" :label="__('beauty::corporate.member_phone')" />
                <x-ui.field name="name" id="member-name" :label="__('beauty::corporate.member_name')" />
                <x-ui.button type="submit">{{ __('beauty::corporate.add_member') }}</x-ui.button>
            </form>
        </section>
    </div>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::corporate.members')">
    <div data-boxed data-corporate-members class="print-hide my-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <x-ui.toolbar :title="__('beauty::corporate.members')"
                :count="trans_choice('beauty::list.crm.rows', $members->total(), ['count' => $members->total()])"
                :columns="$memberColumns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters" />
        </form>
        <x-ui.table
            :row-menu="fn ($m) => view('beauty::corporate.partials.member-menu', ['m' => $m, 'account' => $account])"
            :row-attributes="fn ($m) => ['data-corporate-member' => $m['public_id']]"
            :grand="$membersGrand"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::corporate.no_members')"
            :rows="$members"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$memberColumns" />
        <x-ui.pager :rows="$members" />
        <x-ui.list-totals :rows="$members" :grand="$membersGrand" :columns="$memberColumns" />
    </div>
    </x-ui.filter-layout>

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" action="{{ route('beauty.corporate.show', $account->public_id) }}" class="flex items-end gap-2">
            <x-ui.field name="month" id="statement-month" type="month" :label="__('beauty::corporate.month')" :value="$month->format('Y-m')" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::corporate.show') }}</x-ui.button>
        </form>
        <x-ui.print-view-button />
    </div>

    <section id="statement" data-boxed data-corporate-statement="{{ $month->format('Y-m') }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-1 font-semibold">{{ __('beauty::corporate.statement', ['month' => $month->format('m/Y'), 'company' => $company?->name() ?? '']) }}</h2>
        @if ($statement['waiting'] > 0)
            <p class="mb-2 text-xs text-(--color-ink-muted)" data-corporate-waiting>{{ __('beauty::corporate.waiting', ['n' => $statement['waiting']]) }}
                @foreach ($statement['waiting_bills'] ?? [] as $w)
                    @if (\Illuminate\Support\Facades\Route::has('sales.direct.drafts') && auth()->user()?->can('sales.challan.create'))
                        <a class="text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales.direct.drafts', ['q' => $w['no']]) }}" title="{{ __('beauty::corporate.waiting_open') }}" data-corporate-waiting-open>{{ $w['no'] }}</a>
                    @else
                        <span>{{ $w['no'] }}</span>
                    @endif
                @endforeach
            </p>
        @endif
        <x-ui.table :rows="$statement['rows']" :columns="$billColumns" :empty="__('beauty::corporate.no_bills')"
            :row-attributes="fn ($r) => ['data-corporate-bill' => $r['no']]"
            :row-menu="fn ($r) => view('beauty::corporate.partials.bill-menu', ['r' => $r])"
            :grand="['total' => (string) $statement['total']]" />
        <x-ui.list-totals :rows="count($statement['rows'])" :grand="['total' => (string) $statement['total']]" :columns="$billColumns"
            :totals="collect($statement['members'])->map(fn ($sum, $name) => ['label' => $name, 'value' => \App\Core\Support\Money::format($sum)])->values()->all()" />
    </section>
</x-layouts.app>
