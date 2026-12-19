{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — ক্রস-রিডেম্পশনের তালিকা, নতুন সারি, মাসের বিবরণী ([[FranchiseOpsController::redemptions()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $columns = [
        ['key' => 'redeemed_at', 'label' => __('beauty::franchise.xr.f.redeemed_on'), 'width' => '8rem', 'render' => fn ($r) => $r->redeemed_at?->format('d/m/Y')],
        ['key' => 'to_company', 'label' => __('beauty::franchise.xr.f.to_company'), 'width' => '13rem', 'render' => fn ($r) => $r->toCompany?->name_bn ?: $r->toCompany?->name_en],
        ['key' => 'kind', 'label' => __('beauty::franchise.xr.f.kind'), 'width' => '9rem', 'render' => fn ($r) => __('beauty::franchise.xr.kind.'.$r->kind)],
        ['key' => 'reference', 'label' => __('beauty::franchise.xr.f.reference'), 'width' => '9rem', 'render' => fn ($r) => $r->reference ?: '—'],
        ['key' => 'value', 'label' => __('beauty::franchise.xr.f.value'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->value)],
        ['key' => 'rate_percent', 'label' => __('beauty::franchise.xr.f.rate'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => rtrim(rtrim((string) $r->rate_percent, '0'), '.')],
        ['key' => 'payable', 'label' => __('beauty::franchise.xr.f.payable'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->payable)],
        ['key' => 'statement_no', 'label' => __('beauty::franchise.xr.f.statement_no'), 'width' => '11rem',
         'render' => fn ($r) => $r->statement_no
            ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('beauty.franchise.redemptions.statement', ['statement' => $r->statement_no])).'">'.e($r->statement_no).'</a>')
            : new HtmlString('<span class="text-(--color-ink-muted)" data-redemption-open>'.e(__('beauty::franchise.xr.open')).'</span>')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::franchise.xr.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.xr.title')" :subtitle="__('beauty::franchise.xr.hint')" />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-ui.month name="period" :value="$period" :placeholder="__('beauty::franchise.xr.all')" />
            <x-ui.select name="to_company" :label="__('beauty::franchise.xr.f.to_company')" :selected="$to ?: null" placeholder="—" :options="$companies" />
            <x-ui.select name="open" :label="__('beauty::franchise.xr.f.state')" :selected="$open" placeholder="—"
                :options="['open' => __('beauty::franchise.xr.open'), 'settled' => __('beauty::franchise.xr.settled')]" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.show') }}</x-ui.button>
        </form>
    </div>

    @can('beauty.franchise.royalty')
        @if ($companies !== [])
            <div class="print-hide mb-3 grid gap-3 lg:grid-cols-2">
                <form method="POST" action="{{ route('beauty.franchise.redemptions.store') }}" data-redeem-form
                      class="flex flex-wrap items-end gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 text-sm">
                    @csrf
                    <span class="w-full font-semibold">{{ __('beauty::franchise.xr.new') }}</span>
                    <x-ui.select name="to_company_id" :label="__('beauty::franchise.xr.f.to_company')" :selected="old('to_company_id')" :options="$companies" required />
                    <x-ui.select name="kind" :label="__('beauty::franchise.xr.f.kind')" :selected="old('kind', 'package')"
                        :options="collect(\App\Modules\Beauty\Models\Franchise\CrossRedemption::KINDS)->mapWithKeys(fn ($k) => [$k => __('beauty::franchise.xr.kind.'.$k)])->all()" />
                    <x-ui.field name="reference" :label="__('beauty::franchise.xr.f.reference')" :value="old('reference')" maxlength="60" />
                    <x-ui.field name="value" type="number" step="0.01" min="0.01" :label="__('beauty::franchise.xr.f.value')" :value="old('value')" required />
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.xr.f.redeemed_on') }}</span><x-ui.date name="redeemed_on" :value="old('redeemed_on', today()->toDateString())" required /></label>
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::franchise.xr.save') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('beauty.franchise.redemptions.settle') }}" data-settle-form
                      class="flex flex-wrap items-end gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 text-sm">
                    @csrf
                    <span class="w-full font-semibold">{{ __('beauty::franchise.xr.settle') }}</span>
                    <x-ui.select name="to_company_id" :label="__('beauty::franchise.xr.f.to_company')" :selected="old('to_company_id')" :options="$companies" required />
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.xr.f.period') }}</span><x-ui.month name="period" :value="$lastMonth" required /></label>
                    <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.xr.settle') }}</x-ui.button>
                    <span class="w-full text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.xr.settle_hint') }}</span>
                </form>
            </div>
        @endif
    @endcan

    <div data-boxed data-redemption-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="to_company" value="{{ $to ?: '' }}">
            <input type="hidden" name="open" value="{{ $open }}">
            <x-ui.toolbar :title="__('beauty::franchise.xr.title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('beauty::franchise.xr.search')" />
        </form>
        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('beauty::franchise.xr.empty')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::redemption($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
