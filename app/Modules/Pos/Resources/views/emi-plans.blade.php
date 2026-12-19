{{--
    ⭐ EMI প্ল্যান — রিটেইল › সেটিং (মালিক, ১৭ ডিসেম্বর ২০২৬)। ব্যাংকের কার্ড × মেয়াদ × দোকানের চার্জ ([[EmiPlanController]])।
    ⭐ ২০ ডিসেম্বর ২০২৬ (CO): তালিকা নিয়মের ছাঁচে — ছাঁকনি, খোঁজা, সাজানো, x-ui.table, প্রতি সারিতে ⋮, নিচে মোট আর পাতা; বদল নিজের পাতায়।
--}}
@php
    use Illuminate\Support\HtmlString;

    $plain = fn ($v) => $v === null ? '—' : rtrim(rtrim((string) $v, '0'), '.');
    $columns = [
        ['key' => 'method', 'label' => __('pos::emi.method'), 'render' => fn ($p) => new HtmlString('<a href="'.e(route('pos.emi_plans.edit', $p)).'" class="font-medium text-(--color-link) hover:underline">'.e((string) $p->paymentMethod?->name()).'</a>')],
        ['key' => 'months', 'label' => __('pos::emi.months'), 'numeric' => true, 'render' => fn ($p) => $p->months],
        ['key' => 'rate', 'label' => __('pos::emi.rate'), 'numeric' => true, 'render' => fn ($p) => $plain($p->merchant_rate).'%'],
        ['key' => 'min', 'label' => __('pos::emi.min'), 'numeric' => true, 'render' => fn ($p) => $p->min_amount === null ? '—' : '৳'.\App\Core\Support\Money::format((string) $p->min_amount, 2)],
        ['key' => 'state', 'label' => __('pos::emi.state'), 'render' => fn ($p) => new HtmlString(($p->is_active
            ? '<span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-success-ink)">'.e(__('pos::emi.on')).'</span>'
            : '<span class="rounded-full bg-(--color-badge-draft-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-draft-ink)">'.e(__('pos::emi.off')).'</span>'))],
    ];
    $menuOf = function ($p): array {
        $items = [\App\Core\Support\RowMenu::head($p->label(), __($p->is_active ? 'pos::emi.on' : 'pos::emi.off')), \App\Core\Support\RowMenu::group('work')];
        $items[] = ['label' => __('pos::emi.edit'), 'icon' => 'edit', 'url' => route('pos.emi_plans.edit', $p), 'peek' => false];
        $items[] = $p->is_active
            ? ['label' => __('pos::emi.turn_off'), 'icon' => 'close', 'url' => route('pos.emi_plans.toggle', $p), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('pos::emi.turn_off')]
            : ['label' => __('pos::emi.turn_on'), 'icon' => 'star', 'url' => route('pos.emi_plans.toggle', $p), 'method' => 'POST', 'tone' => 'success'];
        if (auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')) {
            $items[] = \App\Core\Support\RowMenu::group('look');
            $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $p->label()]), 'peek' => false];
        }

        return $items;
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::emi.title') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::emi.title')" :subtitle="__('pos::emi.lead')" />

    <div class="space-y-4" data-emi-plans>
        <x-ui.errors />
        @if (session('saved'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('saved') }}</p>
        @endif

        <section id="emi-add" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::emi.add') }}</h2>
            @if ($methods->isEmpty())
                <p class="text-sm text-(--color-ink-muted)" data-emi-no-card>{{ __('pos::emi.no_card') }}</p>
            @else
                <form method="POST" action="{{ route('pos.emi_plans.store') }}" class="grid items-end gap-3 sm:grid-cols-5" data-emi-add>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.method') }}
                        <select name="payment_method_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            @foreach ($methods as $method)
                                <option value="{{ $method->id }}" @selected((int) old('payment_method_id') === $method->id)>{{ $method->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.months') }}
                        <select name="months" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            @foreach ($months as $m)
                                <option value="{{ $m }}" @selected((int) old('months') === $m)>{{ $m }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.rate') }}
                        <input name="merchant_rate" value="{{ old('merchant_rate') }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.min') }}
                        <input name="min_amount" value="{{ old('min_amount') }}" inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('pos::emi.add') }}</x-ui.button>
                </form>
            @endif
        </section>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::emi.noun')">
            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="__('pos::emi.title')" :count="(string) $plans->total()" :columns="$columns" :search-placeholder="__('pos::emi.search')" :facets="$filters"
                        :sort="\App\Core\ListFilter\ListSort::labels(['code', 'newest', 'oldest', 'amount_high', 'amount_low'])">
                        @if ($methods->isNotEmpty())
                            <x-slot:actions>
                                <x-ui.button href="#emi-add" tone="primary" icon="plus" data-emi-new>{{ __('pos::emi.add') }}</x-ui.button>
                            </x-slot:actions>
                        @endif
                    </x-ui.toolbar>
                </form>
                <x-ui.table :empty="__('pos::emi.none')" :rows="$plans" :columns="$columns" :compact="\App\Core\Support\Ui::compact()"
                    :view-url="fn ($p) => route('pos.emi_plans.edit', $p)"
                    :row-attributes="fn ($p) => ['data-emi-plan' => $p->id]"
                    :row-menu="fn ($p) => view('pos::partials.row-menu', ['items' => $menuOf($p)])" />
                <x-ui.list-totals :rows="$plans" :columns="$columns" />
                <x-ui.pager :rows="$plans" />
            </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
