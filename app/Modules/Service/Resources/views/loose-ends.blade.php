{{-- ⭐ সার্ভিসের ফাঁক ২১০–২১৪ — টাকা আর মাল যেখানে আটকে ([[LooseEndsController]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Service\Support\ServiceRowMenu;
    use Illuminate\Support\HtmlString;

    $jobLink = fn ($job) => $job === null ? null
        : new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $job->id])).'">'.e($job->document_no).'</a>');
    $badge = fn (string $tone, string $text) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => $tone, 'text' => $text]);
    $whereOf = function ($j) use ($papers) {
        $paper = $papers[$j->special_order_id] ?? null;

        return $j->special_order_arrived_at !== null ? 'arrived' : ($paper?->purchase_order_id !== null ? 'ordered' : 'asked');
    };
    $sumOf = fn ($rows, \Closure $amount) => Money::format((string) $rows->reduce(fn (string $s, $r) => bcadd($s, (string) $amount($r), 4), '0'));

    // ২১০ — দাবি না করা ওয়ারেন্টির যন্ত্রাংশ
    $unclaimedColumns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => $jobLink],
        ['key' => 'device', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'parts_issued_at', 'label' => __('service::field.loose_parts_on'), 'width' => '8rem', 'render' => fn ($j) => $j->parts_issued_at?->format('d/m/Y')],
        ['key' => 'cost', 'label' => __('service::field.loose_parts_cost'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($j) => Money::format((string) $j->parts_issue_cost)],
    ];
    // ২১১ — রাখার খরচ
    $storageColumns = [
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => fn ($r) => $jobLink($r['job'])],
        ['key' => 'customer', 'label' => __('service::field.customer_name'), 'width' => '14rem', 'render' => fn ($r) => $r['job']->customer_name.' · '.$r['job']->customer_phone],
        ['key' => 'days', 'label' => __('service::field.loose_storage_days'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['days']],
        ['key' => 'amount', 'label' => __('service::field.loose_storage_amount'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => Money::format((string) $r['amount'])],
    ];
    // ২১২ — বিশেষ অর্ডার
    $orderColumns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => $jobLink],
        ['key' => 'paper', 'label' => __('service::field.loose_order_paper'), 'width' => '10rem', 'render' => fn ($j) => ($paper = $papers[$j->special_order_id] ?? null)
            ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('purchase.requisition.show', ['requisition' => $paper->id])).'">'.e($paper->document_no).'</a>') : '—'],
        ['key' => 'where', 'label' => __('service::field.loose_order_where'), 'width' => '9rem', 'render' => fn ($j) => $badge(
            $whereOf($j) === 'arrived' ? 'success' : ($whereOf($j) === 'ordered' ? 'info' : 'pending'), __('service::field.loose_order_is.'.$whereOf($j)))],
        ['key' => 'days', 'label' => __('service::field.loose_order_days'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($j) => (string) (int) (($papers[$j->special_order_id] ?? null)?->trx_date ?? $j->stage_since ?? now())->diffInDays(now())],
    ];
    // ২১৩ — বন্ধ কাজে আটকে থাকা মাল
    $stuckColumns = [
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => fn ($r) => $jobLink($r['job'])],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem', 'render' => fn ($r) => __('service::field.state_is.'.$r['job']->status)],
        ['key' => 'lines', 'label' => __('service::field.loose_stuck_lines'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['lines']],
        ['key' => 'qty', 'label' => __('service::field.qty'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => rtrim(rtrim($r['qty'], '0'), '.')],
    ];
    // ২১৪ — বন্ধ কাজের ধার যন্ত্র
    $loanerColumns = [
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '14rem',
         'render' => fn ($i) => $i->job ? new HtmlString($jobLink($i->job).' · '.e($i->job->customer_phone)) : null],
        ['key' => 'loaner', 'label' => __('service::field.loose_loaner'), 'width' => '12rem', 'render' => fn ($i) => $i->loaner?->name],
        ['key' => 'days', 'label' => __('service::field.loose_order_days'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($i) => (string) (int) $i->issued_at?->diffInDays(now())],
        ['key' => 'deposit', 'label' => __('service::field.books_match_deposit'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($i) => Money::format((string) $i->deposit_amount)],
    ];

    $sections = [
        ['mark' => 'data-loose-unclaimed', 'title' => __('service::field.loose_unclaimed'), 'rows' => $unclaimed, 'columns' => $unclaimedColumns,
         'job' => fn ($j) => $j, 'attrs' => fn ($j) => ['data-unclaimed-row' => $j->id],
         'totals' => ['cost' => new HtmlString('<span data-unclaimed-total>'.e($sumOf($unclaimed, fn ($j) => $j->parts_issue_cost)).'</span>')]],
        ['mark' => 'data-loose-storage', 'title' => __('service::field.loose_storage'), 'rows' => $storage, 'columns' => $storageColumns,
         'job' => fn ($r) => $r['job'], 'attrs' => fn ($r) => ['data-storage-row' => $r['job']->id],
         'totals' => ['amount' => new HtmlString('<span data-storage-total>'.e($sumOf($storage, fn ($r) => $r['amount'])).'</span>')]],
        ['mark' => 'data-loose-orders', 'title' => __('service::field.loose_orders'), 'rows' => $orders, 'columns' => $orderColumns,
         'job' => fn ($j) => $j, 'attrs' => fn ($j) => ['data-order-row' => $j->id, 'data-order-state' => $whereOf($j)], 'totals' => ['days' => '']],
        ['mark' => 'data-loose-stuck', 'title' => __('service::field.loose_stuck'), 'rows' => $stuck, 'columns' => $stuckColumns,
         'job' => fn ($r) => $r['job'], 'attrs' => fn ($r) => ['data-stuck-row' => $r['job']->id], 'totals' => ['qty' => ''],
         // ⭐ ২১৩ — ধরা মাল এক চাপে ছাড়া (কাজ বদলানোর অনুমতি থাকলে)
         'work' => fn ($r) => auth()->user()?->can('update', $r['job'])
             ? [['label' => __('service::field.loose_stuck_release'), 'icon' => 'check', 'url' => route('service.loose_ends.release', ['job' => $r['job']->id]), 'method' => 'post']]
             : []],
        ['mark' => 'data-loose-loaners', 'title' => __('service::field.loose_loaners'), 'rows' => $loaners, 'columns' => $loanerColumns,
         'job' => fn ($i) => $i->job, 'attrs' => fn ($i) => ['data-loaner-out' => $i->id],
         'totals' => ['deposit' => $sumOf($loaners, fn ($i) => $i->deposit_amount)]],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.loose_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.loose_title')" :subtitle="__('service::field.loose_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <form id="list-form" method="GET" class="contents"></form>
    @foreach ($sections as $sec)
        @php
            $job = $sec['job'];
            $work = $sec['work'] ?? fn ($r) => [];
            $rowMenu = fn ($r) => $job($r) === null
                ? ServiceRowMenu::render(ServiceRowMenu::build($sec['title'], '', null, null, $work($r)))
                : ServiceRowMenu::job($job($r), $work($r));
        @endphp
        <div data-boxed {{ $sec['mark'] }} class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="$sec['title']" :count="(string) $sec['rows']->count()" :columns="$sec['columns']" />
            <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$sec['rows']" :compact="\App\Core\Support\Ui::compact()" :columns="$sec['columns']"
                        :row-attributes="$sec['attrs']" :totals="$sec['rows']->isEmpty() ? [] : $sec['totals']"
                        :totals-label="__('service::field.loose_rows', ['n' => $sec['rows']->count()])" />
            <x-ui.list-totals :rows="$sec['rows']" />
        </div>
    @endforeach
    </x-ui.filter-layout>
</x-layouts.app>
