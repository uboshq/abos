{{--
    ⭐ মজুদের তালিকার সারির কাজ (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) — দেখুন · সম্পাদনা · দাম সম্পাদনা · মজুদ ধরে রাখা।
    ⓘ দাম আর ধরে রাখা পপআপে খোলে (পিক, GET লিংক — [[x-ui.row-actions]]); প্রতিটা নিজের চাবিতে, নেই তো দেখায় না।
    ⓘ "মজুদ ধরে রাখা" বিক্রয়ের পাতা (কারও জন্য — গ্রাহক বিক্রয়ের জিনিস); ঠিকানা নামে ডাকা, বিক্রয় বন্ধ থাকলে সারিটা নেই।
--}}
@php
    $may = fn (string $ability): bool => app(\App\Core\Services\GateMemo::class)->ofTheList(auth()->user(), $ability, $product);
    $user = auth()->user();

    // ⓘ "দেখুন" মেনুর মাথা নিজে বসায় ([[RowMenu::dress()]]) — চলাচলের ঘরে, তালিকার চোখের মতোই
    $items = [];

    if ($may('update')) {
        $items[] = [
            'label' => __('core.action.edit'),
            'url' => route('inventory.product.edit', $product),
            'peek' => false,
        ];
        $items[] = [
            'label' => __('inventory::stock_price.title'),
            'url' => route('inventory.stock.price', $product),
        ];
    }

    if (! $product->isService() && $user?->can('inventory.stock.view') && \Illuminate\Support\Facades\Route::has('sales.customer_hold.create')) {
        $items[] = [
            'label' => __('inventory::stock_price.keep_menu'),
            'url' => route('sales.customer_hold.create', $product),
        ];
    }
@endphp
<x-ui.row-actions :label="__('core.table.action_menu')" :items="\App\Core\Support\RowMenu::dress($items, \App\Core\Support\RowMenu::title($product), \App\Core\Support\RowMenu::activeState($product), route('inventory.product.show', $product).'#movements', $product->code ?? null, 'inventory')" />
