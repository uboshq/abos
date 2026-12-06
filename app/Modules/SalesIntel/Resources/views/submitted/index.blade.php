{{--
    ⭐ জমা দেওয়া রিপোর্ট — নমুনা v4-এর পর্দা ১৮ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ট্যাব খসড়া/অপেক্ষায়/সংশোধনে ফেরত/অনুমোদিত/বাতিল (সংখ্যাসহ); নিচে মান-বার আর সারি।
    ⓘ কলাম: নম্বর · তারিখ · ধরন · ডিস্ট্রিবিউটর · কোথা থেকে · টাকা · কার কাছে · জমা কবে · ⋯; নিচে মোট।
    ⓘ ফেরত বা বাতিল হলে কারণটা "কার কাছে"-র নিচে — কী ঠিক করতে হবে তা এখানেই পড়া যায়।
--}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;
    $link = fn (string $url, string $text) => new HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline" href="'.e($url).'">'.e($text).'</a>');
    $tabs = [];
    foreach (\App\Modules\SalesIntel\Http\Controllers\SubmittedController::TABS as $key => $status) {
        $tabs[] = ['key' => $key, 'label' => __('sales_intel::submitted.tab.'.$key), 'count' => $counts[$key],
            'url' => route('sales_intel.submitted.index', array_filter(['tab' => $key === 'waiting' ? null : $key, 'q' => $q])), 'active' => $tab === $key];
    }
    $when = function ($at) {
        if ($at === null) {
            return '—';
        }
        $day = $at->isToday() ? __('sales_intel::submitted.today') : ($at->isYesterday() ? __('sales_intel::submitted.yesterday') : $at->format('d-m-Y'));

        return $day.' '.$at->format('H:i');
    };
    $columns = [
        ['key' => 'no', 'label' => __('sales_intel::submitted.col_no'), 'width' => '7rem', 'render' => fn ($e) => $link(route('sales_intel.entries.show', $e->id), 'SI-'.$e->id)],
        ['key' => 'date', 'label' => __('sales_intel::field.date'), 'width' => '7rem', 'render' => fn ($e) => $e->entry_date->format('d-m-Y')],
        ['key' => 'kind', 'label' => __('sales_intel::field.kind'), 'width' => '7rem', 'render' => fn ($e) => __('sales_intel::message.entry_kind.'.$e->kind)],
        ['key' => 'distributor', 'label' => __('sales_intel::field.distributor'), 'render' => fn ($e) => $e->distributor?->name ?? '—'],
        ['key' => 'source', 'label' => __('sales_intel::submitted.col_source'), 'width' => '7rem', 'render' => fn ($e) => __('sales_intel::submitted.source.'.$e->source)],
        ['key' => 'amount', 'total' => 'money', 'label' => __('sales_intel::field.amount'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($e) => $link(route('sales_intel.entries.show', $e->id), '৳'.Money::format($e->net_amount))],
        ['key' => 'with', 'label' => __('sales_intel::submitted.col_with'),
         'render' => function ($e) use ($deciders) {
             $who = match ($e->status) {
                 'draft' => __('sales_intel::submitted.with_me'),
                 'submitted' => $e->sr?->boss?->name ? __('sales_intel::submitted.with_boss', ['name' => $e->sr->boss->name]) : __('sales_intel::submitted.with_reviewer'),
                 default => $deciders[$e->decided_by] ?? '—',
             };
             $html = e($who);
             if (filled($e->decision_note) && in_array($e->status, ['returned', 'rejected'], true)) {
                 $html .= '<small class="block text-2xs text-(--color-ink-muted)">“'.e($e->decision_note).'”</small>';
             }

             return new HtmlString($html);
         }],
        ['key' => 'submitted_at', 'label' => __('sales_intel::submitted.col_when'), 'width' => '9rem', 'render' => fn ($e) => $when($e->submitted_at)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.submitted') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.submitted')" />

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.submitted')" :info="__('sales_intel::submitted.info')"
                :count="trans_choice('sales_intel::submitted.count', $rows->total(), ['count' => $rows->total()])"
                :columns="$columns"
                :search-placeholder="__('sales_intel::submitted.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'amount_high'])"
                :facets="$filters"
                :quiet="['tab']" />
        </form>

        <x-ui.table
            :rows="$rows"
            :columns="$columns"
            :grand="['amount' => $total]"
            :row-menu="fn ($e) => view('sales_intel::submitted.row-menu', ['entry' => $e])"
            :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::submitted.none.'.$tab)" />

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" :grand="['amount' => $total]" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
