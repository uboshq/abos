{{-- ⭐ CRM চতুর্থ ফাঁক ২৪ — লিড আর সুযোগ একসাথে বদলানো ([[BulkChangeController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::bulk.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::bulk.title')" :subtitle="__('crm::bulk.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-2 text-sm" role="status">{{ session('saved') }}</p>
    @endif
    @if (session('skipped'))
        <ul data-bulk-skipped class="mb-3 text-xs">
            @foreach (session('skipped') as $no => $why)
                <li>{{ $no }}: {{ $why }}</li>
            @endforeach
        </ul>
    @endif

    <nav class="mb-3 flex gap-3 text-sm" aria-label="{{ __('crm::bulk.title') }}">
        <a href="{{ route('crm.bulk.index', ['tab' => 'leads']) }}" @class(['underline', 'font-semibold' => $tab === 'leads'])>{{ __('crm::bulk.leads') }}</a>
        <a href="{{ route('crm.bulk.index', ['tab' => 'deals']) }}" @class(['underline', 'font-semibold' => $tab === 'deals'])>{{ __('crm::bulk.deals') }}</a>
    </nav>

    <form method="GET" action="{{ route('crm.bulk.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.field name="f_q" id="bulk-q" :label="__('crm::bulk.search')" :value="$filter['q']" />
        <x-ui.select name="f_owner_id" id="bulk-f-owner" :label="__('crm::bulk.owner_now')" :options="['' => __('crm::bulk.anyone')] + $people" :selected="$filter['owner_id']" />
        @if ($tab === 'leads')
            <x-ui.select name="f_status" id="bulk-f-status" :label="__('crm::bulk.status')" :options="['' => __('crm::bulk.any')] + $choices['statuses']" :selected="$filter['status']" />
            <x-ui.select name="f_source" id="bulk-f-source" :label="__('crm::bulk.source')" :options="['' => __('crm::bulk.any')] + $choices['sources']" :selected="$filter['source']" />
        @else
            <x-ui.select name="f_stage_id" id="bulk-f-stage" :label="__('crm::bulk.stage')" :options="['' => __('crm::bulk.any')] + $choices['stages']" :selected="$filter['stage_id']" />
        @endif
        <x-ui.button type="submit">{{ __('crm::bulk.find') }}</x-ui.button>
    </form>

    <form method="POST" action="{{ route('crm.bulk.apply') }}">
        @csrf
        <input type="hidden" name="tab" value="{{ $tab }}">
        @foreach ($filter as $k => $v)
            @if ($v !== null)
                <input type="hidden" name="f_{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach

        <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
            <h2 class="font-semibold sm:col-span-4">{{ __('crm::bulk.change') }}</h2>
            <x-ui.select name="owner_user_id" id="bulk-owner" :label="__('crm::bulk.new_owner')" :options="['' => __('crm::bulk.keep')] + $people" />
            @if ($tab === 'leads')
                <x-ui.select name="status" id="bulk-status" :label="__('crm::bulk.new_status')" :options="['' => __('crm::bulk.keep')] + $choices['statuses']" />
                <x-ui.field name="lost_reason" id="bulk-lost" :label="__('crm::bulk.lost_reason')" :hint="__('crm::bulk.lost_hint')" />
                <x-ui.select name="source" id="bulk-source" :label="__('crm::bulk.new_source')" :options="['' => __('crm::bulk.keep')] + $choices['sources']" />
            @endif
            <label class="flex items-center gap-2 text-sm sm:col-span-3">
                <input type="hidden" name="all" value="0">
                <input type="checkbox" name="all" value="1" class="size-4">
                {{ __('crm::bulk.all_matching', ['n' => $matching, 'most' => \App\Core\Contracts\PipelineBulk::MOST]) }}
            </label>
            <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('crm::bulk.apply') }}</x-ui.button></div>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <p data-bulk-totals class="mb-2 text-sm">{{ __('crm::bulk.totals', ['n' => $matching, 'most' => \App\Core\Contracts\PipelineBulk::MOST]) }}</p>
            @if ($rows->isEmpty())
                <x-ui.empty-state :message="__('crm::bulk.none')" />
            @else
                <table class="ui-list w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left"><span class="sr-only">{{ __('crm::bulk.pick') }}</span></th>
                            <th scope="col" class="text-left">{{ __('crm::bulk.record') }}</th>
                            <th scope="col" class="text-left">{{ __('crm::bulk.owner_now') }}</th>
                            <th scope="col" class="text-left">{{ $tab === 'leads' ? __('crm::bulk.status') : __('crm::bulk.stage') }}</th>
                            @if ($tab === 'deals')
                                <th scope="col" class="text-right">{{ __('crm::bulk.value') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr data-bulk-row="{{ $r['document_no'] }}">
                                <td><input type="checkbox" name="ids[]" value="{{ $r['id'] }}" class="size-4" aria-label="{{ __('crm::bulk.pick_one', ['no' => $r['document_no']]) }}"></td>
                                <td>{{ $r['document_no'] }}<span class="block text-xs text-(--color-ink-muted)">{{ $r['name'] }}</span></td>
                                <td>{{ $r['owner'] ?? '—' }}</td>
                                <td>{{ $tab === 'leads' ? ($choices['statuses'][$r['status']] ?? $r['status']) : ($r['stage'] ?? '—') }}</td>
                                @if ($tab === 'deals')
                                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($r['value']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </form>
</x-layouts.app>
