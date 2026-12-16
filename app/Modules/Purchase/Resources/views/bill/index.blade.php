{{-- ক্রয় বিল — তালিকা। --}}
@php
    $columns = [
        [
            'key' => 'trx_date',
            'label' => __('purchase::field.date'),
            'width' => '7rem',
            'render' => fn ($d) => \App\Core\Support\DateFormat::format($d->trx_date),
        ],
        [
            'key' => 'document_no',
            // ⭐ মালিকের ক্রম, ১ অক্টোবর ২০২৬: Date | INV Number | Supp INV No. | Supplier | Branch | Warehouse | Items | Due on | Total | Paid | Due | State | Created by
            'label' => __('purchase::field.inv_number'),
            'width' => '12rem',
            'render' => fn ($d) => view('purchase::components.doc-link', [
                'document' => $d,
                'route' => 'purchase.bill.show',
            ]),
        ],
        /*
         * ⭐ সরবরাহকারীর নিজের বিল নম্বর ("Supp INV No.") — মালিক, ৩০ সেপ্টেম্বর ২০২৬: *"Purchase Bills e Purchase
         * reference no er ekta colam koro"*। ⓘ ঘরটা আগে থেকেই ছিল (`supplier_bill_no`), খোঁজেও ধরা পড়ত, কিন্তু তালিকায় দেখা যেত না —
         * সরবরাহকারীর কাগজ হাতে নিয়ে মেলাতে প্রতিটা বিল খুলতে হত। ফাঁকা হলে "—"।
         */
        [
            'key' => 'supplier_bill_no',
            'label' => __('purchase::field.supp_inv_no'),
            'width' => '9rem',
            'render' => fn ($d) => filled($d->supplier_bill_no) ? $d->supplier_bill_no : '—',
        ],
        [
            'key' => 'supplier_id',
            'label' => __('purchase::field.supplier'),
            'render' => fn ($d) => $d->supplier?->name(),
        ],
        /*
         * ⭐ বাকি কলামগুলো — মালিক, ১ অক্টোবর ২০২৬: Branch | Warehouse | Items … Paid | Due … Created by।
         * ⓘ সবগুলোর তথ্য কন্ট্রোলার একসাথে আনে (eager-load, `withCount`, `withPaid`) — এখানে কোনো কোয়েরি নয়।
         * ⓘ "শাখা" কেবল হেডারে "সব শাখা" থাকলে ($showBranch) — এক শাখা বাছলে সব সারি একই শাখার।
         */
        ...(($showBranch ?? true) ? [[
            'key' => 'branch_id',
            'label' => __('purchase::field.branch'),
            'render' => fn ($d) => $d->branch?->name() ?? '—',
        ]] : []),
        [
            'key' => 'warehouse_id',
            'label' => __('purchase::field.warehouse'),
            'render' => fn ($d) => $d->warehouse?->name() ?? '—',
        ],
        [
            'key' => 'lines_count',
            'label' => __('purchase::field.items'),
            'numeric' => true,
            'width' => '5rem',
            'render' => fn ($d) => (string) $d->lines_count,
        ],
        [
            'key' => 'due_on',
            'label' => __('purchase::field.due_on'),
            'width' => '8rem',
            'render' => fn ($d) => \App\Core\Support\DateFormat::format($d->due_on),
        ],

        [
            'key' => 'total',
            'total' => 'money',
            'label' => __('purchase::field.total'),
            'numeric' => true,
            'width' => '10rem',
            'render' => fn ($d) => view('ui.amount-link', [
                'value' => $d->total,
                'href' => route('purchase.bill.show', $d),
            ]),
        ],
        [
            'key' => 'paid_total',
            'total' => 'money',
            'raw' => fn ($d) => $d->paidAmount(),
            'label' => __('purchase::field.bill_paid'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn ($d) => \App\Core\Support\Money::format($d->paidAmount()),
        ],
        [
            'key' => 'due',
            'total' => 'money',
            'raw' => fn ($d) => $d->dueAmount(),
            'label' => __('purchase::field.bill_due'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn ($d) => \App\Core\Support\Money::format($d->dueAmount()),
        ],
        [
            'key' => 'status',
            'label' => __('purchase::field.state'),
            'width' => '8rem',
            'render' => fn ($d) => view('purchase::components.status-badge', ['document' => $d]),
        ],
        [
            'key' => 'created_by',
            'label' => __('purchase::field.created_by'),
            'render' => fn ($d) => $d->creator?->name ?? '—',
        ],
    ];

    /*
     * ⭐ সারি বাছাই — একসাথে নিশ্চিত/অনুমোদনে, খসড়া বাতিল, অনুমোদন, ছাপা, Excel (মালিক, ১৯ নভেম্বর ২০২৬; [[PurchaseBulkController]])।
     * ⛔ কেবল তিন ABOS রূপে — SAP আর Dynamic-এ টিক-বাক্সের কলাম আর বার কিছুই নয় ([[BulkRun::showsHere()]])।
     * ⓘ রপ্তানির ফাইলে টিক-বাক্সের কলাম নয় (`?export=`) — ছাপা আর Excel কেবল কাগজের কলাম।
     */
    $bulkActions = \App\Core\Bulk\BulkRun::showsHere() && (auth()->user()?->can('purchase.bill.view') ?? false)
        ? \App\Modules\Purchase\Http\Controllers\PurchaseBulkController::actionsFor('bill', auth()->user())
        : [];
    // ⛔ কোনো কাজ খোলা নেই (চাবি নেই, রপ্তানিও নয়) — বারও নেই, টিক-বাক্সও নয় ([[BulkRun::barOpen()]])
    $bulk = \App\Core\Bulk\BulkRun::showsHere() && (auth()->user()?->can('purchase.bill.view') ?? false) && \App\Core\Bulk\BulkRun::barOpen($bulkActions);

    if ($bulk && ! request()->filled('export')) {
        array_unshift($columns, \App\Core\Bulk\BulkRun::pickColumn('purchase-bill-bulk', fn ($d) => (string) $d->document_no));
    }

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::dates(__('core.list_filter.date')),
        \App\Core\ListFilter\Facets::flag('cancelled', __('purchase::action.show_cancelled')),
    ]);
@endphp

<x-layouts.app :menu="$menu" :process-band="$processBand ?? []">
@php
    /* ⭐ দুই কাউন্টারের নিজের তালিকা — নাম আর "+ নতুন" কাউন্টার ধরে (মালিক, ১৬ ডিসেম্বর ২০২৬) */
    $channel = $channel ?? '';
    $listTitle = match ($channel) {
        'store_counter' => __('purchase::menu.store_direct'),
        'direct' => __('purchase::menu.direct_receipt'),
        default => __('purchase::menu.bills'),
    };
    $newHref = match ($channel) {
        'store_counter' => \Illuminate\Support\Facades\Route::has('pos.purchase') ? route('pos.purchase') : null,
        'direct' => route('purchase.direct.create'),
        default => null,
    };
    $newAllowed = match ($channel) {
        'store_counter' => auth()->user()?->can('pos.purchase') && auth()->user()?->can('purchase.bill.create'),
        'direct' => auth()->user()?->can('purchase.bill.create'),
        default => false,
    };
@endphp
    <x-slot:title>{{ $listTitle }}</x-slot:title>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            @if ($channel !== '')
                <input type="hidden" name="channel" value="{{ $channel }}">
            @endif
            <x-ui.toolbar :title="$listTitle" :count="__('purchase::message.bill_note')"
                :columns="$columns" :search-placeholder="__('purchase::message.bill_search')"
                          :sort="$sortOptions" :facets="$facetPanel">
        {{-- ⭐ "নতুন বিল" নেই — মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬: বিল জন্মায়
             মাল গ্রহণে আর সরাসরি ক্রয়ে, আপনা থেকে। এই পাতা কেবল তালিকা; বিল
             খুলে সম্পাদনা করা যায়। ⓘ আদেশের পাতার "এই আদেশের বিল করুন" থাকল —
             যে ডিপো মাল গ্রহণের পর্দা বন্ধ রাখে, তার একমাত্র পথ ওটাই। --}}
        {{-- ⭐ কাউন্টারের তালিকায় "+ নতুন" — আলাদা ট্যাবে কাউন্টার খোলে; তালিকায় N চাপলেও (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
        @if ($newHref && $newAllowed)
            <x-slot:actions>
                <x-ui.button tone="primary" icon="plus" :href="$newHref" target="_blank" data-list-new aria-keyshortcuts="N">
                    {{ __('purchase::action.new_entry') }}
                </x-ui.button>
            </x-slot:actions>
        @endif
            </x-ui.toolbar>
        </form>

        @if ($bulk)
            <x-ui.bulk-form id="purchase-bill-bulk"
                :actions="$bulkActions" />
        @endif

        <x-ui.table
            :grand="$grand ?? []"
            :row-menu="fn ($d) => view('purchase::bill.partials.row-menu', ['bill' => $d])"
            :empty="$q ? __('core.empty.no_results') : __('purchase::message.no_bills')"
            :rows="$bills"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns" />

        <x-ui.pager :rows="$bills" />
        {{-- তালিকার যোগফল — পর্দা কেবল **ঘোষণা করে**।

             ⓘ দেখানো হবে কি না সেটা রূপ ঠিক করে ([[Ui::listFoot]]), তাই
             এখানে কোনো রূপের নাম লেখা নেই। --}}
        {{-- ⭐ মোট · পরিশোধিত · বাকি — টেবিলের সর্বমোটের একই সংখ্যা, গোটা ছাঁকনির (মালিক, ৫ অক্টোবর ২০২৬) --}}
        <x-ui.list-totals :rows="$totals['rows']" :grand="$grand ?? []" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
