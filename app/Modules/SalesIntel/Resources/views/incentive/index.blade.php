{{--
    ⭐ ইনসেনটিভের নিয়ম (নমুনা v3 পর্দা ১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ ট্যাব: চালু · শেষ · হিসাব (মাস)। নিয়মের সারি: নিয়ম · ধরন · পণ্য · কোন হিসাবে · কে পাবে · সময় · সর্বোচ্চ; নিচে হাতে মেলানো উদাহরণ।
    ⓘ হিসাবের ট্যাবে মাস বেছে "হিসাব চালান" — ফল: কে · নিয়ম · পরিমাণ/বিক্রি · গুচ্ছ/অর্জন % · হিসাবে · পাওনা (সীমায় আটকালে বলে)।
--}}
@php
    use App\Core\Support\Money;
    $monthName = $month->copy()->locale(app()->getLocale())->translatedFormat('F Y');
    $payees = function (array $list): string {
        $names = array_map(fn ($p) => __('sales_intel::incentive.payee.'.$p), $list);

        return count($names) === 2 ? __('sales_intel::incentive.both', ['a' => $names[0], 'b' => $names[1]]) : implode(', ', $names);
    };
    $tabs = [
        ['key' => 'active', 'label' => __('sales_intel::incentive.tab_active'), 'url' => request()->fullUrlWithQuery(['tab' => null, 'page' => null]), 'count' => $counts['active'], 'active' => $tab === 'active'],
        ['key' => 'ended', 'label' => __('sales_intel::incentive.tab_ended'), 'url' => request()->fullUrlWithQuery(['tab' => 'ended', 'page' => null]), 'count' => $counts['ended'], 'active' => $tab === 'ended'],
        ['key' => 'calc', 'label' => __('sales_intel::incentive.tab_calc', ['month' => $monthName]), 'url' => request()->fullUrlWithQuery(['tab' => 'calc', 'page' => null]), 'active' => $tab === 'calc'],
    ];
    $ruleColumns = [
        ['key' => 'name', 'label' => __('sales_intel::incentive.col_rule'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline font-semibold" href="'.e(route('sales_intel.incentives.edit', $r)).'">'.e($r->name).'</a>')],
        ['key' => 'type', 'label' => __('sales_intel::incentive.col_type'), 'width' => '8rem', 'render' => fn ($r) => __('sales_intel::incentive.type.'.$r->type)],
        ['key' => 'product', 'label' => __('sales_intel::incentive.col_product'), 'render' => fn ($r) => $r->product ? ($r->product->name_bn ?: $r->product->name_en) : __('sales_intel::incentive.all_products')],
        ['key' => 'base', 'label' => __('sales_intel::incentive.col_base'), 'width' => '8rem', 'render' => fn ($r) => __('sales_intel::incentive.base.'.$r->base)],
        ['key' => 'payees', 'label' => __('sales_intel::incentive.col_payee'), 'render' => fn ($r) => $payees((array) $r->payees)],
        ['key' => 'period', 'label' => __('sales_intel::incentive.col_period'), 'width' => '13rem',
         'render' => fn ($r) => $r->starts_on->format('d-m-Y').' → '.$r->ends_on->format('d-m-Y')],
        ['key' => 'cap', 'label' => __('sales_intel::incentive.col_cap'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($r) => $r->cap === null ? '—' : '৳'.Money::format($r->cap)],
    ];
    $payoutColumns = [
        ['key' => 'who', 'label' => __('sales_intel::incentive.col_payee_name'),
         'render' => fn ($p) => ($names[$p->payee_type.':'.$p->payee_id] ?? '—').' ('.__('sales_intel::incentive.payee.'.$p->payee_type).')'],
        ['key' => 'rule', 'label' => __('sales_intel::incentive.col_rule'), 'render' => fn ($p) => $p->rule_snapshot['name'] ?? '—'],
        ['key' => 'base_qty', 'label' => __('sales_intel::incentive.col_base_qty'), 'numeric' => true, 'width' => '8rem',
         'render' => fn ($p) => $p->base_qty === null ? '—' : rtrim(rtrim((string) $p->base_qty, '0'), '.')],
        ['key' => 'base_amount', 'label' => __('sales_intel::incentive.col_base_amount'), 'numeric' => true, 'width' => '10rem',
         'render' => fn ($p) => $p->base_amount === null ? '—' : '৳'.Money::format($p->base_amount)],
        ['key' => 'groups', 'label' => __('sales_intel::incentive.col_groups').' / '.__('sales_intel::incentive.col_percent'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($p) => $p->groups !== null ? (string) $p->groups : ($p->achieved_percent === null ? '—' : Money::round((string) $p->achieved_percent, 1).'%')],
        ['key' => 'earned', 'label' => __('sales_intel::incentive.col_earned'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($p) => '৳'.Money::format($p->earned)],
        ['key' => 'paid', 'total' => 'money', 'label' => __('sales_intel::incentive.col_paid'), 'numeric' => true, 'width' => '12rem',
         'render' => fn ($p) => new \Illuminate\Support\HtmlString('<b>৳'.e(Money::format($p->paid)).'</b>'.($p->capped ? ' <span class="rounded-full bg-(--color-badge-warning-bg) px-2 py-0.5 text-xs text-(--color-badge-warning-ink)">'.e(__('sales_intel::incentive.capped')).'</span>' : ''))],
        ['key' => 'calculated_at', 'label' => __('sales_intel::incentive.col_calculated'), 'width' => '9rem', 'render' => fn ($p) => \App\Core\Support\DateFormat::format($p->calculated_at)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::incentive.title') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if (session('warning'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ session('warning') }}</div>
    @endif

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::incentive.title')" />

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('sales_intel::incentive.title')" :columns="$tab === 'calc' ? $payoutColumns : $ruleColumns" :quiet="['tab', 'month']" view>
            <x-slot:actions>
                @can('sales_intel.incentive.manage')
                    @if ($tab === 'calc')
                        <form method="POST" action="{{ route('sales_intel.incentives.calculations.store') }}" class="inline-flex items-center gap-2" data-incentive-run>
                            @csrf
                            <label class="sr-only" for="calc-month">{{ __('sales_intel::incentive.col_period') }}</label>
                            <input id="calc-month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 text-sm">
                            <x-ui.button type="submit" tone="primary">{{ __('sales_intel::incentive.calc_run', ['month' => $monthName]) }}</x-ui.button>
                        </form>
                    @else
                        <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.incentives.create')">{{ __('sales_intel::incentive.new') }}</x-ui.button>
                    @endif
                @endcan
            </x-slot:actions>
        </x-ui.toolbar>

        @if ($tab === 'calc')
            <p class="px-3 py-2 text-2xs text-(--color-ink-muted)"><span aria-hidden="true">ⓘ</span> {{ __('sales_intel::incentive.calc_hint') }}</p>
            <x-ui.table :rows="$payouts" :columns="$payoutColumns" :grand="['paid' => $payoutTotal]" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::incentive.none_calc')" />
            <x-ui.pager :rows="$payouts" />
            <x-ui.list-totals :rows="$payouts" :grand="['paid' => $payoutTotal]" :columns="$payoutColumns" />
        @else
            <x-ui.table :rows="$rules" :columns="$ruleColumns" :view-url="fn ($r) => route('sales_intel.incentives.edit', $r)" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::incentive.none')" />
            <x-ui.pager :rows="$rules" />
            <x-ui.list-totals :rows="$rules" />
            <p class="border-t border-(--color-border) px-4 py-3 text-sm" data-incentive-example>
                <b>{{ __('sales_intel::incentive.example') }}:</b> {{ __('sales_intel::incentive.example_text') }}
            </p>
        @endif
    </div>
</x-layouts.app>
