{{-- ⭐ সার্ভিসের ফাঁক ২৩৬ — গ্রাহকের জায়গার যন্ত্রের খাতা ([[EquipmentController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.equipment') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.equipment')" :subtitle="__('service::field.equipment_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    @can('service.field.manage')
        <form method="POST" action="{{ route('service.equipment.store') }}" data-equipment-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
            @csrf
            <x-ui.field name="customer_name" :label="__('service::field.customer')" required />
            <x-ui.field name="customer_phone" :label="__('service::field.customer_phone')" />
            <x-ui.field name="name" :label="__('service::field.equipment_name')" required />
            <x-ui.field name="brand" :label="__('service::field.brand')" />
            <x-ui.field name="model" :label="__('service::field.model')" />
            <x-ui.field name="serial_no" :label="__('service::field.serial_no')" />
            <x-ui.field name="location" :label="__('service::field.equipment_location')" />
            <x-ui.field name="area" :label="__('service::field.equipment_area')" data-equipment-area />
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">{{ __('service::field.equipment_installed') }}</span>
                <x-ui.date name="installed_on" :value="old('installed_on')" />
            </label>
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">{{ __('service::field.equipment_warranty_until') }}</span>
                <x-ui.date name="warranty_until" :value="old('warranty_until')" />
            </label>
            <x-ui.select name="contract_id" :label="__('service::field.equipment_contract')" :options="$contracts" placeholder="—" />
            <x-ui.field name="interval_reading" inputmode="decimal" :label="__('service::field.equipment_interval_reading')" />
            <x-ui.field name="interval_months" type="number" min="1" max="120" :label="__('service::field.equipment_interval')" :value="$defaultInterval > 0 ? $defaultInterval : null" />
            <x-ui.field name="note" :label="__('service::field.note')" />
            <x-ui.field name="manual_url" type="url" :label="__('service::field.equipment_manual')" />
            <x-ui.field name="access_note" :label="__('service::field.equipment_access_note')" :hint="__('service::field.equipment_access_hint')" />
            <x-ui.select name="criticality" :label="__('service::field.equipment_criticality')" :selected="'normal'" :options="collect(\App\Modules\Service\Models\Equipment::CRITICALITY)->mapWithKeys(fn ($c) => [$c => __('service::field.criticality_is.'.$c)])->all()" />{{-- ⭐ ফাঁক ৩৫১ --}}
            <div class="flex items-end"><x-ui.button type="submit">{{ __('service::field.equipment_add') }}</x-ui.button></div>
        </form>
    @endcan

    {{-- ⭐ ফাঁক ২৫৩ — CSV থেকে অনেক যন্ত্র --}}
    @can('service.field.manage')
        <form method="POST" action="{{ route('service.equipment.import.store') }}" enctype="multipart/form-data" data-equipment-import class="mb-4 flex flex-wrap items-end gap-2 text-sm">
            @csrf
            <label class="flex flex-col gap-1">
                <span class="font-medium">{{ __('service::field.equipment_import') }}</span>
                <x-ui.file-input id="equipment-file" name="file" accept=".csv,text/csv,text/plain" required />
            </label>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.equipment_import_go') }}</x-ui.button>
            <p class="w-full text-xs text-(--color-ink-muted)">{{ __('service::field.equipment_import_hint') }}</p>
            @error('file')<ul class="w-full text-(--color-danger)">@foreach ($errors->get('file') as $m)<li>{{ $m }}</li>@endforeach</ul>@enderror
        </form>
    @endcan

    {{-- ⭐ ফাঁক ২৮৯ — এলাকা ধরে সারাংশ: কোথায় কতটা বাকি --}}
    @if ($byArea->count() > 1)
        <section data-boxed data-equipment-by-area class="mb-3 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <table class="ui-grid w-full">
                <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.equipment_area') }}</th><th class="text-end">{{ __('service::field.area_active') }}</th><th class="text-end">{{ __('service::field.equipment_due_soon') }}</th><th class="text-end">{{ __('service::field.equipment_overdue') }}</th><th class="text-start">{{ __('service::field.area_technician') }}</th></tr></thead>
                <tbody>
                    @foreach ($byArea as $r)
                        <tr class="border-t border-(--color-border)" data-area-row>
                            <td>@if ($r->area)<a class="text-(--color-link) underline" href="{{ route('service.equipment.index', ['area' => $r->area, 'due' => 1]) }}">{{ $r->area }}</a>@else — @endif</td>
                            <td class="text-end tabular-nums">{{ $r->active }}</td>
                            <td class="text-end tabular-nums">{{ $r->due }}</td>
                            <td class="text-end tabular-nums">{{ $r->overdue }}</td>
                            {{-- ⭐ ফাঁক ৩১১ — এলাকার টেকনিশিয়ান --}}
                            <td data-area-technician>
                                @if ($r->area)
                                    @can('service.field.manage')
                                        <form method="POST" action="{{ route('service.equipment.area_technician.store') }}" class="flex items-end gap-1">
                                            @csrf
                                            <input type="hidden" name="area" value="{{ $r->area }}">
                                            <x-ui.select name="technician_id" :id="'area-tech-'.$loop->index" :label="__('service::field.area_technician')" :options="$technicians" :selected="$areaTechs[$r->area] ?? null" placeholder="—" />
                                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.stop_save') }}</x-ui.button>
                                        </form>
                                    @else
                                        {{ $technicians[$areaTechs[$r->area] ?? 0] ?? '—' }}
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums">{{ $byArea->sum('active') }}</td><td class="text-end tabular-nums">{{ $byArea->sum('due') }}</td><td class="text-end tabular-nums">{{ $byArea->sum('overdue') }}</td><td></td></tr></tfoot>
            </table>
        </section>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2" data-equipment-filter>
        <x-ui.field name="q" :label="__('service::field.search')" :value="$q" />
        <x-ui.select name="area" :label="__('service::field.equipment_area')" :options="$areas" :selected="$area" placeholder="—" data-equipment-area-filter />
        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="due" value="1" class="size-4" @checked($due)> {{ __('service::field.equipment_due_only', ['d' => $days]) }}</label>
        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="warranty" value="1" class="size-4" @checked($warranty) data-warranty-filter> {{ __('service::field.equipment_warranty_ending') }}</label>
        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="retired" value="1" class="size-4" @checked($retired) data-retired-filter> {{ __('service::field.equipment_retired_only') }}</label>
        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="down" value="1" class="size-4" @checked($down) data-down-filter> {{ __('service::field.equipment_down_only') }}</label>
        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="critical" value="1" class="size-4" @checked($critical) data-critical-filter> {{ __('service::field.equipment_critical_only') }}</label>{{-- ⭐ ফাঁক ৩৫১ --}}
        <x-ui.select name="tech" :label="__('service::field.equipment_preferred_tech')" :options="$technicians" :selected="$tech ?: null" placeholder="—" data-tech-filter />{{-- ⭐ ফাঁক ৩৬০ --}}
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="download" :href="route('service.equipment.export', array_filter(['q' => $q, 'due' => $due ? 1 : null, 'area' => $area, 'warranty' => $warranty ? 1 : null, 'retired' => $retired ? 1 : null, 'down' => $down ? 1 : null, 'critical' => $critical ? 1 : null, 'tech' => $tech ?: null]))" data-equipment-export>{{ __('service::field.export_csv') }}</x-ui.button>
        <a class="text-sm text-(--color-link) underline" href="{{ route('service.equipment.route_sheet', array_filter(['area' => $area])) }}" target="_blank" data-route-sheet>{{ __('service::field.route_sheet') }}</a>
        <a class="text-sm text-(--color-link) underline" href="{{ route('service.equipment.services_csv') }}" data-services-csv>{{ __('service::field.service_log_csv_link') }}</a>
        <a class="text-sm text-(--color-link) underline" href="{{ route('service.equipment.downtimes_csv') }}" data-downtimes-csv>{{ __('service::field.downtime_csv_link') }}</a>{{-- ⭐ ফাঁক ৩৪৬ --}}
    </form>

    {{-- ⭐ ফাঁক ৩০১ — টিক দেওয়াগুলো একসাথে এক এলাকায় --}}
    @can('service.field.manage')
        @if ($equipment->isNotEmpty())
            <form method="POST" id="equipment-area" action="{{ route('service.equipment.area.store') }}" class="mb-3 flex flex-wrap items-end gap-2" data-equipment-area-bulk>
                @csrf
                <x-ui.field name="set_area" :label="__('service::field.equipment_area')" />
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.area_set_ticked') }}</x-ui.button>
            </form>
        @endif
    @endcan

    <section data-boxed data-equipment-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($equipment as $e)
                <li class="flex flex-wrap items-start justify-between gap-2 py-2" data-equipment="{{ $e->id }}">
                    <div>
                        @can('service.field.manage')<input type="checkbox" form="equipment-area" name="ids[]" value="{{ $e->id }}" class="size-4" aria-label="{{ $e->tagNo() }}"> @endcan
                        <a class="font-mono text-xs text-(--color-link) underline" href="{{ route('service.equipment.tag', ['equipment' => $e->id]) }}" target="_blank" data-equipment-tag>{{ $e->tagNo() }}</a>
                        <a class="font-semibold text-(--color-link) underline" href="{{ route('service.equipment.show', ['equipment' => $e->id]) }}" data-equipment-open>{{ $e->name }}</a> {{ trim($e->brand.' '.$e->model) }} @if ($e->serial_no) · <span class="font-mono">{{ $e->serial_no }}</span> @endif
                        @if ($e->criticality === 'critical')<x-ui.badge tone="danger" data-critical-row>{{ __('service::field.criticality_is.critical') }}</x-ui.badge>@endif
                        @if ($e->openDowntime)<x-ui.badge tone="danger" data-down-row>{{ __('service::field.equipment_down_since', ['date' => $e->openDowntime->down_at->format('d/m/Y H:i')]) }}</x-ui.badge>@endif
                        @if (! $e->is_active)
                            <x-ui.badge tone="draft">{{ __('service::field.bulletin_is_off') }}</x-ui.badge>
                            @if ($e->retired_on)<span class="text-xs" data-retired-row>{{ __('service::field.retired_is', ['date' => $e->retired_on->format('d/m/Y')]) }} — {{ $e->retire_reason }}</span>@endif
                        @elseif ($e->isDue())
                            <x-ui.badge tone="danger">{{ __('service::field.equipment_overdue') }}</x-ui.badge>
                        @elseif ($e->isDue($days))
                            <x-ui.badge tone="pending">{{ __('service::field.equipment_due_soon') }}</x-ui.badge>
                        @endif
                        @if ($e->underContract())
                            <a href="{{ route('service.contract.show', ['contract' => $e->contract_id]) }}" data-equipment-contract><x-ui.badge tone="success">{{ __('service::field.equipment_under_contract', ['no' => $e->contract->document_no]) }}</x-ui.badge></a>
                        @endif
                        @if ($e->underWarranty())
                            <x-ui.badge tone="info" data-equipment-warranty>{{ __('service::field.equipment_in_warranty', ['date' => $e->warranty_until->format('d/m/Y')]) }}</x-ui.badge>
                        @endif
                        <div class="text-xs text-(--color-ink-muted)">{{ $e->customer_name }} {{ $e->customer_phone }} @if ($e->location) · {{ $e->location }} @endif @if ($e->area) · {{ $e->area }} @endif</div>
                        <div class="text-xs" data-equipment-jobs>{{ __('service::field.equipment_jobs', ['n' => $e->jobs_count, 'last' => $e->jobs_max_received_at ? \Illuminate\Support\Carbon::parse($e->jobs_max_received_at)->format('d/m/Y') : '—']) }}</div>
                        <div class="text-xs">{{ __('service::field.equipment_dates', ['last' => $e->last_service_on?->format('d/m/Y') ?? '—', 'next' => $e->next_service_on?->format('d/m/Y') ?? '—']) }}</div>
                    </div>
                    @can('service.field.manage')
                        <div class="flex gap-2">
                            @if ($e->is_active)
                                @can('create', \App\Modules\Service\Models\JobCard::class)
                                    <x-ui.button tone="secondary" icon="plus" :href="route('service.job.create', ['equipment_id' => $e->id, 'name' => $e->customer_name, 'phone' => $e->customer_phone, 'brand' => $e->brand, 'model' => $e->model])" data-equipment-job>{{ __('service::field.equipment_open_job') }}</x-ui.button>
                                @endcan
                            @endif
                            @if ($e->is_active)
                                <form method="POST" action="{{ route('service.equipment.serviced', ['equipment' => $e->id]) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.equipment_serviced') }}</x-ui.button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('service.equipment.toggle', ['equipment' => $e->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ $e->is_active ? __('service::field.bulletin_off') : __('service::field.bulletin_on') }}</x-ui.button>
                            </form>
                        </div>
                    @endcan
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$equipment" />
        <div class="mt-3">{{ $equipment->links() }}</div>
    </section>
</x-layouts.app>
