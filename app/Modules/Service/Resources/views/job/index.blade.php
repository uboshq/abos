@php
    use App\Modules\Service\Models\JobCard;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>'
             .($j->express ? ' <span class="text-(--color-danger)">⚡</span>' : '')
             // ⭐ ফাঁক ১৫৩ — লেবেল; চাপলে সেই লেবেলের কাজ
             .collect($j->labels ?? [])->map(fn ($l) => ' <a data-job-label class="rounded bg-(--color-badge-info-bg) px-1 text-xs text-(--color-badge-info-ink)" href="'.e(route('service.job.index', ['label' => $l])).'">'.e($l).'</a>')->implode(''))],
        ['key' => 'received_at', 'label' => __('service::field.received_at'), 'width' => '9rem',
         'render' => fn ($j) => $j->received_at?->format('d/m/Y H:i')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem',
         'render' => fn ($j) => $j->customer_name.' · '.$j->customer_phone],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '14rem',
         'render' => fn ($j) => $j->deviceName().($j->imei1 ? ' · '.$j->imei1 : '')],
        ['key' => 'intake_kind', 'label' => __('service::field.intake_kind'), 'width' => '10rem',
         'render' => fn ($j) => __('service::field.kind_short.'.$j->intake_kind)],
        ['key' => 'promised_on', 'label' => __('service::field.promised_on'), 'width' => '8rem',
         'render' => fn ($j) => $j->promised_on?->format('d/m/Y')],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem',
         'render' => fn ($j) => __('service::field.state_is.'.$j->status)],
        ['key' => 'bin', 'label' => __('service::field.bin'), 'width' => '6rem', 'render' => fn ($j) => $j->bin], // ⭐ ফাঁক ১০২
    ];

    // ⭐ ফাঁক ৮২ — সারির টিক-বাক্স (একসাথে কাজের ফর্ম "job-bulk")
    array_unshift($columns, \App\Core\Bulk\BulkRun::pickColumn('job-bulk', fn ($j) => $j->document_no));

    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('state', __('service::field.status'),
            ['open' => __('service::field.open_only'), 'late' => __('service::field.late_only')] + collect(JobCard::STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.state_is.'.$s)])->all(),
            '—'),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.jobs') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    {{-- ⭐ ফাঁক ১০২ — ট্যাগের বারকোড স্ক্যান করলেই কাজ খোলে --}}
    <form method="GET" action="{{ route('service.job.scan') }}" data-job-scan class="mb-3 flex max-w-md items-end gap-2">
        <div class="flex-1"><x-ui.field name="code" :label="__('service::field.scan_tag')" :placeholder="__('service::field.scan_tag_hint')" autocomplete="off" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.scan_open') }}</x-ui.button>
    </form>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('service::menu.jobs')"
                          :count="trans_choice('service::message.job_count', $jobs->total(), ['count' => $jobs->total()])"
                          :columns="$columns"
                          :search-placeholder="__('service::field.search')"
                          :sort="$sortOptions" :facets="$facetPanel">
                <x-slot:actions>
                    {{-- ⭐ ফাঁক ৯৭ — এই খোঁজ আর অবস্থাসহ CSV --}}
                    <x-ui.button tone="secondary" :href="route('service.queue.screen')" target="_blank" data-queue-screen-link>{{ __('service::field.queue_screen') }}</x-ui.button>
                    <x-ui.button tone="secondary" icon="download" :href="route('service.job.export', request()->only(['q', 'state', 'label']))" data-jobs-export>
                        {{ __('service::field.export_csv') }}
                    </x-ui.button>
                    {{-- ⭐ ফাঁক ২৩৮ — "প্রস্তুত" তালিকায়: পড়ে থাকা সবাইকে আবার SMS --}}
                    @if (request('state') === JobCard::READY)
                        @can('service.job.update')
                            <form method="POST" action="{{ route('service.ready_remind.store') }}" data-ready-remind-all class="inline">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.ready_remind_all') }}</x-ui.button>
                            </form>
                        @endcan
                    @endif
                    @can('create', JobCard::class)
                        <x-ui.button tone="primary" icon="plus" :href="route('service.job.create')">
                            {{ __('service::menu.new_job') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        {{-- ⭐ ফাঁক ৮২ — বাছা কাজগুলোয় একসাথে: টেকনিশিয়ান, ধাপ, ট্যাগ --}}
        @if (session('bulk_skipped'))
            <ul data-bulk-skipped class="border-b border-(--color-border) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">
                @foreach (session('bulk_skipped') as $line)<li>{{ $line }}</li>@endforeach
            </ul>
        @endif
        <form method="POST" id="job-bulk" action="{{ route('service.job.bulk') }}" data-job-bulk
              class="flex flex-wrap items-end gap-2 border-b border-(--color-border) px-3 py-2 text-sm">
            @csrf
            <span class="text-(--color-ink-muted)">{{ __('service::field.bulk_picked') }}</span>
            <label class="grid gap-1">
                <span class="sr-only">{{ __('service::field.technician') }}</span>
                <select name="technician_id" class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2">
                    <option value="">{{ __('service::field.technician') }} —</option>
                    @foreach ($technicians as $t)<option value="{{ $t->id }}">{{ $t->name() }}</option>@endforeach
                </select>
            </label>
            <x-ui.button type="submit" tone="secondary" name="do" value="assign">{{ __('service::field.bulk_assign') }}</x-ui.button>
            <label class="grid gap-1">
                <span class="sr-only">{{ __('service::field.status') }}</span>
                <select name="to" class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2">
                    <option value="">{{ __('service::field.status') }} —</option>
                    @foreach (JobCard::STATES as $s)<option value="{{ $s }}">{{ __('service::field.state_is.'.$s) }}</option>@endforeach
                </select>
            </label>
            <label class="grid gap-1">
                <span class="sr-only">{{ __('service::field.bulk_note') }}</span>
                <input type="text" name="note" maxlength="300" placeholder="{{ __('service::field.bulk_note') }}"
                       class="h-(--spacing-field-compact) min-w-48 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2">
            </label>
            <x-ui.button type="submit" tone="secondary" name="do" value="move">{{ __('service::field.bulk_move') }}</x-ui.button>
            <x-ui.button type="submit" tone="secondary" icon="printer" name="do" value="tags" formtarget="_blank">{{ __('service::field.bulk_tags') }}</x-ui.button>
        </form>

        <x-ui.table :row-menu="fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j)" :empty="$q ? __('core.empty.no_results') : __('service::message.no_jobs')"
                    :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />

        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
