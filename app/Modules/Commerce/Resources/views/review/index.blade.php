{{-- ⭐ D6ক (26 Dec 2026) — রিভিউয়ের সারি: অপেক্ষায় আগে; প্রকাশ/লুকানো আর উত্তর ([[ReviewController::index()]]) --}}
@php
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $canModerate = auth()->user()?->can('commerce.review.moderate') ?? false;

    $columns = [
        ['key' => 'product', 'label' => __('commerce::review.product'), 'width' => '13rem',
         'render' => fn ($r) => new HtmlString(e($r->product?->name_en ?? '#'.$r->product_id).'<br><span class="text-xs text-(--color-ink-muted)">'.e($r->storefront?->code).'</span>')],
        ['key' => 'rating', 'label' => __('commerce::review.rating'), 'width' => '7rem',
         'render' => fn ($r) => new HtmlString('<span aria-label="'.e(__('commerce::review.stars', ['n' => $r->rating])).'">'.str_repeat('★', $r->rating).str_repeat('☆', 5 - $r->rating).'</span>')],
        ['key' => 'body', 'label' => __('commerce::review.body'), 'width' => '18rem', 'wrap' => true,
         'render' => fn ($r) => new HtmlString(e($r->body ?? '—').($r->reply ? '<span class="block text-xs text-(--color-ink-muted)">'.e(__('commerce::review.reply').': '.$r->reply).'</span>' : ''))],
        ['key' => 'customer', 'label' => __('commerce::review.customer'), 'width' => '12rem',
         'render' => fn ($r) => new HtmlString(e($r->customer?->nameWithPoint()).'<br><span class="text-xs text-(--color-ink-muted)">'.e($r->created_at?->format('d M Y')).'</span>')],
        ['key' => 'status', 'label' => __('commerce::review.status_label'), 'width' => '8rem', 'render' => fn ($r) => __('commerce::review.status.'.$r->status)],
    ];
    if ($canModerate) {
        $columns[] = ['key' => 'moderate', 'label' => __('commerce::review.actions'), 'width' => '24rem', 'render' => fn ($r) => view('commerce::review.partials.moderate', ['r' => $r])];
    }
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('commerce::review.status_label'),
            collect(['pending', 'published', 'hidden'])->mapWithKeys(fn ($s) => [$s => __('commerce::review.status.'.$s)])->all(), '—'),
        \App\Core\ListFilter\Facets::pick('rating', __('commerce::review.rating'), collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($n) => [(string) $n => str_repeat('★', $n)])->all(), '—'),
    ]);
    $rowMenu = fn ($r) => CommerceRowMenu::menu((string) ($r->product?->name_en ?? '#'.$r->product_id), __('commerce::review.status.'.$r->status), null, null, [
        $canModerate && $r->status !== 'published' ? ['label' => __('commerce::review.act.publish'), 'icon' => 'check', 'url' => route('commerce.review.decide', $r), 'method' => 'post', 'fields' => ['status' => 'published']] : null,
        $canModerate && $r->status !== 'hidden' ? ['label' => __('commerce::review.act.hide'), 'icon' => 'x', 'tone' => 'danger', 'url' => route('commerce.review.decide', $r), 'method' => 'post', 'fields' => ['status' => 'hidden']] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::review.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::review.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::review.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
