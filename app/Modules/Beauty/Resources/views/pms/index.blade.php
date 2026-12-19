{{-- ⭐ হোটেলের স্পা — দিন-শেষে রুমের চার্জ মেলানো ([[PmsController::index()]], পরিকল্পনার সারি 95): পাঠানো, গৃহীত, ব্যর্থ --}}
@php
    $tones = ['accepted' => 'success', 'sent' => 'info', 'retrying' => 'pending', 'failed' => 'danger'];
    $columns = [
        ['key' => 'room_no', 'label' => __('beauty::pms.room'), 'width' => '6rem'],
        ['key' => 'guest_name', 'label' => __('beauty::pms.guest'), 'width' => '12rem'],
        ['key' => 'bill', 'label' => __('beauty::pms.bill'), 'width' => '8rem', 'render' => fn ($r) => $bills[$r->sales_invoice_id] ?? '—'],
        ['key' => 'amount', 'label' => __('beauty::pms.amount'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         'render' => fn ($r) => $r->amount === null ? '—' : \App\Core\Support\Money::format((string) $r->amount, 2)],
        ['key' => 'state', 'label' => __('beauty::pms.state'), 'width' => '10rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $tones[$r->state] ?? 'draft', 'text' => __('beauty::pms.states.'.$r->state)])],
        ['key' => 'attempts', 'label' => __('beauty::pms.attempts'), 'width' => '5rem', 'align' => 'end'],
        ['key' => 'pms_ref', 'label' => __('beauty::pms.pms_ref'), 'width' => '8rem', 'render' => fn ($r) => $r->pms_ref ?? '—'],
        ['key' => 'last_error', 'label' => __('beauty::pms.error'), 'width' => '14rem', 'wrap' => true, 'render' => fn ($r) => $r->last_error ?? '—'],
    ];
    $totals = [];
    // the whole filtered day's amount (every page), by the states picked
    $picked = (array) request('state', []);
    $grand = ['amount' => $counts->filter(fn ($c, $s) => $picked === [] || in_array($s, $picked, true))->reduce(fn (string $t, $c) => bcadd($t, (string) ($c->amount ?? '0'), 4), '0')];
    foreach (\App\Modules\Beauty\Models\RoomCharge::LISTED as $s) {
        $c = $counts->get($s);
        $totals[] = ['label' => __('beauty::pms.states.'.$s), 'tone' => $s === 'failed' ? 'bad' : 'ink',
            'value' => (string) ($c->n ?? 0).' · '.\App\Core\Support\Money::format((string) ($c->amount ?? '0'), 2)];
    }
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::pms.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::pms.title')" :subtitle="($branches[$branch] ?? '').' · '.\Carbon\CarbonImmutable::parse($day)->format('d/m/Y')"
                      :more="auth()->user()?->can('beauty.pms.manage') ? [['label' => __('beauty::pms.open_settings'), 'url' => route('beauty.pms.settings', ['branch' => $branch]), 'icon' => 'settings']] : []" />

    <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('beauty::pms.hint') }}</p>
    @if (session('status'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('status') }}</div>
    @endif
    @if ($link === null || ! $link->enabled)
        <p class="mb-2 text-sm text-(--color-ink-muted)" data-pms-off>{{ __('beauty::pms.off_here') }}</p>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-room-charges class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::pms.title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :facets="$filters" view />
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::pms.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                    :row-attributes="fn ($r) => ['data-room-charge' => $r->public_id, 'data-state' => $r->state]"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::roomCharge($r, $bills[$r->sales_invoice_id] ?? null)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="$totals" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
