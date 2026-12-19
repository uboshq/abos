{{-- ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন: পরের তারিখ, পণ্য, শেষ অর্ডার, কেন বসেনি ([[SubscriptionController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canManage = auth()->user()?->can('commerce.order.manage') ?? false;

    $lastUrl = fn ($s) => $s->lastOrder ? route('commerce.order.show', $s->lastOrder) : null;
    $columns = [
        ['key' => 'customer', 'label' => __('commerce::subscription.customer'), 'width' => '13rem',
         'render' => fn ($s) => new HtmlString(e($s->customer?->nameWithPoint()).'<br><span class="text-xs text-(--color-ink-muted)">'.e($s->storefront?->code.' · '.$s->customer?->phone).'</span>')],
        ['key' => 'goods', 'label' => __('commerce::subscription.goods'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($s) => $s->lines->map(fn ($l) => ($l->product?->name_en ?? '#'.$l->product_id).' × '.\App\Core\Support\Money::quantity($l->qty, 4))->implode(', ')],
        ['key' => 'every', 'label' => __('commerce::subscription.every_label'), 'width' => '8rem', 'render' => fn ($s) => __('commerce::subscription.every', ['days' => $s->every_days])],
        ['key' => 'next_on', 'label' => __('commerce::subscription.next'), 'width' => '8rem', 'render' => fn ($s) => $s->status === 'cancelled' ? '—' : $s->next_on->format('d M Y')],
        ['key' => 'last', 'label' => __('commerce::subscription.last_order'), 'width' => '9rem', 'render' => fn ($s) => $s->lastOrder
            ? new HtmlString('<a href="'.e($lastUrl($s)).'" class="underline">'.e($s->lastOrder->salesOrder?->document_no ?? '#'.$s->lastOrder->id).'</a>') : '—'],
        ['key' => 'status', 'label' => __('commerce::subscription.status_label'), 'width' => '12rem', 'wrap' => true,
         'render' => fn ($s) => new HtmlString(e(__('commerce::subscription.status.'.$s->status)).($s->last_error
             ? '<span class="block text-xs text-(--color-badge-danger-ink)">'.e(__('commerce::subscription.missed', ['n' => $s->fails]).': '.$s->last_error).'</span>' : ''))],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('commerce::subscription.status_label'),
            collect(['active', 'paused', 'cancelled'])->mapWithKeys(fn ($st) => [$st => __('commerce::subscription.status.'.$st)])->all(), '—'),
    ]);
    $rowMenu = fn ($s) => CommerceRowMenu::menu((string) $s->customer?->nameWithPoint(), __('commerce::subscription.status.'.$s->status), $lastUrl($s), null,
        $canManage ? collect(['active' => ['pause', 'cancel'], 'paused' => ['resume', 'cancel'], 'cancelled' => []][$s->status] ?? [])
            ->map(fn ($act) => ['label' => __('commerce::subscription.act.'.$act), 'icon' => $act === 'cancel' ? 'x' : 'check', 'tone' => $act === 'cancel' ? 'danger' : null,
                'url' => route('commerce.subscription.act', [$s, $act]), 'method' => 'post'])->all() : []);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::subscription.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::subscription.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::subscription.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
