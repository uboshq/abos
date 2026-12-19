{{-- ⭐ বিউটি কমিশন — এক কর্মীর মাসের বিবরণী, কাজের তালিকা ([[CommissionController::statement()]]); ফ্রিল্যান্সার হলে নিষ্পত্তি --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $columns = [
        ['key' => 'date', 'label' => __('beauty::commission.f.date'), 'width' => '8rem', 'render' => fn ($l) => $l->created_at?->format('d/m/Y')],
        ['key' => 'source', 'label' => __('beauty::commission.f.source'), 'width' => '9rem', 'render' => fn ($l) => __('beauty::commission.source.'.$l->source)],
        ['key' => 'ref', 'label' => __('beauty::commission.f.ref'), 'width' => '12rem', 'render' => fn ($l) => $l->note ? $l->source_ref.' · '.$l->note : $l->source_ref],
        ['key' => 'base', 'label' => __('beauty::commission.f.base'), 'numeric' => true, 'width' => '9rem', 'total' => 'money', 'render' => fn ($l) => $money($l->base)],
        ['key' => 'amount', 'label' => __('beauty::commission.f.amount'), 'numeric' => true, 'width' => '9rem', 'total' => 'money', 'render' => fn ($l) => $money($l->amount)],
        ['key' => 'state', 'label' => __('beauty::commission.f.state'), 'width' => '7rem', 'render' => fn ($l) => __('beauty::commission.state.'.$l->state)],
        ['key' => 'paid_ref', 'label' => __('beauty::commission.f.paid_ref'), 'width' => '9rem', 'render' => fn ($l) => $l->payroll_ref ?? '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $professional->display_name }} · {{ __('beauty::commission.statement') }}</x-slot:title>
    <x-ui.page-header :title="$professional->display_name.' — '.__('beauty::commission.statement').' '.$period"
        :subtitle="__('beauty::commission.engagement.'.($professional->engagement ?? 'staff')).' · '.__('beauty::commission.own_total').' '.$money($own['commission']).' · '.__('beauty::commission.own_tips').' '.$money($own['tips'])" />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::commission.period') }}</span>
                <input type="month" name="period" value="{{ $period }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::commission.show') }}</x-ui.button>
        </form>
        <x-ui.button tone="secondary" icon="printer" :href="route('beauty.commission.statement', ['professional' => $professional->id, 'period' => $period, 'print' => 1])" target="_blank" data-commission-print>{{ __('beauty::commission.print') }}</x-ui.button>
        @can('beauty.commission.approve')
            @unless ($freelance)
                <form method="POST" action="{{ route('beauty.commission.approve') }}">
                    @csrf <input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="professional_id" value="{{ $professional->id }}">
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::commission.approve') }}</x-ui.button>
                </form>
            @endunless
        @endcan
    </div>
    <x-ui.errors />

    @if ($freelance)
        <section data-boxed data-commission-settle class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <p class="mb-2"><span class="font-medium">{{ __('beauty::commission.due') }}:</span> <span class="tabular-nums">{{ $money($due ?? '0') }}</span></p>
            @can('beauty.commission.approve')
                @if ($accounts->isNotEmpty() && bccomp((string) $due, '0', 4) > 0)
                    <form method="POST" action="{{ route('beauty.commission.settle', ['professional' => $professional->id]) }}" class="flex flex-wrap items-end gap-2">
                        @csrf <input type="hidden" name="period" value="{{ $period }}">
                        <x-ui.money-account name="money_account_id" :accounts="$accounts" :label="__('beauty::commission.settle_from')" required />
                        <x-ui.button type="submit" tone="primary">{{ __('beauty::commission.settle') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </section>
    @endif

    @if ($renter)
        <section data-boxed data-commission-rent class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <p class="mb-2"><span class="font-medium">{{ __('beauty::commission.rent_due') }}:</span> <span class="tabular-nums" data-rent-due>{{ $money($rentDue ?? '0') }}</span></p>
            @can('beauty.commission.approve')
                @if ($accounts->isNotEmpty() && bccomp((string) $rentDue, '0', 4) > 0)
                    <form method="POST" action="{{ route('beauty.commission.rent', ['professional' => $professional->id]) }}" class="flex flex-wrap items-end gap-2" data-rent-form>
                        @csrf <input type="hidden" name="period" value="{{ $period }}">
                        <x-ui.field name="amount" type="number" step="0.01" min="0.01" :label="__('beauty::commission.rent_amount')" :value="old('amount', bcadd((string) $rentDue, '0', 2))" required />
                        <x-ui.money-account name="money_account_id" :accounts="$accounts" :label="__('beauty::commission.rent_into')" required />
                        <x-ui.button type="submit" tone="primary">{{ __('beauty::commission.rent_collect') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </section>
    @endif

    <div data-boxed data-commission-lines class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::commission.statement')" :count="(string) $lines->total()" :columns="$columns" :search="false" :filter="false" />
        <x-ui.table :empty="__('beauty::commission.empty')" :rows="$lines" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::commissionLine($r, $professional, $period)])" />
        <x-ui.list-totals :rows="$lines" :columns="$columns" />
        <x-ui.pager :rows="$lines" />
    </div>
</x-layouts.app>
