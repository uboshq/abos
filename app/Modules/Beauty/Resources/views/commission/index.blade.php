{{-- ⭐ বিউটি কমিশন — মাসের সারাংশ, কর্মী ধরে ([[CommissionController::index()]]); view_own হলে কেবল নিজের সারি --}}
@php
    use Illuminate\Support\HtmlString;

    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $columns = [
        ['key' => 'professional', 'label' => __('beauty::commission.f.professional'), 'width' => '14rem',
         'render' => fn ($r) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.commission.statement', ['professional' => $r->professional_id, 'period' => $period])).'">'.e($people[$r->professional_id]->display_name ?? '#'.$r->professional_id).'</a>')],
        ['key' => 'engagement', 'label' => __('beauty::commission.f.engagement'), 'width' => '8rem',
         'render' => fn ($r) => __('beauty::commission.engagement.'.($people[$r->professional_id]->engagement ?? 'staff'))],
        ['key' => 'sales', 'label' => __('beauty::commission.f.sales'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->sales)],
        ['key' => 'bonus', 'label' => __('beauty::commission.f.bonus'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->bonus)],
        ['key' => 'tips', 'label' => __('beauty::commission.f.tips'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->tips)],
        ['key' => 'freelance', 'label' => __('beauty::commission.f.freelance'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->freelance)],
        ['key' => 'rent', 'label' => __('beauty::commission.f.rent'), 'numeric' => true, 'width' => '8rem', 'total' => 'money', 'render' => fn ($r) => $money($r->rent)],
        ['key' => 'total', 'label' => __('beauty::commission.f.total'), 'numeric' => true, 'width' => '9rem', 'total' => 'money', 'render' => fn ($r) => $money($r->total)],
        ['key' => 'target', 'label' => __('beauty::commission.f.target_progress'), 'width' => '10rem',
         'render' => fn ($r) => ($t = $targets[$r->professional_id] ?? null) === null ? '—'
            : new HtmlString('<span data-commission-target class="tabular-nums">'.e($t['percent']).'% · ৳'.e($money($t['target'])).'</span>'.($t['met'] ? ' <span class="text-(--color-ink-muted)">✓</span>' : ''))],
        ['key' => 'open_lines', 'label' => __('beauty::commission.f.open'), 'width' => '6rem', 'render' => fn ($r) => (int) $r->open_lines > 0 ? (string) (int) $r->open_lines : '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::commission.title') }}</x-slot:title>

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        @can('beauty.commission.approve')
            <form method="POST" action="{{ route('beauty.commission.close') }}" data-commission-close>
                @csrf <input type="hidden" name="period" value="{{ $period }}">
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::commission.close') }}</x-ui.button>
            </form>
            <form method="POST" action="{{ route('beauty.commission.approve') }}" data-commission-approve>
                @csrf <input type="hidden" name="period" value="{{ $period }}">
                <x-ui.button type="submit" tone="primary">{{ __('beauty::commission.approve_all') }}</x-ui.button>
            </form>
        @endcan
    </div>
    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-commission-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-commission-period>
            <x-ui.toolbar :title="__('beauty::commission.title').' · '.$period" :count="(string) $rows->total()" :columns="$columns" :search="false" :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.commission.plans')
                        <x-ui.button tone="secondary" icon="settings" :href="route('beauty.commission.plans')">{{ __('beauty::commission.plans_title') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::commission.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::commissionPerson($r, $people[$r->professional_id]->display_name ?? '#'.$r->professional_id, $period)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
