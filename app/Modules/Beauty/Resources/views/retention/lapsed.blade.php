{{-- ⭐ বিউটি B4 — হারিয়ে যাওয়া গ্রাহক ৬০/৯০/১২০ দিন আর এক ক্লিকে ডাকা ([[RetentionController::lapsed()]]); সম্মতি ছাড়া কাউকে নয়.
     ⓘ ABOS তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬): ডানে ছাঁকনি, টুলবার, ⋮ মেনু, পাতা, যোগফল। --}}
@php
    $canOffer = (bool) auth()->user()?->can('beauty.offer.manage');
    $columns = array_values(array_filter([
        $canOffer ? ['key' => 'pick', 'label' => __('beauty::retention.offer.pick'), 'width' => '4rem',
            'render' => fn ($c) => new \Illuminate\Support\HtmlString('<input type="checkbox" name="pick[]" value="'.e($c->public_id).'" form="winback-form" class="size-4" aria-label="'.e(__('beauty::retention.offer.pick').' '.$c->name()).'">')] : null,
        ['key' => 'sl', 'label' => __('core.table.serial'), 'width' => '4rem', 'numeric' => true, 'render' => fn ($c, $i) => $rows->firstItem() + $i],
        ['key' => 'name', 'label' => __('beauty::guest.name'), 'width' => '16rem',
            'render' => fn ($c) => new \Illuminate\Support\HtmlString('<a href="'.e(route('beauty.customer.show', $c)).'" class="text-(--color-link) hover:underline">'.e($c->name()).'</a>')],
        ['key' => 'phone', 'label' => __('beauty::guest.phone'), 'width' => '10rem'],
        ['key' => 'branch', 'label' => __('beauty::list.crm.branch'), 'width' => '10rem', 'render' => fn ($c) => $c->branchName() ?? '—'],
        ['key' => 'last_visit', 'label' => __('beauty::retention.last_visit'), 'width' => '9rem',
            'render' => fn ($c) => $c->last_visit ? \Illuminate\Support\Carbon::parse($c->last_visit)->format('d/m/Y') : '—'],
    ]));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.lapsed_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.lapsed_title')" :subtitle="__('beauty::retention.lapsed_hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-lapsed-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <nav class="print-hide mb-3 flex flex-wrap gap-2" aria-label="{{ __('beauty::retention.bands') }}">
        @foreach (\App\Modules\Beauty\Retention\LapsedGuests::BANDS as $b)
            <x-ui.button :href="route('beauty.lapsed.index', ['band' => $b])" :tone="$b === $band ? 'primary' : 'secondary'">{{ __('beauty::retention.band', ['days' => $b]) }}</x-ui.button>
        @endforeach
    </nav>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::retention.lapsed_title')">
    <div data-boxed data-lapsed="{{ $band }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="band" value="{{ $band }}">
            <x-ui.toolbar :title="__('beauty::retention.band', ['days' => $band])"
                :count="trans_choice('beauty::list.crm.rows', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('beauty::list.crm.search')"
                :sort="$sortOptions"
                :facets="$filters"
                view />
        </form>

        <x-ui.table
            :row-menu="fn ($c) => view('beauty::retention.partials.lapsed-menu', ['c' => $c, 'band' => $band, 'canOffer' => $canOffer])"
            :row-attributes="fn ($c) => ['data-lapsed-row' => $c->public_id]"
            :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::retention.no_lapsed')"
            :rows="$rows"
            :compact="\App\Core\Support\Ui::compact()"
            :grid="request('view') === 'grid'"
            :columns="$columns" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    @if ($rows->total() > 0)
        @if ($canOffer)
            <form method="POST" action="{{ route('beauty.offer.winback') }}" id="winback-form" class="print-hide mt-4 flex flex-wrap items-center gap-2" data-lapsed-winback>
                @csrf
                <input type="hidden" name="band" value="{{ $band }}">
                <x-ui.button type="submit" tone="primary" icon="send">{{ __('beauty::retention.offer.send_picked') }}</x-ui.button>
                <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::retention.offer.send_hint') }}</span>
            </form>
        @endif

        @can('beauty.retention.manage')
            <form method="POST" action="{{ route('beauty.lapsed.call') }}" class="print-hide mt-4 grid gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-lapsed-call>
                @csrf
                <input type="hidden" name="band" value="{{ $band }}">
                <x-ui.field name="body" :label="__('beauty::retention.message')" :value="old('body', __('beauty::retention.sms.lapsed_default'))" :hint="__('beauty::retention.message_hint')" required />
                <div><x-ui.button type="submit" tone="primary" icon="send">{{ __('beauty::retention.call_all', ['n' => $rows->total()]) }}</x-ui.button></div>
            </form>
        @endcan
    @endif
</x-layouts.app>
