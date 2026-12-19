{{-- ⭐ D5ক (21 Dec 2026) — অনলাইন ফেরত (RMA): অনুরোধ → মানা/ফেরানো → মাল এলে বিক্রয় ফেরতের খসড়া ([[ReturnController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canManage = auth()->user()?->can('commerce.return.manage') ?? false;

    $orderUrl = fn ($r) => $r->order ? route('commerce.order.show', $r->order) : null;
    $columns = [
        ['key' => 'rma', 'label' => 'RMA', 'width' => '9rem',
         'render' => fn ($r) => new HtmlString('RMA-'.e((string) $r->id).'<br><span class="text-xs text-(--color-ink-muted)">'.e($r->created_at?->format('d M H:i').' · '.__('commerce::return.by.'.$r->asked_by)).'</span>')],
        ['key' => 'order', 'label' => __('commerce::payment.order'), 'width' => '9rem', 'render' => fn ($r) => $r->order
            ? new HtmlString('<a href="'.e($orderUrl($r)).'" class="underline">'.e($r->order->salesOrder?->document_no ?? '#'.$r->order->id).'</a>') : null],
        ['key' => 'goods', 'label' => __('commerce::return.goods'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($r) => collect($r->lines)->map(fn ($l) => ($products->get($l['product_id'])?->name_en ?? '#'.$l['product_id']).' × '.\App\Core\Support\Money::quantity($l['qty'], 4))->implode(' · ')],
        ['key' => 'reason', 'label' => __('commerce::return.reason'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($r) => new HtmlString(e($r->reason).($r->answer ? '<br><span class="text-xs text-(--color-ink-muted)">'.e($r->answer).'</span>' : ''))],
        ['key' => 'status', 'label' => __('commerce::return.status_label'), 'width' => '8rem', 'render' => fn ($r) => __('commerce::return.status.'.$r->status)],
        ['key' => 'next', 'label' => __('commerce::return.next'), 'width' => '18rem',
         'render' => fn ($r) => view('commerce::return.partials.next', ['r' => $r, 'bills' => $bills, 'reasons' => $reasons, 'canManage' => $canManage])],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('commerce::return.status_label'),
            collect(['requested', 'approved', 'received', 'rejected'])->mapWithKeys(fn ($s) => [$s => __('commerce::return.status.'.$s)])->all(), '—'),
    ]);
    $rowMenu = fn ($r) => CommerceRowMenu::menu('RMA-'.$r->id, __('commerce::return.status.'.$r->status), $orderUrl($r), 'RMA-'.$r->id, [
        $r->salesReturn && Route::has('sales.return.show') ? ['label' => (string) $r->salesReturn->document_no, 'icon' => 'eye', 'url' => route('sales.return.show', $r->salesReturn)] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::return.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::return.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::return.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
