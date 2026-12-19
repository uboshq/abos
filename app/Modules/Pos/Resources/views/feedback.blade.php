{{--
    ⭐ গ্রাহকের মতামত — রিটেইল › লয়্যালটি (মালিক, ১৭ ডিসেম্বর ২০২৬)। বিল নম্বর দিয়ে ১–৫ তারা আর কথা; গত ৩০ দিনের গড় ([[FeedbackController]])।
    ⭐ ২০ ডিসেম্বর ২০২৬ (CO): তালিকা নিয়মের ছাঁচে — তারার ছাঁকনি, খোঁজা, সাজানো, x-ui.table, প্রতি সারিতে ⋮, নিচে মোট আর পাতা।
--}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'when', 'label' => __('pos::feedback.col.when'), 'render' => fn ($r) => $r->created_at?->format('d-m-Y H:i')],
        ['key' => 'bill_no', 'label' => __('pos::feedback.col.bill_no'), 'render' => fn ($r) => $r->invoice
            ? new HtmlString('<a href="'.e(route('sales.invoice.show', $r->invoice_id)).'" class="font-medium text-(--color-link) hover:underline">'.e($r->invoice->document_no).'</a>')
            : '—'],
        ['key' => 'customer', 'label' => __('pos::feedback.col.customer'), 'render' => fn ($r) => $r->customer?->name() ?? '—'],
        ['key' => 'rating', 'label' => __('pos::feedback.col.rating'), 'render' => fn ($r) => new HtmlString('<span class="text-amber-500" aria-label="'.(int) $r->rating.'/5">'
            .str_repeat('★', (int) $r->rating).'<span class="text-(--color-ink-muted)">'.str_repeat('☆', 5 - (int) $r->rating).'</span></span>')],
        ['key' => 'comment', 'label' => __('pos::feedback.col.comment'), 'render' => fn ($r) => $r->comment ?: '—'],
        ['key' => 'by', 'label' => __('pos::feedback.col.by'), 'render' => fn ($r) => $r->creator?->name ?? '—'],
    ];
    $menuOf = function ($r): array {
        $items = [\App\Core\Support\RowMenu::head($r->invoice?->document_no ?? __('pos::feedback.no_bill_head'), str_repeat('★', (int) $r->rating)), \App\Core\Support\RowMenu::group('look')];
        if ($r->invoice) {
            $items[] = ['label' => __('pos::feedback.open_bill'), 'icon' => 'eye', 'url' => route('sales.invoice.show', $r->invoice_id), 'peek' => false];
        }
        if ($r->customer && \Illuminate\Support\Facades\Route::has('customer.show') && auth()->user()?->can('customer.view')) {
            $items[] = ['label' => __('pos::feedback.open_customer'), 'icon' => 'customer', 'url' => route('customer.show', $r->customer_id), 'peek' => false];
        }
        if (auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')) {
            $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $r->invoice?->document_no ?? (string) $r->id]), 'peek' => false];
        }

        return $items;
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.feedback') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::menu.feedback')" :subtitle="__('pos::feedback.lead')" />

    <div class="space-y-4" data-pos-feedback>
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="grid gap-3 sm:grid-cols-6" aria-label="{{ __('pos::feedback.summary') }}">
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:col-span-1">
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::feedback.average') }}</p>
                <p class="text-3xl font-bold tabular-nums">{{ $count > 0 ? $average : '—' }} <span class="text-amber-500">★</span></p>
                <p class="text-xs text-(--color-ink-muted)">{{ __('pos::feedback.count', ['n' => $count]) }}</p>
            </div>
            @foreach ([5, 4, 3, 2, 1] as $star)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <p class="text-sm text-(--color-ink-muted)">{{ str_repeat('★', $star) }}</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ $stars[$star] ?? 0 }}</p>
                </div>
            @endforeach
        </section>

        <section id="feedback-add" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::feedback.add') }}</h2>
            <form method="POST" action="{{ route('pos.feedback.store') }}" class="grid items-end gap-3 sm:grid-cols-6" data-feedback-add>
                @csrf
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::feedback.bill_no') }}
                    <input name="bill_no" value="{{ old('bill_no') }}" autocomplete="off" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::feedback.rating') }}
                    <select name="rating" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                        @foreach ([5, 4, 3, 2, 1] as $star)
                            <option value="{{ $star }}" @selected((int) old('rating', 5) === $star)>{{ str_repeat('★', $star) }} ({{ $star }})</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-3">{{ __('pos::feedback.comment') }}
                    <input name="comment" value="{{ old('comment') }}" maxlength="500" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                </label>
                <x-ui.button type="submit" tone="primary">{{ __('pos::feedback.save') }}</x-ui.button>
            </form>
        </section>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::feedback.noun')">
            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="__('pos::menu.feedback')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('pos::feedback.search')" :facets="$filters"
                        :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'amount_high', 'amount_low'])">
                        <x-slot:actions>
                            <x-ui.button href="#feedback-add" tone="primary" icon="plus" data-feedback-new>{{ __('pos::feedback.add') }}</x-ui.button>
                        </x-slot:actions>
                    </x-ui.toolbar>
                </form>
                <x-ui.table :empty="__('pos::feedback.empty')" :rows="$rows" :columns="$columns" :compact="\App\Core\Support\Ui::compact()"
                    :row-attributes="fn ($r) => ['data-feedback-row' => $r->id]"
                    :row-menu="fn ($r) => view('pos::partials.row-menu', ['items' => $menuOf($r)])" />
                <x-ui.list-totals :rows="$rows" :columns="$columns" />
                <x-ui.pager :rows="$rows" />
            </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
