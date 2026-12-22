{{--
    ⭐ একটা প্যাকেজ — সারি, মূল্যমান, দাম, ছাড়, নিয়ম, কত বিক্রি; উপরে কাজের বোতাম (সম্পাদনা · কপি · চালু/বন্ধ · ইতিহাস)।
    ⓘ নিয়ন্ত্রক [[\App\Modules\Beauty\Http\Controllers\Plans\PackagePlanController::show()]]।
--}}
@php
    use App\Core\Support\Money;

    $itemColumns = [
        ['key' => 'sl', 'label' => __('beauty::plan.line.serial'), 'numeric' => true, 'width' => '4rem', 'render' => fn ($r, $i) => $i + 1],
        ['key' => 'type', 'label' => __('beauty::plan.line.type'), 'width' => '7rem', 'render' => fn ($r) => __('beauty::plan.types.'.$r['type'])],
        ['key' => 'item', 'label' => __('beauty::plan.line.item'), 'render' => fn ($r) => $names[$r['type'].':'.$r['id']] ?? '—'],
        ['key' => 'qty', 'label' => __('beauty::plan.line.qty'), 'numeric' => true, 'width' => '8rem', 'total' => 'quantity', 'raw' => fn ($r) => (int) $r['qty'], 'render' => fn ($r) => (int) $r['qty']],
        ['key' => 'value', 'label' => __('beauty::plan.line.value'), 'numeric' => true, 'width' => '10rem', 'total' => 'money',
            'raw' => fn ($r) => bcadd((string) $r['value'], '0', 4), 'render' => fn ($r) => Money::format((string) $r['value'])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $plan->name_en }}</x-slot:title>

    {{-- ⓘ "⋯" — সম্পাদনা · কপি · ছাপা · ইতিহাস (Tab2-এর House-Rules, CO ২০ ডিসেম্বর) --}}
    <x-ui.page-header :more="array_values(array_filter([
        auth()->user()?->can('beauty.package.manage') ? ['label' => __('beauty::plan.act.edit'), 'url' => route('beauty.package_plan.edit', $plan), 'icon' => 'edit', 'peek' => false] : null,
        auth()->user()?->can('beauty.package.manage') ? ['label' => __('beauty::plan.act.copy'), 'url' => route('beauty.package_plan.copy', $plan), 'method' => 'post', 'icon' => 'paper'] : null,
        ['label' => __('beauty::list.crm.print'), 'url' => route('beauty.package_plan.show', [$plan, 'print' => 1]), 'icon' => 'printer', 'blank' => true],
        ['label' => __('beauty::plan.act.history'), 'url' => route('beauty.package_plan.history', $plan), 'icon' => 'clock'],
    ]))" :title="$plan->name_en" :subtitle="$plan->name_bn" />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    <div class="mb-4 flex flex-wrap items-center gap-2" data-plan-actions>
        @include('beauty::plans.partials.state', ['on' => (bool) $plan->is_active])
        <span class="flex-1"></span>
        @can('beauty.package.manage')
            <x-ui.button tone="primary" icon="edit" :href="route('beauty.package_plan.edit', $plan)">{{ __('beauty::plan.act.edit') }}</x-ui.button>
        @endcan
        @include('beauty::plans.partials.row-menu', ['plan' => $plan, 'kind' => 'package'])
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if (bccomp((string) $saving, '0', 1) < 0)
            <p class="mb-3 text-sm font-semibold text-(--color-danger)" role="alert" data-plan-over-priced><x-ui.icon name="alert-triangle" :size="14" class="inline-block align-text-bottom" /> {{ __('beauty::plan.line.over_priced') }}</p>
        @endif
        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-4" data-plan-facts>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.total_value') }}</dt><dd class="num">{{ Money::format($total) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.package_price') }}</dt><dd class="num">{{ Money::format((string) $plan->price) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.saving') }}</dt><dd class="num">@include('beauty::plans.partials.saving', ['saving' => $saving])</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.field.vat') }}</dt><dd>{{ $plan->vat_rate_id ? ($taxes[$plan->vat_rate_id] ?? '—') : __('beauty::plan.field.no_vat') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.validity') }}</dt><dd>{{ $plan->validity_days ? __('beauty::plan.days', ['days' => $plan->validity_days]) : __('beauty::plan.no_limit') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.branches') }}</dt><dd>{{ empty($plan->branches) ? __('beauty::plan.all_branches') : collect($plan->branches)->map(fn ($id) => $branches[$id] ?? '#'.$id)->implode(', ') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.online') }}</dt><dd>{{ $plan->sell_online ? __('beauty::plan.yes') : __('beauty::plan.no') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.field.transferable') }}</dt><dd>{{ $plan->transferable ? __('beauty::plan.yes') : __('beauty::plan.no') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.sold_count') }}</dt><dd class="num" data-plan-sold>{{ $sold }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.active_count') }}</dt><dd class="num">{{ $active }}</dd></div>
        </dl>
        @if ($plan->description)
            <p class="mt-3 whitespace-pre-line text-sm">{{ $plan->description }}</p>
        @endif
        @if ($plan->image_path)
            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($plan->image_path) }}" alt="{{ $plan->name_en }}" class="mt-3 max-h-32 rounded-(--radius-field) object-cover">
        @endif
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::plan.section.lines')" :count="(string) count($items)" :columns="$itemColumns" :search="false" :facets="$filters" :density="false" />
        </form>
        <x-ui.table :rows="$items" :columns="$itemColumns" :empty="__('beauty::plan.needs_rows')"
            :totals="['qty' => (string) array_sum(array_map(fn ($r) => (int) $r['qty'], $items)), 'value' => Money::format(\App\Modules\Beauty\Prepaid\PlanBuilder::totalValue($items))]"
            :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::planRow($r, (string) $r['type'], (string) ($names[$r['type'].':'.$r['id']] ?? '—'))])" />
    </div>
    </x-ui.filter-layout>
    <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('beauty::plan.snapshot_note') }}</p>

    <x-audit.last-change :subject="$plan" />
</x-layouts.app>
