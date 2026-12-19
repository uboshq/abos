{{-- ⭐ বিউটি — আজকের চেকলিস্ট ([[ShopCheckController::today()]]): দোকান খোলা / পরিচ্ছন্নতা / বন্ধ — বাকি থাকলে ফর্ম, হয়ে গেলে কে কখন কয়টা (§13-90) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $box = 'mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm';
    $columns = [
        ['key' => 'day', 'label' => __('beauty::shopfloor.f.day'), 'width' => '8rem', 'render' => fn ($r) => \Carbon\CarbonImmutable::parse((string) $r->day)->format('d/m/Y')],
        ['key' => 'branch', 'label' => __('beauty::shopfloor.f.branch'), 'width' => '12rem', 'render' => fn ($r) => $branches[(int) $r->branch_id] ?? '—'],
        ['key' => 'checklist', 'label' => __('beauty::shopfloor.f.checklist'), 'width' => '14rem', 'render' => fn ($r) => $r->checklist?->name],
        ['key' => 'kind', 'label' => __('beauty::shopfloor.f.kind'), 'width' => '9rem', 'render' => fn ($r) => $r->checklist ? __('beauty::shopfloor.kinds.'.$r->checklist->kind) : '—'],
        ['key' => 'done_count', 'label' => __('beauty::shopfloor.f.done'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($r) => (int) $r->done_count],
        ['key' => 'missed', 'label' => __('beauty::shopfloor.f.missed'), 'width' => '6rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $r->item_count > $r->done_count ? 'danger' : 'success', 'text' => (string) ((int) $r->item_count - (int) $r->done_count)])],
        ['key' => 'by', 'label' => __('beauty::shopfloor.f.by'), 'width' => '10rem', 'render' => fn ($r) => $r->doer?->name ?? '—'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::shopfloor.checks_title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::shopfloor.checks_title')" :subtitle="($branches[$branch] ?? '').' · '.__('beauty::shopfloor.today', ['day' => $day->format('d/m/Y')])" />

    <x-ui.errors />

    @forelse ($lists as $list)
        @php $check = $done->get($list->id); @endphp
        <section id="check-{{ $list->public_id }}" data-boxed data-shop-check="{{ $list->public_id }}" class="{{ $box }}">
            <h2 class="flex flex-wrap items-center gap-2 border-b border-(--color-border) px-4 py-2 font-semibold">
                {{ $list->name }} <x-ui.badge tone="info">{{ __('beauty::shopfloor.kinds.'.$list->kind) }}</x-ui.badge>
                @if ($check)
                    <x-ui.badge :tone="$check->done_count < $check->item_count ? 'pending' : 'success'">{{ __('beauty::shopfloor.done_by', ['n' => $check->done_count, 'total' => $check->item_count, 'who' => $check->doer?->name ?? '—', 'at' => $check->created_at?->format('H:i')]) }}</x-ui.badge>
                @endif
            </h2>
            @if ($check)
                {{-- ⓘ আজকের এক চেকের উত্তর — কাগজ, তালিকা নয়: প্রশ্ন · হলো কি না · নোট --}}
                <ul class="divide-y divide-(--color-border) border-y border-(--color-border)" data-check-answers>
                    @foreach ((array) $check->answers as $a)
                        <li class="flex flex-wrap items-center gap-2 py-1.5">
                            <span class="flex-1">{{ $a['item'] ?? '' }}</span>
                            <x-ui.badge :tone="($a['done'] ?? false) ? 'success' : 'danger'">{{ __(($a['done'] ?? false) ? 'beauty::shopfloor.yes' : 'beauty::shopfloor.no') }}</x-ui.badge>
                            @if (($a['note'] ?? '') !== '')<span class="w-full text-xs text-(--color-ink-muted) sm:w-auto">{{ __('beauty::shopfloor.note') }}: {{ $a['note'] }}</span>@endif
                        </li>
                    @endforeach
                </ul>
                <x-ui.list-totals :rows="count((array) $check->answers)" :totals="[['label' => __('beauty::shopfloor.f.done'), 'value' => (string) $check->done_count, 'tone' => 'ok'], ['label' => __('beauty::shopfloor.f.missed'), 'value' => (string) ($check->item_count - $check->done_count), 'tone' => 'bad']]" />
            @else
                <form method="POST" action="{{ route('beauty.shop_check.store', ['checklist' => $list->public_id]) }}" class="p-4">
                    @csrf
                    <input type="hidden" name="branch_id" value="{{ $branch }}">
                    <ul class="grid gap-2">
                        @foreach ((array) $list->items as $i => $item)
                            <li class="flex flex-wrap items-center gap-3">
                                <label class="flex min-w-60 flex-1 items-center gap-2"><input type="checkbox" name="done[{{ $i }}]" value="1"> <span>{{ $item }}</span></label>
                                <div class="w-full max-w-xs [&_label]:sr-only">
                                    <x-ui.field :id="'note-'.$list->public_id.'-'.$i" :name="'note['.$i.']'" maxlength="200" :placeholder="__('beauty::shopfloor.note')" :label="__('beauty::shopfloor.note').' — '.$item" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::shopfloor.submit') }}</x-ui.button></div>
                </form>
            @endif
        </section>
    @empty
        <x-ui.empty-state :message="__('beauty::shopfloor.no_lists')" />
    @endforelse

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-shop-check-history class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-shop-check-filter>
            <x-ui.toolbar :title="__('beauty::shopfloor.history')" :count="(string) $rows->total()" :columns="$columns" :search="false" :sort="['recent' => __('beauty::lists.sort.recent'), 'oldest' => __('beauty::lists.sort.oldest')]" :facets="$filters" view />
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::shopfloor.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::shopCheck($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
