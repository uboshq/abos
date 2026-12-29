{{-- ⭐ গ্যাপ ৫ — B2B প্রতিষ্ঠানের লোক ([[TradeMemberController]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;

    $who = fn ($m) => trim(($m->customer?->code ?? '').' · '.($m->customer?->nameWithPoint() ?? ''), ' ·');
    $state = fn ($m) => $m->is_active ? __('commerce::trade.active') : __('commerce::trade.stopped_state');
    $columns = [
        // ⓘ সর্বমোট = কয়টা সারি (পুরো ছাঁকা তালিকা) — দাম/সীমার যোগ অর্থহীন, তাই টাকার ঘরে কিছু নয়
        ['key' => 'customer', 'label' => __('commerce::trade.col.customer'), 'total' => 'shown', 'width' => '14rem', 'render' => $who],
        ['key' => 'name', 'label' => __('commerce::trade.col.name'), 'width' => '11rem'],
        ['key' => 'phone', 'label' => __('commerce::trade.col.phone'), 'width' => '9rem'],
        ['key' => 'role', 'label' => __('commerce::trade.col.role'), 'width' => '8rem', 'render' => fn ($m) => __('commerce::trade.role.'.$m->role)],
        ['key' => 'order_limit', 'label' => __('commerce::trade.col.limit'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($m) => $m->order_limit === null ? __('commerce::trade.no_limit') : \App\Core\Support\Money::format($m->order_limit, 2)],
        ['key' => 'is_active', 'label' => __('commerce::trade.col.state'), 'width' => '7rem', 'render' => $state],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($m) => CommerceRowMenu::menu((string) $m->name, $state($m), null, null, [
        $canManage ? ['label' => __('commerce::trade.edit'), 'icon' => 'edit', 'url' => route('commerce.trade.index', ['edit' => $m->id])] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::trade.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade.intro') }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::trade.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :grand="['customer' => __('core.list.rows', ['count' => $rows->total()])]" :row-menu="$rowMenu" :empty="__('commerce::trade.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <section data-boxed aria-labelledby="trade-form-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="trade-form-h" class="font-semibold">{{ $editing ? __('commerce::trade.edit_title', ['name' => $editing->name]) : __('commerce::trade.new_title') }}</h2>
                <form method="POST" action="{{ route('commerce.trade.save', $editing?->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        @if ($editing)
                            <p class="text-sm">{{ __('commerce::trade.col.customer') }}: {{ $editing->customer?->code }} · {{ $editing->customer?->nameWithPoint() }}</p>
                        @else
                            <x-ui.field name="customer_code" :label="__('commerce::trade.field.customer_code')" :value="old('customer_code')" maxlength="40" required spellcheck="false" />
                        @endif
                        <x-ui.field name="name" :label="__('commerce::trade.col.name')" :value="old('name', $editing?->name)" maxlength="120" required />
                        <x-ui.field name="phone" type="tel" :label="__('commerce::trade.col.phone')" :value="old('phone', $editing?->phone)" maxlength="20" required />
                        <x-ui.select name="role" :label="__('commerce::trade.col.role')" :options="['buyer' => __('commerce::trade.role.buyer'), 'approver' => __('commerce::trade.role.approver')]"
                                     :selected="old('role', $editing?->role ?? 'buyer')" required />
                        <x-ui.field name="order_limit" type="number" step="0.01" min="0" :label="__('commerce::trade.col.limit')" :value="old('order_limit', $editing?->order_limit)"
                                    :hint="__('commerce::trade.field.limit_hint')" />
                    </div>
                    <div class="flex flex-wrap items-end gap-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $editing?->is_active ?? true))>
                            {{ __('commerce::trade.active') }}
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::trade.save') }}</x-ui.button>
                    </div>
                </form>
                @if ($editing && $editing->is_active)
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('commerce.trade.destroy', $editing) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::trade.stop') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
