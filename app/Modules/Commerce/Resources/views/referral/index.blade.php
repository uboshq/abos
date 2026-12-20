{{-- ⭐ D5ছ (25 Dec 2026) — রেফারাল: কে কাকে আনলেন, প্রথম অর্ডার, পুরস্কার ([[ReferralController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $orderUrl = fn ($r) => $r->order ? route('commerce.order.show', $r->order) : null;
    $columns = [
        ['key' => 'referrer', 'label' => __('commerce::referral.referrer'), 'width' => '12rem', 'render' => fn ($r) => $r->referrer?->name()],
        ['key' => 'customer', 'label' => __('commerce::referral.new_buyer'), 'width' => '12rem',
         'render' => fn ($r) => new HtmlString(e($r->customer?->nameWithPoint()).'<br><span class="text-xs text-(--color-ink-muted)">'.e($r->created_at?->format('d M Y')).'</span>')],
        ['key' => 'order', 'label' => __('commerce::referral.first_order'), 'width' => '9rem', 'render' => fn ($r) => $r->order
            ? new HtmlString('<a href="'.e($orderUrl($r)).'" class="underline">'.e($r->order->salesOrder?->document_no ?? '#'.$r->order->id).'</a>') : null],
        ['key' => 'status', 'label' => __('commerce::referral.status_label'), 'width' => '12rem',
         'render' => fn ($r) => __('commerce::referral.status.'.$r->status).($r->reason ? ' · '.__('commerce::referral.reason.'.$r->reason) : '')],
        ['key' => 'amount', 'label' => __('commerce::referral.amount'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         // ⓘ বাতিল রেফারালের পুরস্কার যোগে নয় — সর্বমোটও একই নিয়মে ([[ReferralController::index()]])
         'raw' => fn ($r) => $r->status === \App\Modules\Commerce\Models\Referral::VOID ? '0' : (string) ($r->amount ?? '0'), 'render' => fn ($r) => $r->amount !== null ? \App\Core\Support\Money::format($r->amount, 2) : '—'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($r) => CommerceRowMenu::menu((string) $r->customer?->nameWithPoint(), __('commerce::referral.status.'.$r->status), $orderUrl($r), $r->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::referral.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <form method="GET" action="{{ route('commerce.referral.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::referral.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['pending', 'rewarded', 'void'])->mapWithKeys(fn ($s) => [$s => __('commerce::referral.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
        </form>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::referral.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::referral.none')" :rows="$rows" :grand="$grand ?? []" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
