{{-- ⭐ সার্ভিসের ফাঁক ২৫৯ — একটা যন্ত্রের পাতা আর সার্ভিসের ইতিহাস ([[EquipmentController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $equipment->tagNo() }} · {{ $equipment->name }}</x-slot:title>

    <x-ui.page-header :title="$equipment->tagNo().' · '.$equipment->name" :subtitle="trim($equipment->brand.' '.$equipment->model.' '.$equipment->serial_no)" />

    <section data-boxed data-equipment-detail class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
            <dt class="text-(--color-ink-muted)">{{ __('service::field.customer') }}</dt><dd>{{ $equipment->customer_name }} {{ $equipment->customer_phone }}
                <a class="text-(--color-link) underline" href="{{ route('service.equipment.history_pdf', ['equipment' => $equipment->id]) }}" target="_blank" data-history-pdf>{{ __('service::field.equipment_history_pdf') }}</a> ·
                <a class="text-(--color-link) underline" href="{{ route('service.equipment.site', $equipment->customer_phone ? ['phone' => $equipment->customer_phone] : ['name' => $equipment->customer_name]) }}" data-site-link>{{ __('service::field.site_report') }}</a></dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_location') }}</dt><dd>{{ $equipment->location ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_installed') }}</dt><dd>{{ $equipment->installed_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_interval') }}</dt><dd>{{ $equipment->interval_months ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_csv.last_service_on') }}</dt><dd>{{ $equipment->last_service_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_csv.next_service_on') }}</dt><dd>{{ $equipment->next_service_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_warranty_until') }}</dt><dd>{{ $equipment->warranty_until?->format('d/m/Y') ?? '—' }}</dd>
            {{-- ⭐ ফাঁক ২৯১ — নির্ভরযোগ্যতা --}}
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_mtbf') }}</dt><dd data-equipment-mtbf>{{ $reliability['mtbf_days'] === null ? '—' : __('service::field.days_n', ['n' => $reliability['mtbf_days']]) }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_mttr') }}</dt><dd data-equipment-mttr>{{ $reliability['mttr_hours'] === null ? '—' : __('service::field.hours_n', ['n' => $reliability['mttr_hours']]) }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('service::field.equipment_contract') }}</dt>
            <dd>@if ($equipment->contract)<a class="text-(--color-link) underline" href="{{ route('service.contract.show', ['contract' => $equipment->contract_id]) }}">{{ $equipment->contract->document_no }}</a>@else — @endif</dd>
        </dl>
        @if ($equipment->note)<p class="mt-2">{{ $equipment->note }}</p>@endif
        @if ($equipment->checklist)<p class="mt-2 whitespace-pre-line" data-equipment-checklist><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_checklist') }}:</span>
{{ $equipment->checklist }}</p>@endif
        {{-- ⭐ ফাঁক ৩০৫ — সামনের সার্ভিসের সূচি --}}
        @if ($equipment->upcoming() !== [])
            <p class="mt-2" data-equipment-upcoming><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_upcoming') }}:</span>
                {{ collect($equipment->upcoming())->map(fn ($d) => $d->format('d/m/Y'))->implode(' · ') }}</p>
        @endif
        {{-- ⭐ ফাঁক ৩৩০ — বড় যন্ত্র আর ভেতরের যন্ত্র --}}
        @if ($equipment->parent)<p class="mt-2" data-equipment-parent><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_parent') }}:</span> <a class="text-(--color-link) underline" href="{{ route('service.equipment.show', ['equipment' => $equipment->parent_id]) }}">{{ $equipment->parent->tagNo() }} · {{ $equipment->parent->name }}</a></p>@endif
        @if ($children->isNotEmpty())
            <p class="mt-2" data-equipment-children><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_children') }}:</span>
                @foreach ($children as $ch)<a class="text-(--color-link) underline" href="{{ route('service.equipment.show', ['equipment' => $ch->id]) }}">{{ $ch->tagNo() }} · {{ $ch->name }}</a>@if (! $ch->is_active) <x-ui.badge tone="draft">{{ __('service::field.bulletin_is_off') }}</x-ui.badge>@endif @if (! $loop->last) · @endif @endforeach</p>
        @endif
        <p class="mt-2" data-equipment-criticality><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_criticality') }}:</span> <x-ui.badge :tone="($equipment->criticality ?? 'normal') === 'critical' ? 'danger' : 'info'">{{ __('service::field.criticality_is.'.($equipment->criticality ?? 'normal')) }}</x-ui.badge></p>
        @if ($equipment->preferredTechnician)<p class="mt-2" data-equipment-preferred><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_preferred_tech') }}:</span> {{ $equipment->preferredTechnician->name() }}</p>@endif
        @if ($equipment->access_note)<p class="mt-2" data-equipment-access><span class="text-(--color-ink-muted)">{{ __('service::field.equipment_access_note') }}:</span> {{ $equipment->access_note }}</p>@endif
        @if ($equipment->manual_url)<p class="mt-2"><a class="text-(--color-link) underline" href="{{ $equipment->manual_url }}" target="_blank" rel="noopener noreferrer" data-equipment-manual>{{ __('service::field.equipment_manual') }}</a></p>@endif
        {{-- ⭐ ফাঁক ৩৩৯ — বন্ধ / চালু --}}
        @php($downNow = $downtimes->first(fn ($d) => $d->up_at === null))
        <div class="mt-2" data-equipment-downtime>
            @if ($downNow)
                <x-ui.badge tone="danger" data-equipment-down>{{ __('service::field.equipment_down_since', ['date' => $downNow->down_at->format('d/m/Y H:i')]) }}</x-ui.badge> {{ $downNow->note }}
            @endif
            @can('service.field.manage')
                @if ($downNow)
                    <form method="POST" action="{{ route('service.equipment.up', ['equipment' => $equipment->id]) }}" class="mt-2">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.equipment_up') }}</x-ui.button>
                    </form>
                @elseif ($equipment->is_active)
                    <form method="POST" action="{{ route('service.equipment.down', ['equipment' => $equipment->id]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.field name="down_note" :label="__('service::field.equipment_down_note')" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.equipment_down') }}</x-ui.button>
                    </form>
                @endif
            @endcan
            @if ($downtimes->isNotEmpty())
                <ul class="mt-2 text-xs" data-equipment-downtimes>
                    @foreach ($downtimes as $d)
                        <li>{{ $d->down_at->format('d/m/Y H:i') }} – {{ $d->up_at?->format('d/m/Y H:i') ?? __('service::field.equipment_still_down') }} · {{ __('service::field.hours_n', ['n' => $d->hours()]) }} · {{ $d->note }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
        {{-- ⭐ ফাঁক ৩৬২ — এই যন্ত্রের পরামর্শ --}}
        @if ($recommendations->isNotEmpty())
            <div class="mt-2" data-equipment-recommendations>
                <span class="text-(--color-ink-muted)">{{ __('service::field.recommendations') }}:</span>
                <ul class="mt-1 text-xs">
                    @foreach ($recommendations as $rec)
                        <li data-equipment-rec="{{ $rec->id }}">{{ $rec->created_at?->format('d/m/Y') }} · {{ $rec->work }} · {{ $rec->est_amount === null ? '—' : \App\Core\Support\Money::format((string) $rec->est_amount) }} · {{ $rec->technician?->name() ?? '—' }}
                            <x-ui.badge :tone="$rec->state === 'won' ? 'success' : ($rec->state === 'declined' ? 'draft' : 'info')">{{ __('service::field.rec_state_is.'.$rec->state) }}</x-ui.badge></li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{-- ⭐ ফাঁক ২৬৪ — বাতিল --}}
        @if ($equipment->retired_on)
            <p class="mt-2" data-equipment-retired><x-ui.badge tone="draft">{{ __('service::field.retired_is', ['date' => $equipment->retired_on->format('d/m/Y')]) }}</x-ui.badge> {{ $equipment->retire_reason }}</p>
        @elseif ($equipment->is_active)
            @can('service.field.manage')
                <details class="mt-2">
                    <summary class="cursor-pointer">{{ __('service::field.retire') }}</summary>
                    <form method="POST" action="{{ route('service.equipment.retire', ['equipment' => $equipment->id]) }}" data-retire-form class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="flex flex-col gap-1"><span class="font-medium">{{ __('service::field.retired_on') }}</span><x-ui.date name="retired_on" :value="today()->toDateString()" required /></label>
                        <x-ui.field name="retire_reason" :label="__('service::field.retire_reason')" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.retire') }}</x-ui.button>
                    </form>
                </details>
            @endcan
        @endif
        {{-- ⭐ ফাঁক ২৮৬ — খুঁটিনাটি ঠিক করা (ঠিকানা/মালিক বদলায় নিচের "সরানো" দিয়ে) --}}
        @can('service.field.manage')
            <details class="mt-2" data-equipment-edit>
                <summary class="cursor-pointer">{{ __('service::field.equipment_edit') }}</summary>
                <form method="POST" action="{{ route('service.equipment.update', ['equipment' => $equipment->id]) }}" class="mt-2 grid gap-3 sm:grid-cols-4">
                    @csrf
                    @method('PUT')
                    <x-ui.field name="name" :label="__('service::field.equipment_name')" :value="$equipment->name" required />
                    <x-ui.field name="brand" :label="__('service::field.brand')" :value="$equipment->brand" />
                    <x-ui.field name="model" :label="__('service::field.model')" :value="$equipment->model" />
                    <x-ui.field name="serial_no" :label="__('service::field.serial_no')" :value="$equipment->serial_no" />
                    <x-ui.field name="area" :label="__('service::field.equipment_area')" :value="$equipment->area" />
                    <x-ui.field name="interval_months" type="number" min="1" max="120" :label="__('service::field.equipment_interval')" :value="$equipment->interval_months" />
                    <x-ui.field name="interval_reading" inputmode="decimal" :label="__('service::field.equipment_interval_reading')" :value="$equipment->interval_reading" />
                    <label class="flex flex-col gap-1">
                        <span class="text-sm font-medium">{{ __('service::field.equipment_warranty_until') }}</span>
                        <x-ui.date name="warranty_until" :value="$equipment->warranty_until?->toDateString()" />
                    </label>
                    <x-ui.select name="contract_id" :label="__('service::field.equipment_contract')" :options="$contracts" :selected="$equipment->contract_id" placeholder="—" />
                    <x-ui.field name="note" :label="__('service::field.note')" :value="$equipment->note" />
                    <x-ui.field name="manual_url" type="url" :label="__('service::field.equipment_manual')" :value="$equipment->manual_url" />
                    <x-ui.field name="access_note" :label="__('service::field.equipment_access_note')" :value="$equipment->access_note" />
                    <x-ui.select name="criticality" :label="__('service::field.equipment_criticality')" :selected="$equipment->criticality ?? 'normal'" :options="collect(\App\Modules\Service\Models\Equipment::CRITICALITY)->mapWithKeys(fn ($c) => [$c => __('service::field.criticality_is.'.$c)])->all()" />{{-- ⭐ ফাঁক ৩৫১ --}}
                    <x-ui.select name="preferred_technician_id" :label="__('service::field.equipment_preferred_tech')" :options="$technicians" :selected="$equipment->preferred_technician_id" placeholder="—" />{{-- ⭐ ফাঁক ৩৫৯ --}}
                    <x-ui.select name="parent_id" :label="__('service::field.equipment_parent')" :options="$parentChoices" :selected="$equipment->parent_id" placeholder="—" />
                    <label class="flex flex-col gap-1 sm:col-span-4">
                        <span class="text-sm font-medium">{{ __('service::field.equipment_checklist') }}</span>
                        <textarea name="checklist" rows="3" maxlength="2000" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ $equipment->checklist }}</textarea>
                    </label>
                    <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.stop_save') }}</x-ui.button></div>
                </form>
            </details>
        @endcan
    </section>

    {{-- ⭐ ফাঁক ২৬৫ — সরানো বা হাতবদল --}}
    <section data-boxed data-equipment-moves class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.equipment_moves') }}</h2>
        @can('service.field.manage')
            @if ($equipment->is_active)
                <form method="POST" action="{{ route('service.equipment.move', ['equipment' => $equipment->id]) }}" data-move-form class="mb-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('service::field.moved_on') }}</span><x-ui.date name="moved_on" :value="today()->toDateString()" required /></label>
                    <x-ui.field name="to_customer" :label="__('service::field.move_to_customer')" :value="$equipment->customer_name" required />
                    <x-ui.field name="to_phone" :label="__('service::field.customer_phone')" :value="$equipment->customer_phone" />
                    <x-ui.field name="to_location" :label="__('service::field.move_to_location')" />
                    <x-ui.field name="move_note" :label="__('service::field.note')" />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.move_go') }}</x-ui.button>
                </form>
            @endif
        @endcan
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.moved_on') }}</th><th class="text-start">{{ __('service::field.move_from') }}</th><th class="text-start">{{ __('service::field.move_to_was') }}</th><th class="text-start">{{ __('service::field.note') }}</th></tr></thead>
            <tbody>
                @forelse ($moves as $mv)
                    <tr class="border-t border-(--color-border)" data-equipment-move="{{ $mv->id }}"><td>{{ $mv->moved_on->format('d/m/Y') }}</td><td>{{ $mv->from_customer }} {{ $mv->from_location }}</td><td>{{ $mv->to_customer }} {{ $mv->to_location }}</td><td>{{ $mv->note }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$moves" />
    </section>

    {{-- ⭐ ফাঁক ২৬২ — সার্ভিসের খাতা --}}
    <section data-boxed data-equipment-services class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.equipment_services') }}</h2>
        @can('service.field.manage')
            @if ($equipment->is_active)
                <form method="POST" action="{{ route('service.equipment.serviced', ['equipment' => $equipment->id]) }}" data-service-form class="mb-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <x-ui.field name="service_note" :label="__('service::field.equipment_service_note')" />
                    <x-ui.field name="service_reading" inputmode="decimal" :label="__('service::field.reading')" />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.equipment_serviced') }}</x-ui.button>
                </form>
            @endif
        @endcan
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.equipment_service_on') }}</th><th class="text-start">{{ __('service::field.equipment_service_due') }}</th><th class="text-end">{{ __('service::field.reading') }}</th><th class="text-start">{{ __('service::field.equipment_service_by') }}</th><th class="text-start">{{ __('service::field.equipment_service_note') }}</th></tr></thead>
            <tbody>
                @forelse ($services as $sv)
                    <tr class="border-t border-(--color-border)" data-equipment-service="{{ $sv->id }}">
                        <td>{{ $sv->done_on->format('d/m/Y') }}</td>
                        <td>{{ $sv->was_due_on?->format('d/m/Y') ?? '—' }} @if ($sv->onTime() === false)<x-ui.badge tone="danger">{{ __('service::field.equipment_service_late') }}</x-ui.badge>@endif</td>
                        <td class="text-end tabular-nums">{{ $sv->reading ?? '—' }}</td>
                        <td>{{ $sv->doer?->name ?? '—' }}</td>
                        <td>{{ $sv->note }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$services" />
    </section>

    {{-- ⭐ ফাঁক ২৬১ — মিটারের রিডিং --}}
    <section data-boxed data-equipment-readings class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.readings') }} @if ($equipment->meter_unit)({{ $equipment->meter_unit }})@endif</h2>
        {{-- ⭐ ফাঁক ২৬৩ — মিটার ধরে বাকি --}}
        @if (($left = $equipment->meterLeft()) !== null)
            <p class="mb-2" data-meter-left="{{ $left }}">{{ __('service::field.equipment_interval_reading') }}: {{ $equipment->interval_reading }} ·
                @if (bccomp($left, '0', 2) <= 0)<x-ui.badge tone="danger">{{ __('service::field.meter_due') }}</x-ui.badge>@else {{ __('service::field.meter_left', ['n' => $left]) }}@endif</p>
        @endif
        @can('service.field.manage')
            <form method="POST" action="{{ route('service.equipment.reading', ['equipment' => $equipment->id]) }}" data-reading-form class="mb-3 flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="reading" inputmode="decimal" :label="__('service::field.reading')" required />
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('service::field.read_on') }}</span><x-ui.date name="read_on" :value="old('read_on', today()->toDateString())" required /></label>
                @if (! $equipment->meter_unit)<x-ui.field name="meter_unit" :label="__('service::field.meter_unit')" />@endif
                <x-ui.field name="note" :label="__('service::field.note')" />
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.reading_add') }}</x-ui.button>
            </form>
        @endcan
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.read_on') }}</th><th class="text-end">{{ __('service::field.reading') }}</th><th class="text-start">{{ __('service::field.note') }}</th></tr></thead>
            <tbody>
                @forelse ($readings as $r)
                    <tr class="border-t border-(--color-border)" data-reading="{{ $r->id }}"><td>{{ $r->read_on->format('d/m/Y') }}</td><td class="text-end tabular-nums">{{ $r->reading }}</td><td>{{ $r->note }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$readings" />
    </section>

    {{-- ⭐ ফাঁক ২৯৫ — বসানো যন্ত্রাংশ --}}
    @if ($parts->isNotEmpty())
        <section data-boxed data-equipment-parts class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('service::field.equipment_parts') }}</h2>
            <table class="ui-list w-full">
                <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.equipment_received') }}</th><th class="text-start">{{ __('service::field.equipment_part') }}</th><th class="text-start">{{ __('service::field.serial_no') }}</th><th class="text-end">{{ __('service::field.qty') }}</th></tr></thead>
                <tbody>
                    @foreach ($parts as $p)
                        <tr class="border-t border-(--color-border)" data-equipment-part>
                            <td>@if ($p->jobCard)<a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $p->job_card_id]) }}">{{ $p->jobCard->document_no }}</a>@else — @endif</td>
                            <td>{{ $p->jobCard?->received_at?->format('d/m/Y') }}</td>
                            <td>{{ $p->description }}</td>
                            <td>{{ $p->part_serial ?? '—' }}</td>
                            <td class="text-end tabular-nums">{{ rtrim(rtrim((string) $p->used_qty, '0'), '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="$parts" />
        </section>
    @endif

    <section data-boxed data-equipment-history class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.equipment_history') }}</h2>
        <table class="ui-list w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.equipment_received') }}</th><th class="text-start">{{ __('service::field.status') }}</th><th class="text-start">{{ __('service::field.equipment_problem') }}</th></tr></thead>
            <tbody>
                @forelse ($jobs as $j)
                    <tr class="border-t border-(--color-border)" data-equipment-job="{{ $j->id }}"><td><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a></td><td>{{ $j->received_at?->format('d/m/Y') }}</td><td>{{ __('service::field.state_is.'.$j->status) }}</td><td>{{ \Illuminate\Support\Str::limit((string) $j->problem, 80) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$jobs" />
        <div class="mt-3">{{ $jobs->links() }}</div>
    </section>
</x-layouts.app>
