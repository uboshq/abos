{{--
    ⭐ একটা সদস্যপদ — মেয়াদকাল, ফি, ভর্তি ফি, সুবিধা (ফ্রি সেশন, সেবা/পণ্যে ছাড়), নিয়ম, কতজন সদস্য; উপরে কাজের বোতাম।
    ⓘ নিয়ন্ত্রক [[\App\Modules\Beauty\Http\Controllers\Plans\MembershipPlanController::show()]]।
--}}
@php
    use App\Core\Support\Money;

    $pct = fn (?string $v) => $v !== null ? rtrim(rtrim($v, '0'), '.').'%' : '—';
    $freeColumns = [
        ['key' => 'sl', 'label' => __('beauty::plan.line.serial'), 'numeric' => true, 'width' => '4rem', 'render' => fn ($r, $i) => $i + 1],
        ['key' => 'service', 'label' => __('beauty::plan.line.service'), 'render' => fn ($r) => $serviceNames[$r['id']] ?? '—'],
        ['key' => 'qty', 'label' => __('beauty::plan.line.free_qty'), 'numeric' => true, 'width' => '10rem', 'total' => 'quantity', 'raw' => fn ($r) => $r['qty'], 'render' => fn ($r) => $r['qty']],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $plan->name_en }}</x-slot:title>

    {{-- ⓘ "⋯" — সম্পাদনা · কপি · ছাপা · ইতিহাস (Tab2-এর House-Rules, CO ২০ ডিসেম্বর) --}}
    <x-ui.page-header :more="array_values(array_filter([
        auth()->user()?->can('beauty.membership.manage') ? ['label' => __('beauty::plan.act.edit'), 'url' => route('beauty.membership_plan.edit', $plan), 'icon' => 'edit', 'peek' => false] : null,
        auth()->user()?->can('beauty.membership.manage') ? ['label' => __('beauty::plan.act.copy'), 'url' => route('beauty.membership_plan.copy', $plan), 'method' => 'post', 'icon' => 'paper'] : null,
        ['label' => __('beauty::list.crm.print'), 'url' => route('beauty.membership_plan.show', [$plan, 'print' => 1]), 'icon' => 'printer', 'blank' => true],
        ['label' => __('beauty::plan.act.history'), 'url' => route('beauty.membership_plan.history', $plan), 'icon' => 'clock'],
    ]))" :title="$plan->name_en" :subtitle="$plan->name_bn" />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    <div class="mb-4 flex flex-wrap items-center gap-2" data-plan-actions>
        @include('beauty::plans.partials.state', ['on' => (bool) $plan->is_active])
        <span class="flex-1"></span>
        @can('beauty.membership.manage')
            <x-ui.button tone="primary" icon="edit" :href="route('beauty.membership_plan.edit', $plan)">{{ __('beauty::plan.act.edit') }}</x-ui.button>
        @endcan
        @include('beauty::plans.partials.row-menu', ['plan' => $plan, 'kind' => 'membership'])
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-4" data-plan-facts>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.period') }}</dt><dd>{{ $periods[$plan->period] ?? $plan->period }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.fee') }}</dt><dd class="num">{{ Money::format((string) $plan->price) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.joining_fee') }}</dt><dd class="num">{{ bccomp((string) ($plan->joining_fee ?? '0'), '0', 4) > 0 ? Money::format((string) $plan->joining_fee) : '—' }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.field.vat') }}</dt><dd>{{ $plan->vat_rate_id ? ($taxes[$plan->vat_rate_id] ?? '—') : __('beauty::plan.field.no_vat') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.service_off') }}</dt><dd class="num">{{ $pct(isset($benefits['discount_percent']) ? (string) $benefits['discount_percent'] : null) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.product_off') }}</dt><dd class="num">{{ $pct(isset($benefits['product_discount_percent']) ? (string) $benefits['product_discount_percent'] : null) }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.field.freeze_max_days') }}</dt><dd class="num">{{ (int) $plan->freeze_max_days }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.auto_renew') }}</dt><dd>{{ $plan->auto_renew ? __('beauty::plan.yes') : __('beauty::plan.no') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.field.priority_booking') }}</dt><dd>{{ $plan->priority_booking ? __('beauty::plan.yes') : __('beauty::plan.no') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.branches') }}</dt><dd>{{ empty($plan->branches) ? __('beauty::plan.all_branches') : collect($plan->branches)->map(fn ($id) => $branches[$id] ?? '#'.$id)->implode(', ') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.col.online') }}</dt><dd>{{ $plan->sell_online ? __('beauty::plan.yes') : __('beauty::plan.no') }}</dd></div>
            <div><dt class="text-(--color-ink-muted)">{{ __('beauty::plan.active_count') }}</dt><dd class="num" data-plan-sold>{{ $active }} / {{ $sold }}</dd></div>
        </dl>
        @if ($plan->description)
            <p class="mt-3 whitespace-pre-line text-sm">{{ $plan->description }}</p>
        @endif
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::plan.section.free')" :count="(string) count($free)" :columns="$freeColumns" :search="false" :facets="$filters" :density="false" />
        </form>
        <x-ui.table :rows="$free" :columns="$freeColumns" :empty="'—'" :totals="['qty' => (string) array_sum(array_column($free, 'qty'))]"
            :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::planRow($r, 'service', (string) ($serviceNames[$r['id']] ?? '—'))])" />
    </div>
    </x-ui.filter-layout>
    <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('beauty::plan.snapshot_note') }}</p>

    <x-audit.last-change :subject="$plan" />
</x-layouts.app>
