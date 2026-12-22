{{--
    ডকুমেন্ট সেন্টার — আর একই পর্দায় "আমার ডকুমেন্ট" ও "সাম্প্রতিক" (§৪; ৮ অক্টোবর ২০২৬)।

    ⓘ তিনটা তালিকা একই ছাঁচ, একই কলাম — কেবল কোন সারিগুলো আসে তা আলাদা
    ([[DocumentFinder]])। ⚠️ আলাদা পর্দা বানালে একদিন একটায় কলাম যোগ হত, অন্যটায় নয়।

    ⓘ সেন্টারে মাথায় মালিকের ন'টা ফোল্ডার ট্যাব হয়ে বসে, প্রতিটার পাশে গোনা — একই দেয়াল আর
    গোপনীয়তার ভিতরে। কলাম: ক্রম · নম্বর · নাম · ধরন · ফোল্ডার · মালিক · ভার্সন · গোপনীয়তা ·
    অবস্থা · মেয়াদ · বদল (পরিকল্পনা §৪: Name, Type, Owner, Version, Status)।
--}}
@php
    $choices = app(\App\Modules\Documents\Services\DocumentChoices::class);
    use App\Modules\Documents\Models\Document;
    use App\Modules\Documents\Services\DocumentFinder;

    $columns = [
        [
            'key' => 'sl',
            'label' => __('core.table.serial'),
            'numeric' => true,
            'width' => '4rem',
            'render' => fn ($d, $i) => (string) (($documents->firstItem() ?? 1) + $i),
        ],
        [
            'key' => 'document_no',
            'label' => __('documents::field.document_no'),
            'width' => '16rem',
            // ⭐ নম্বরের পাশে পক্ষ — জোড়া গ্রাহক/সরবরাহকারী/কর্মী (মালিক, ১৯ অক্টোবর ২০২৬; [[DocumentParties]], পাতার একবারে)
            'render' => fn ($d) => view('documents::partials.number-party', ['no' => $d->document_no, 'party' => ($parties ?? [])[$d->id] ?? null]),
        ],
        [
            'key' => 'name',
            'label' => __('documents::field.name'),
            'width' => '22rem',
            'render' => fn ($d) => $d->name,
        ],
        [
            'key' => 'doc_type',
            'label' => __('documents::field.doc_type'),
            'width' => '8rem',
            'render' => fn ($d) => $choices->typeName($d->doc_type),
        ],
        [
            'key' => 'folder',
            'label' => __('documents::field.folder'),
            'width' => '9rem',
            'render' => fn ($d) => $choices->folderName($d->folder),
        ],
        [
            'key' => 'owner_id',
            'label' => __('documents::field.owner'),
            'width' => '10rem',
            'render' => fn ($d) => $d->owner?->name ?? '—',
        ],
        [
            'key' => 'version',
            'label' => __('documents::field.version'),
            'width' => '5rem',
            'render' => fn ($d) => $d->currentVersion ? 'v'.$d->currentVersion->label() : '—',
        ],
        [
            'key' => 'confidentiality',
            'label' => __('documents::field.confidentiality'),
            'width' => '8rem',
            'render' => fn ($d) => view('documents::partials.level-badge', ['level' => $d->confidentiality]),
        ],
        [
            'key' => 'status',
            'label' => __('documents::field.status'),
            'width' => '7rem',
            'render' => fn ($d) => view('documents::partials.status-badge', ['status' => $d->status]),
        ],
        [
            'key' => 'expiry_date',
            'label' => __('documents::field.expiry_date'),
            'width' => '9rem',
            'render' => fn ($d) => view('documents::partials.expiry', ['document' => $d]),
        ],
        [
            'key' => 'updated_at',
            'label' => __('documents::field.updated_at'),
            'width' => '8rem',
            'render' => fn ($d) => \App\Core\Support\DateFormat::format($d->updated_at),
        ],
    ];

    /*
     * ⭐ ★ প্রিয় — প্রতিটা তালিকার প্রথম ঘর (বিন ছাড়া; মোছা কাগজে তারকা নয়), আর প্রিয়-তালিকায় শেষে "প্রিয় করেছি" (নমুনা, মালিক "ok",
     *    ১ ডিসেম্বর ২০২৬)। ⓘ কোনগুলো প্রিয় তা পাতার একবারে ([[DocumentFavourites::of()]]), সারি ধরে আলাদা প্রশ্ন নয়।
     */
    if ($view !== DocumentFinder::BIN) {
        array_unshift($columns, [
            'key' => 'favourite',
            'label' => __('documents::field.favourite'),
            'width' => '3rem',
            'render' => fn ($d) => view('documents::partials.star', ['document' => $d, 'on' => array_key_exists($d->id, $favourites ?? [])]),
        ]);
    }

    if ($view === DocumentFinder::FAVOURITE) {
        $columns[] = [
            'key' => 'starred_at',
            'label' => __('documents::field.starred_at'),
            'width' => '8rem',
            'render' => fn ($d) => \App\Core\Support\DateFormat::format(($favourites ?? [])[$d->id] ?? null),
        ];
    }

    /*
     * ⭐ রিসাইকেল বিন (§১৯) — কে মুছলেন, কবে, আর দুই কাজ: ফেরানো আর চিরতরে মোছা।
     * ⓘ বিনের কাগজ খোলা যায় না (বিস্তারিত পাতা মোছা কাগজ চেনে না), তাই সারিতে দেখার লিংক নেই।
     */
    if ($view === DocumentFinder::BIN) {
        $columns = array_values(array_filter($columns, fn ($c) => ! in_array($c['key'], ['expiry_date', 'updated_at', 'status'], true)));
        $columns[] = [
            'key' => 'deleted_by',
            'label' => __('documents::field.deleted_by'),
            'width' => '9rem',
            'render' => fn ($d) => $d->deleter?->name ?? '—',
        ];
        $columns[] = [
            'key' => 'deleted_at',
            'label' => __('documents::field.deleted_at'),
            'width' => '9rem',
            'render' => fn ($d) => \App\Core\Support\DateFormat::formatWithTime($d->deleted_at),
        ];
        $columns[] = [
            'key' => 'bin_actions',
            'label' => __('core.table.actions'),
            'width' => '14rem',
            'render' => fn ($d) => view('documents::partials.bin-actions', ['document' => $d]),
        ];
    }

    /*
     * ⭐ দেখা — সেন্টার, আমার, শেয়ার করা, সাম্প্রতিক, প্রিয়, আর্কাইভ, রিসাইকেল বিন: একই তালিকা, ভিন্ন ভাগ (মেনু ছাঁটাই, নিয়ম ক —
     *   মালিক, ২২ ডিসেম্বর ২০২৬)। ছয়টা মেনু-সারি এখানে উঠে এল; প্রতিটা নিজের পুরনো ঠিকানাতেই খোলে, চাবি মেনুর মতোই `documents.view`।
     */
    $viewTabs = [];

    if (in_array($view, [DocumentFinder::CENTER, DocumentFinder::MINE, DocumentFinder::SHARED, DocumentFinder::RECENT,
        DocumentFinder::FAVOURITE, DocumentFinder::ARCHIVE, DocumentFinder::BIN], true) && auth()->user()?->can('documents.view')) {
        foreach ([
            DocumentFinder::CENTER => ['documents.index', 'documents::menu.center'],
            DocumentFinder::MINE => ['documents.mine', 'documents::menu.mine'],
            DocumentFinder::SHARED => ['documents.shared', 'documents::menu.shared'],
            DocumentFinder::RECENT => ['documents.recent', 'documents::menu.recent'],
            DocumentFinder::FAVOURITE => ['documents.favourite', 'documents::menu.favourite'],
            DocumentFinder::ARCHIVE => ['documents.archived', 'documents::menu.archive'],
            DocumentFinder::BIN => ['documents.bin', 'documents::menu.recycle'],
        ] as $key => [$route, $label]) {
            $viewTabs[] = ['key' => 'view-'.$key, 'label' => __($label), 'url' => route($route), 'active' => $view === $key];
        }
    }

    /* ⓘ ফোল্ডারের ট্যাব — কেবল সেন্টারে; "সব" প্রথমে, তারপর মালিকের ক্রমে */
    $tabs = [];

    if ($view === DocumentFinder::CENTER) {
        $tabs[] = [
            'key' => 'all',
            'label' => __('documents::message.all_folders'),
            'url' => request()->fullUrlWithQuery(['folder' => null, 'page' => null]),
            'count' => array_sum($folderCounts),
            'active' => blank($filters['folder']),
        ];

        foreach ($folders as $key => $label) {
            $tabs[] = [
                'key' => $key,
                'label' => $label,
                'url' => request()->fullUrlWithQuery(['folder' => $key, 'page' => null]),
                'count' => $folderCounts[$key] ?? 0,
                'active' => $filters['folder'] === $key,
            ];
        }
    }

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $search = $view === DocumentFinder::SEARCH;
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('doc_type', __('documents::field.doc_type'), $types, '—'),
        \App\Core\ListFilter\Facets::pick('department_id', __('documents::field.department'), $departments, '—'),
        \App\Core\ListFilter\Facets::pick('confidentiality', __('documents::field.confidentiality'), $levels, '—'),
        \App\Core\ListFilter\Facets::pick('expiry', __('documents::field.expiry_date'), collect(\App\Modules\Documents\Support\DocumentCatalog::EXPIRY_WINDOWS)
            ->mapWithKeys(fn ($w) => [$w => __('documents::catalog.expiry.'.$w)])->all(), '—'),
        $search ? \App\Core\ListFilter\Facets::pick('status', __('documents::field.status'), $statuses, '—') : null,
        $search ? \App\Core\ListFilter\Facets::pick('branch_id', __('documents::field.branch'), $branches, '—') : null,
        $search ? \App\Core\ListFilter\Facets::pick('owner_id', __('documents::field.owner'), $owners, '—') : null,
        $search ? \App\Core\ListFilter\Facets::dates(__('core.list_filter.date'), 'date_from', 'date_to', key: 'doc_date') : null,
        $search ? \App\Core\ListFilter\Facets::number('version', __('documents::field.major_version'), 1) : null,
        $search ? \App\Core\ListFilter\Facets::text('tag', __('documents::field.tag')) : null,
        $search ? \App\Core\ListFilter\Facets::text('content', __('documents::field.content'), __('documents::message.content_hint')) : null,
        in_array($view, [DocumentFinder::CENTER, DocumentFinder::MINE], true)
            ? \App\Core\ListFilter\Facets::flag('archived', __('documents::action.show_archived'))
            : null,
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $heading }}</x-slot:title>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.list-tabs :tabs="$viewTabs" :label="__('documents::field.view_as')" data-document-views />
    <x-ui.list-tabs :tabs="$tabs" :label="__('documents::field.folder')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            {{-- ⓘ বাছা ফোল্ডার ট্যাবের, ছাঁকনির নয় — ফর্ম জমা দিলেও ট্যাবটা থাকে --}}
            @if (filled($filters['folder']))
                <input type="hidden" name="folder" value="{{ $filters['folder'] }}">
            @endif

            <x-ui.toolbar :title="$heading"
                :count="trans_choice('documents::message.count', $documents->total(), ['count' => $documents->total()])"
                :columns="$columns"
                :search-placeholder="__('documents::message.search_placeholder')"
                :sort="$sortOptions"
                :quiet="['folder']" :facets="$facetPanel">
                <x-slot:actions>
                    @can('create', Document::class)
                        <x-ui.button tone="primary" icon="plus"
                                     :href="route('documents.create', filled($filters['folder']) ? ['folder' => $filters['folder']] : [])">
                            {{ __('documents::action.upload') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table
            :view-url="$view === DocumentFinder::BIN ? null : fn ($d) => route('documents.show', $d)"
            :empty="filled($filters['q']) ? __('core.empty.no_results') : __($view === DocumentFinder::FAVOURITE ? 'documents::message.favourite_none' : 'documents::message.none_yet')"
            :rows="$documents"
            :compact="\App\Core\Support\Ui::compact()"
            :columns="$columns" />

        <x-ui.pager :rows="$documents" />
        <x-ui.list-totals :rows="$documents" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
