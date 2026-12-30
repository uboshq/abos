{{-- ⭐ আমার নামানো ফাইল — বড় তালিকা পেছনে তৈরি হয়, এখানে কতদূর হলো আর নামানোর লিংক ([[ExportDesk]]) --}}
@php
    $columns = [
        ['key' => 'created_at', 'label' => __('core.export.col.asked'), 'width' => '12rem',
         'render' => fn ($r) => \App\Core\Support\DateFormat::formatWithTime($r->created_at)],
        ['key' => 'title', 'label' => __('core.export.col.list'), 'render' => fn ($r) => $r->title],
        ['key' => 'format', 'label' => __('core.export.col.format'), 'width' => '6rem',
         'render' => fn ($r) => $r->format === 'xlsx' ? 'Excel' : 'CSV'],
        ['key' => 'row_count', 'label' => __('core.export.col.rows'), 'width' => '7rem', 'render' => fn ($r) => number_format($r->row_count)],
        ['key' => 'status', 'label' => __('core.export.col.state'), 'width' => '16rem',
         'render' => fn ($r) => match (true) {
             $r->status === 'running' => __('core.export.state.running', ['percent' => $r->percent()]),
             $r->status === 'failed' => __('core.export.reason.'.$r->reason),
             $r->status === 'ready' => __('core.export.state.ready', ['day' => \App\Core\Support\DateFormat::formatWithTime($r->expires_at)]),
             default => __('core.export.state.waiting'),
         }],
        ['key' => 'download', 'label' => __('core.export.col.download'), 'width' => '8rem',
         'render' => fn ($r) => $r->isReady() ? view('exports.partials.download', ['file' => $r]) : '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('core.export.mine') }}</x-slot:title>

    <div class="space-y-4">
        <x-ui.saved flush />

        <p class="rounded-(--radius-field) bg-(--color-surface-hover) px-3 py-2 text-sm text-(--color-ink-muted)">{{ __('core.export.lead', ['days' => \App\Models\ExportFile::KEPT_DAYS]) }}</p>

        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('core.export.mine')" :count="trans_choice('core.count.records', $rows->total(), ['count' => $rows->total()])"
                              :export="false" :share="false" :search="false" />
            </form>

            <x-ui.table :rows="$rows" :columns="$columns" :empty="__('core.export.none')" />
        </div>

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
</x-layouts.app>
