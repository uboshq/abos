{{--
    ⭐ কোড মেলানো — নমুনা v6-এর পর্দা ২৫ (মালিক, ৭ ডিসেম্বর ২০২৬: অন্য কোম্পানির সফটওয়্যার থেকে সংযোগ)।
    ⓘ একটা চাবি বাছা (= একটা বাইরের সফটওয়্যার)। ট্যাব: ডিস্ট্রিবিউটর · SR · দোকান · পণ্য · অপেক্ষার এন্ট্রি।
    ⓘ চার টালি: মেলানো · প্রস্তাব · হাতে বাছুন · অপেক্ষার এন্ট্রি — রং কেবল সংখ্যায় আর ছোট বিন্দুতে (পাশের রঙিন দাগ নিষেধ, ২ ডিসেম্বর)।
    ⛔ প্রস্তাব নিজে কিছু নিশ্চিত করে না — "নিশ্চিত করুন" চাপলে তবে; নিশ্চিত হলেই অপেক্ষার এন্ট্রিগুলো আবার দেখা হয়।
    ⓘ পুরো বার (খোঁজা, ক্রম, কলাম, নামানো) আর নিচে সারির পট্টি — প্রতিটা তালিকার মতো (মালিক, ২৪ নভেম্বর ও ৫ অক্টোবর ২০২৬)।
--}}
@php
    // ⓘ রঙের পুরো নাম লেখা — জোড়া লাগানো নাম (রঙের নামের মাঝে $tone বসানো) Tailwind খুঁজে পায় না, তাই ব্যাজ রংহীন আঁকা হতো
    $badge = [
        'success' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'info' => 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)',
        'warning' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'danger' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
        'draft' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $tileInk = [
        'success' => ['text-(--color-badge-success-ink)', 'bg-(--color-badge-success-ink)'],
        'info' => ['text-(--color-badge-info-ink)', 'bg-(--color-badge-info-ink)'],
        'warning' => ['text-(--color-badge-warning-ink)', 'bg-(--color-badge-warning-ink)'],
        'danger' => ['text-(--color-badge-danger-ink)', 'bg-(--color-badge-danger-ink)'],
    ];
    // ⓘ পাতার শিরোনাম এখানেই h1 — নিচের তালিকার টুলবার তাই h2 ([[PageHeading]])
    $headingTag = \App\Core\Support\PageHeading::tag();
    use Illuminate\Support\HtmlString;

    $tabUrl = fn (string $t) => route('sales_intel.connect.codes', ['key' => $key?->id, 'tab' => $t]);
    $count = fn (string $kind, string $what) => (int) ($counts->get($kind)?->getAttribute($what) ?? 0);
    $tabs = [];
    foreach (\App\Modules\SalesIntel\Http\Controllers\Connect\CodeMapController::TABS as $t) {
        $tabs[] = $t === 'waiting'
            ? ['key' => $t, 'label' => __('sales_intel::connect.codes.tab.waiting'), 'url' => $tabUrl($t), 'count' => $waitingCount, 'active' => $tab === $t]
            : ['key' => $t, 'label' => __('sales_intel::connect.codes.tab.'.$t).' · '.$count($t, 'mapped').'/'.$count($t, 'total'), 'url' => $tabUrl($t), 'active' => $tab === $t];
    }
    $kindTotal = $tab === 'waiting' ? 0 : $count($tab, 'total');
    $kindMapped = $tab === 'waiting' ? 0 : $count($tab, 'mapped');
    $kindSuggested = $tab === 'waiting' ? 0 : $count($tab, 'suggested');
    $tiles = [
        ['n' => $kindMapped, 'text' => __('sales_intel::connect.codes.tile_mapped'), 'tone' => 'success'],
        ['n' => $kindSuggested, 'text' => __('sales_intel::connect.codes.tile_suggested'), 'tone' => 'info'],
        ['n' => max(0, $kindTotal - $kindMapped - $kindSuggested), 'text' => __('sales_intel::connect.codes.tile_manual'), 'tone' => 'warning'],
        ['n' => $waitingCount, 'text' => __('sales_intel::connect.codes.tile_waiting'), 'tone' => 'danger'],
    ];

    $codeColumns = [
        ['key' => 'code', 'label' => __('sales_intel::connect.codes.their_code'), 'width' => '9rem',
         'render' => fn ($r) => new HtmlString('<span class="font-mono" translate="no">'.e($r->their_code).'</span>')],
        ['key' => 'name', 'label' => __('sales_intel::connect.codes.their_name'), 'render' => fn ($r) => $r->hint_name ?: '—'],
        ['key' => 'phone', 'label' => __('sales_intel::connect.codes.their_phone'), 'width' => '11rem',
         'render' => fn ($r) => new HtmlString('<span class="tabular-nums" translate="no">'.e($r->hint_phone ?: ($r->hint_barcode ?: '—')).'</span>')],
        ['key' => 'ours', 'label' => __('sales_intel::connect.codes.ours'), 'width' => '24rem',
         'render' => fn ($r) => view('sales_intel::connect.codes.pick', ['row' => $r, 'choices' => $choices, 'key' => $key])],
        ['key' => 'how', 'label' => __('sales_intel::connect.codes.how'), 'width' => '9rem',
         'render' => fn ($r) => $r->isMapped()
            ? ($r->suggested_by !== null && (int) $r->suggested_id === (int) $r->our_id ? __('sales_intel::connect.codes.by.'.$r->suggested_by) : __('sales_intel::connect.codes.by_hand'))
            : ($r->suggested_by !== null ? __('sales_intel::connect.codes.by.'.$r->suggested_by) : __('sales_intel::connect.codes.none_suggested'))],
        ['key' => 'state', 'label' => __('sales_intel::field.status'), 'width' => '8rem',
         'render' => function ($r) use ($badge) {
            [$state, $tone] = $r->isMapped() ? ['mapped', 'success'] : ($r->suggested_id !== null ? ['suggested', 'info'] : ['manual', 'warning']);

            return new HtmlString('<span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold '.$badge[$tone].'">'
                .e(__('sales_intel::connect.codes.state.'.$state)).'</span>');
         }],
    ];

    $waitColumns = [
        ['key' => 'received', 'label' => __('sales_intel::connect.codes.w_received'), 'width' => '10rem',
         'render' => fn ($w) => new HtmlString('<span class="tabular-nums">'.e($w->created_at->format('d-m-Y H:i')).'</span>')],
        ['key' => 'date', 'label' => __('sales_intel::connect.codes.w_date'), 'width' => '8rem',
         'render' => fn ($w) => new HtmlString('<span class="tabular-nums">'.e($w->entry_date->format('d-m-Y')).'</span>')],
        ['key' => 'kind', 'label' => __('sales_intel::connect.codes.w_kind'), 'width' => '8rem', 'render' => fn ($w) => __('sales_intel::message.entry_kind.'.$w->kind)],
        ['key' => 'missing', 'label' => __('sales_intel::connect.codes.w_missing'),
         'render' => fn ($w) => $w->status === 'waiting'
            ? collect((array) $w->missing)->map(fn ($m) => __('sales_intel::connect.codes.tab.'.$m['kind']).' '.$m['code'])->implode(' · ')
            : ($w->drop_reason ?: '—')],
        ['key' => 'state', 'label' => __('sales_intel::connect.codes.w_status'), 'width' => '8rem',
         'render' => function ($w) use ($badge) {
            $tone = ['waiting' => 'warning', 'landed' => 'success', 'dropped' => 'draft'][$w->status] ?? 'draft';

            return new HtmlString('<span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold '.$badge[$tone].'">'
                .e(__('sales_intel::connect.codes.w_state.'.$w->status)).'</span>');
         }],
        ['key' => 'act', 'label' => __('core.table.actions'), 'width' => '16rem',
         'render' => fn ($w) => view('sales_intel::connect.codes.waiting-action', ['w' => $w])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::connect.codes.title') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <{{ $headingTag }} data-page-title class="flex items-center gap-2 text-xl font-bold">
            {{ __('sales_intel::connect.codes.title') }}
            <x-ui.page-info :text="__('sales_intel::connect.codes.info')" />
        </{{ $headingTag }}>

        @if ($keys->isNotEmpty())
            <form method="GET" action="{{ route('sales_intel.connect.codes') }}" class="ms-auto flex items-end gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="text-sm">
                    <span class="mb-1 block text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.codes.software') }}</span>
                    h-(--spacing-field-compact) min-w-64 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm text-(--color-ink)">
                        @foreach ($keys as $k)
                            <option value="{{ $k->id }}" @selected($key && $k->id === $key->id)>{{ $k->name }} · ••••{{ $k->last_four }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::connect.codes.pick_key') }}</x-ui.button>
            </form>
        @endif
    </div>

    @if ($key === null)
        <x-ui.empty-state :message="__('sales_intel::connect.codes.no_keys')">
            <x-ui.button tone="primary" :href="route('sales_intel.connect.keys')">{{ __('sales_intel::menu.api') }}</x-ui.button>
        </x-ui.empty-state>
    @else
        <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::connect.codes.title')" />

        <div class="my-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($tiles as $t)
                <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                    <b class="flex items-center gap-2 text-2xl tabular-nums {{ $tileInk[$t['tone']][0] }}">
                        <span aria-hidden="true" class="size-2.5 rounded-full {{ $tileInk[$t['tone']][1] }}"></span>{{ $t['n'] }}
                    </b>
                    <p class="mt-0.5 text-sm text-(--color-ink-muted)">{{ $t['text'] }}</p>
                </div>
            @endforeach
        </div>

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <input type="hidden" name="key" value="{{ $key->id }}">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <x-ui.toolbar :title="__('sales_intel::connect.codes.tab.'.$tab)" :filter="false"
                    :columns="$tab === 'waiting' ? $waitColumns : $codeColumns"
                    :search-placeholder="__($tab === 'waiting' ? 'sales_intel::connect.codes.w_search' : 'sales_intel::connect.codes.search')"
                    :sort="\App\Core\ListFilter\ListSort::labels($tab === 'waiting' ? ['newest', 'oldest'] : ['code', 'newest'])" />
            </form>
            @if ($tab === 'waiting')
                <x-ui.table :compact="\App\Core\Support\Ui::compact()" :empty="$q ? __('core.empty.no_results') : __('sales_intel::connect.codes.w_empty')"
                    :rows="$waitingRows" :columns="$waitColumns" />
                <x-ui.pager :rows="$waitingRows" />
                <x-ui.list-totals :rows="$waitingRows" />
            @else
                {{-- ⭐ Excel-এ মেলানো (পর্দা ২৫ "⤓ Excel-এ মেলান") — নামান, our_code ভরুন, তুলুন; একটা ভুল সারিতে কিছুই বসে না --}}
                <form method="POST" action="{{ route('sales_intel.connect.codes.sheet.upload', $key) }}" enctype="multipart/form-data"
                    class="flex flex-wrap items-end gap-2 border-b border-(--color-border) p-3">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $tab }}">
                    <x-ui.button tone="secondary" :href="route('sales_intel.connect.codes.sheet', ['key' => $key->id, 'kind' => $tab])">
                        <x-ui.licon name="arrow-down-to-line" :size="16" aria-hidden="true" /> {{ __('sales_intel::connect.codes.sheet.download') }}
                    </x-ui.button>
                    {{-- ⓘ ফাইল বাছার ঘর বাংলায় — নিজস্ব x-ui.file-input (ব্রাউজারের ইংরেজি "Choose file" নয়) --}}
                    <div class="flex min-w-0 flex-col gap-1 text-sm">
                        <label for="codes-sheet-file">{{ __('sales_intel::connect.codes.sheet.file') }}</label>
                        <x-ui.file-input id="codes-sheet-file" name="file" accept=".csv,text/csv" required />
                    </div>
                    <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::connect.codes.sheet.upload') }}</x-ui.button>
                    <p class="w-full text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.codes.sheet.help') }}</p>
                    @error('file')
                        <p role="alert" class="w-full text-sm text-(--color-badge-danger-ink)">{{ implode(' · ', $errors->get('file')) }}</p>
                    @enderror
                </form>
                @if ($kindSuggested > 0)
                    <form method="POST" action="{{ route('sales_intel.connect.codes.accept', $key) }}" class="flex justify-end border-b border-(--color-border) p-3"
                        data-confirm="{{ __('sales_intel::connect.codes.accept_all_confirm', ['n' => $kindSuggested]) }}">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $tab }}">
                        <x-ui.button type="submit" tone="primary">{{ __('sales_intel::connect.codes.accept_all', ['n' => $kindSuggested]) }}</x-ui.button>
                    </form>
                @endif
                <x-ui.table :compact="\App\Core\Support\Ui::compact()" :empty="$q ? __('core.empty.no_results') : __('sales_intel::connect.codes.empty')"
                    :rows="$rows" :columns="$codeColumns" />
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" />
            @endif
        </div>
    @endif
</x-layouts.app>
