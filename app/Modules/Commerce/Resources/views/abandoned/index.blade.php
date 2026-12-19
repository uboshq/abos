{{-- ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউট ([[AbandonedCartController]]); কেবল দেখা --}}
@php
    use App\Modules\Commerce\Http\Controllers\AbandonedCartController;
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $buyer = fn ($c) => $c->customer ? $c->customer->code.' · '.$c->customer->nameWithPoint() : ($c->name ?? '—');
    $columns = [
        ['key' => 'updated_at', 'label' => __('commerce::abandoned.when'), 'width' => '10rem', 'render' => fn ($c) => $c->updated_at?->format('d M Y H:i')],
        ['key' => 'shop', 'label' => __('commerce::abandoned.shop'), 'width' => '7rem', 'render' => fn ($c) => $c->storefront?->code],
        ['key' => 'buyer', 'label' => __('commerce::abandoned.buyer'), 'width' => '13rem', 'render' => $buyer],
        ['key' => 'phone', 'label' => __('commerce::abandoned.phone'), 'width' => '9rem', 'render' => fn ($c) => $c->consent
            ? new HtmlString('<a href="tel:'.e($c->phone).'" class="text-(--color-link) underline-offset-2 hover:underline">'.e($c->phone).'</a>')
            : new HtmlString('<span title="'.e(__('commerce::abandoned.no_consent')).'">'.e(AbandonedCartController::masked($c->phone)).'</span>')],
        ['key' => 'items', 'label' => __('commerce::abandoned.items'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($c) => collect((array) $c->lines)->map(fn ($l) => ($names[(int) ($l['product_id'] ?? 0)] ?? '#'.($l['product_id'] ?? '')).' × '.rtrim(rtrim((string) ($l['qty'] ?? ''), '0'), '.'))->implode(' · ')],
        ['key' => 'reminders', 'label' => __('commerce::abandoned.reminders'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($c) => (string) (int) $c->reminders],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::one('status', __('commerce::abandoned.status_label'),
            collect(AbandonedCartController::STATUSES)->mapWithKeys(fn ($s) => [$s => __('commerce::abandoned.status.'.$s)])->all(), $status),
    ]);
    // ⓘ কেবল দেখা — ফোনে সম্মতি থাকলে ফোন করা
    $rowMenu = fn ($c) => CommerceRowMenu::menu($buyer($c), __('commerce::abandoned.status.'.$status), null, (string) $c->public_id, [
        $c->consent && $c->phone ? ['label' => (string) $c->phone, 'icon' => 'phone', 'url' => 'tel:'.$c->phone] : null,
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::menu.abandoned') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        {{-- ⓘ `data-figures` — চলতি সংখ্যার লাইন, পাতার ব্যাখ্যা নয়: ABOS রূপের মাথার স্ক্রিপ্ট ([[abos-list-head.js]]) এটাকে ⓘ-তে লুকাত (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
        <p class="text-sm text-(--color-ink-muted)" data-recovery data-figures>{{ __('commerce::abandoned.recovery', ['converted' => $recent['converted'], 'all' => $recent['all'], 'days' => 30]) }}</p>

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed data-abandoned class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::menu.abandoned')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::abandoned.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-attributes="fn ($c) => ['data-cart' => $c->public_id]" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
