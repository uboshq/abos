{{--
    সরবরাহকারী তালিকা।

    গ্রাহকের তালিকার সাথে গঠন এক, দুইটা কলাম আলাদা: "বকেয়া"-র বদলে
    "প্রদেয়" (চিহ্ন উল্টো), আর ধরনটা এখন মাস্টার তালিকা থেকে আসা নাম —
    মুক্ত লেখা নয়।
--}}
@php
    $columns = [
        /*
         * ⭐ ক্রম · কোড · নাম · ধরন · ঠিকানা · মোবাইল · প্রদেয় · অবস্থা · কাজ
         * — মালিকের নিজের ছক, ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ তিনটা জিনিস যোগ হলো: ক্রম, ঠিকানা আর কাজের কলাম।
         * ⚠️ ক্রমটা গোটা তালিকার, পাতার নয় (`firstItem()` ধরে) — নাহলে
         * দ্বিতীয় পাতাতেও ১ থেকে শুরু হত।
         */
        [
            'key' => 'sl',
            'label' => __('core.table.serial'),
            'numeric' => true,
            'width' => '4rem',
            'render' => fn ($s, $i) => (string) (($suppliers->firstItem() ?? 1) + $i),
        ],
        [
            'key' => 'code',
            'label' => __('supplier::field.code'),
            'width' => '13rem',
            'render' => fn ($s) => view('supplier::partials.code-link', ['supplier' => $s]),
        ],
        [
            'key' => 'name_en',
            'label' => __('supplier::field.name'),
            'width' => '20rem',
            'render' => fn ($s) => $s->name(),
        ],
        [
            'key' => 'party_type_id',
            'label' => __('supplier::field.party_type'),
            'render' => fn ($s) => $s->partyType?->name(),
        ],
        /*
         * ⓘ ঠিকানা — দুইজন একই নামের সরবরাহকারীকে আলাদা করার সবচেয়ে
         * সহজ উপায়। ⚠️ লম্বা ঠিকানা সারিটা ভেঙে দেয়, তাই প্রস্থ বাঁধা।
         */
        [
            'key' => 'address_en',
            'label' => __('supplier::field.address'),
            'width' => '16rem',
            'render' => fn ($s) => $s->address() ?: '—',
        ],
        ['key' => 'phone', 'label' => __('supplier::field.phone'), 'width' => '9rem'],
        [
            'key' => 'payable',
            'total' => 'money',
            'raw' => fn ($s) => $s->payable_in_view ?? $s->payable(),
            'label' => __('supplier::field.payable'),
            'numeric' => true,
            'width' => '10rem',
            // অঙ্কটাই লিংক — নিয়ম ১। ব্যবহারকারী কোডে ক্লিক করেন
            // না, তিনি সংখ্যাটা দেখে জানতে চান এটা কোথা থেকে এল।
            'render' => fn ($s) => view('ui.amount-link', [
                // ⭐ হেডারে বাছা শাখায় ([[Supplier::scopeWithPayableInView()]])
                'value' => bcadd((string) ($s->payable_in_view ?? $s->payable()), '0', 4),
                'href' => route('supplier.show', $s).'#transactions',
            ]),
        ],
        [
            /* ⭐ বিল-না-আসা মাল — দেনা থেকে আলাদা (ক্রয় ⚠️১২, মালিক, ১০ অক্টোবর ২০২৬; [[Supplier::goodsNotBilled()]]) */
            'key' => 'goods_not_billed',
            'total' => 'money',
            'raw' => fn ($s) => $s->grni_in_view ?? $s->goodsNotBilled(),
            'label' => __('supplier::field.goods_not_billed'),
            'numeric' => true,
            'width' => '10rem',
            'render' => fn ($s) => \App\Core\Support\Money::format((string) ($s->grni_in_view ?? $s->goodsNotBilled())),
        ],
        /*
         * ⭐ বাকির দেয়াল — সীমা · সীমায় গোনা বাকি · অবশিষ্ট (মালিক, ১৮ নভেম্বর ২০২৬; [[SupplierCreditWall]])।
         * ⓘ সীমা নেই = "—" (দেয়াল নেই); অবশিষ্ট শূন্য হলে লাল, ৯০% ভরলে হলুদ। বাকির অঙ্ক গোটা কোম্পানির — দেয়াল যা দেখে।
         * ⓘ যোগফল নেই: সীমা আর অবশিষ্ট প্রতিটা একটা দেয়াল — দেয়ালের যোগ অর্থহীন।
         */
        [
            'key' => 'credit_limit',
            'label' => __('supplier::credit_request.limit'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn ($s) => \App\Modules\Supplier\Services\SupplierCreditWall::hasLimit($s)
                ? \App\Core\Support\Money::format((string) $s->credit_limit) : '—',
        ],
        [
            'key' => 'credit_used',
            'label' => __('supplier::credit_request.used'),
            'numeric' => true,
            'width' => '10rem',
            'render' => fn ($s) => \App\Modules\Supplier\Services\SupplierCreditWall::hasLimit($s)
                ? view('ui.amount-link', [
                    'value' => bcadd((string) ($s->credit_used ?? '0'), '0', 4),
                    'href' => route('supplier.show', $s).'#transactions',
                ]) : '—',
        ],
        [
            'key' => 'credit_room',
            'label' => __('supplier::credit_request.room'),
            'numeric' => true,
            'width' => '9rem',
            'render' => fn ($s) => view('supplier::partials.credit-room', ['supplier' => $s]),
        ],
        [
            'key' => 'is_active',
            'label' => __('supplier::field.state'),
            'width' => '7rem',
            'render' => fn ($s) => view('supplier::partials.state-badge', ['supplier' => $s]),
        ],

        /*
         * ⓘ কাজের কলামটা মালিকের ছকের শেষ ঘর, আর এতদিন ছিলই না।
         * ⛔ "মুছুন" নেই — কারণ [[supplier::partials.row-actions]]-এ।
         */
        [
            'key' => 'actions',
            'label' => __('core.table.action_menu'),
            'width' => '6rem',
            'render' => fn ($s) => view('supplier::partials.row-actions', ['supplier' => $s]),
        ],
    ];

    /*
     * ⭐ একসাথে কাজের বার, ধাপ ২ — মালিক, ১৯ নভেম্বর ২০২৬ (নমুনা Q2W6mM3S v3; [[BulkRun]], [[x-ui.bulk-form]])।
     * ⓘ সরবরাহকারী মাস্টার, খসড়া নয় — পাঠানো/বাতিল/অনুমোদন নেই (বাকির সীমা আর ব্যাংক বদলের সই আলাদা কাগজ, নিজের পাতায়);
     *   কেবল "ছাপুন · Excel", বাছা সারি, এই তালিকার নিজের প্রশ্নে (শাখার দেয়াল অটুট — [[ListExport::picked()]])।
     *   রপ্তানির চাবি না থাকলে ঘরও নেই — নইলে বারহীন টিক-বাক্স বসত আর ধাপ ১-এর পাতার বারটাও সরে যেত।
     * ⛔ কেবল তিন ABOS রূপে; রপ্তানির আঁকায় টিক-বাক্সের কলাম নয় (ফাইলে খালি "বাছুন" কলাম হত)।
     */
    $bulk = \App\Core\Bulk\BulkRun::showsHere()
        && (auth()->user()?->can('system_admin.list.export') ?? false)
        && ! request()->filled('export');

    if ($bulk) {
        array_unshift($columns, \App\Core\Bulk\BulkRun::pickColumn('supplier-bulk', fn ($s) => trim($s->code.' '.$s->name_en)));
    }

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের দুই ঘর, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('status', __('supplier::field.state'), ['inactive' => __('supplier::dashboard.inactive')]),
        \App\Core\ListFilter\Facets::flag('inactive', __('supplier::action.show_inactive')),
        \App\Core\ListFilter\Facets::dates(__('supplier::field.created_on'), 'created_from', 'created_to', bar: false, key: 'created'),
        \App\Core\ListFilter\Facets::pick('credit', __('supplier::credit_request.filter'),
            collect(['over_or_near', 'over', 'near'])->mapWithKeys(fn ($v) => [$v => __('supplier::credit_request.filter_'.$v)])->all(),
            __('supplier::credit_request.filter_all')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    {{-- ⓘ দুইটা তালিকা একই পর্দা ব্যবহার করে, তাই শিরোনাম ও বোতামের
         লেখা কন্ট্রোলার থেকে আসে। ⚠️ স্থির লেখা রাখলে সেবাদাতার
         তালিকাতেও "সরবরাহকারী" লেখা থাকত, আর কেউ বুঝত না তিনি কোথায়। --}}
    <x-slot:title>{{ $heading }}</x-slot:title>

    <x-ui.saved />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="$heading" :count="trans_choice('supplier::message.count', $suppliers->total(), ['count' => $suppliers->total()])"
                :columns="$columns"
                :search-placeholder="__('supplier::message.search_placeholder')"
                :sort="$sortOptions"
                :facets="$facetPanel"
                view>
        <x-slot:actions>
            @can('create', \App\Modules\Supplier\Models\Supplier::class)
                    {{-- ⭐ মালিকের নির্দেশ, ১৬ সেপ্টেম্বর ২০২৬: *"সেবাদাতা
                         তালিকা create-এ নতুন সেবাদাতা হবে"*।

                         ⓘ `?kind=service` — কাগজটা একই, কেবল পর্দার লেখা
                         বদলায়। ⚠️ আলাদা রুট বানালে একই ফর্মের দুইটা পথ
                         হত, আর একদিন একটায় ঘর যোগ হত অন্যটায় নয়। --}}
                    {{-- ⭐ Excel থেকে তোলা, পাশে নমুনা (MRG, ২১ ডিসেম্বর ২০২৬) — ধরনটা আগে থেকে বাছা --}}
                    @can('system_admin.import.manage')
                        <x-ui.button tone="secondary" :href="route('system_admin.import.template', ['kind' => 'supplier'])" data-supplier-template>
                            ↓ {{ __('core.import.template') }}
                        </x-ui.button>
                        <x-ui.button tone="secondary" :href="route('system_admin.import.index', ['kind' => 'supplier'])" data-supplier-import>
                            {{ __('core.import.from_excel') }}
                        </x-ui.button>
                    @endcan
                    <x-ui.button tone="primary" icon="plus"
                                 :href="route('supplier.create', $isServices ? ['kind' => 'service'] : [])">
                        {{ $isServices ? __('supplier::action.new_service') : \App\Modules\Supplier\Support\SupplierRows::word('new') }}
                    </x-ui.button>
                @endcan
        </x-slot:actions>
            </x-ui.toolbar>
        </form>

        {{--
            নামের কলামে স্পষ্ট প্রস্থ দেওয়া। না দিলে বাকি কলামগুলোর
            নির্দিষ্ট প্রস্থের পর যা অবশিষ্ট থাকে তাতেই নামটা চাপা পড়ে,
            আর লম্বা বাংলা নাম তিন লাইনে ভেঙে যায় — অথচ পাতায় জায়গা
            পড়ে থাকে।

            নিচের তালিকাটার ভেতরে ডাবল কোট লেখা যাবে না, মন্তব্যেও নয়:
            পুরোটা একটা HTML অ্যাট্রিবিউটের ভেতরে বসে, তাই একটা কোট
            পড়লেই অ্যাট্রিবিউট ওখানে শেষ হয়ে যায় আর বাকি অংশ কাঁচা
            লেখা হিসেবে পাতায় ছাপা হয়। তাই ব্যাখ্যাটা এখানে, বাইরে।
        --}}
        {{-- ⓘ চোখ একটাই — কাজের কলামে, মালিকের ২১ সেপ্টেম্বরের ছকে (দেখা আর সম্পাদনা); টেবিলের :view-url নেই, নইলে একই সারিতে
             চোখ দুবার (মালিক, ২৪ অক্টোবর ২০২৬)। টাকার তালিকার পাহারা কাজের কলামের চোখকেই "দেখুন" ধরে ([[EveryMoneyListShowsAGrandTotalTest]]) --}}
        @if ($bulk)
            <x-ui.bulk-form id="supplier-bulk" />
        @endif

        <x-ui.table
            :grand="$grand ?? []"
            :empty="$q ? __('core.empty.no_results') : __('supplier::message.none_yet')"
            :rows="$suppliers"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$suppliers" />
        <x-ui.list-totals :rows="$suppliers" :grand="$grand ?? []" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
