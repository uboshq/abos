{{-- ⭐ সার্ভিসের ফাঁক ২৪৭ — টেকনিশিয়ানের দিনের কাগজ ([[OpsReportController::daySheet()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.day_sheet') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.day_sheet')" :subtitle="$day->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2" data-day-sheet-filter>
        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium">{{ __('service::field.day_sheet_date') }}</span>
            <x-ui.date name="date" :value="$day->toDateString()" />
        </label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    {{-- ⭐ ফাঁক ২৮০ — দিনের হাতবদল: একজনের রওনা-না-দেওয়া সব ভিজিট আরেকজনকে --}}
    @can('service.field.manage')
        @if (count($everyone) > 1)
            <form method="POST" action="{{ route('service.field.handover.store') }}" class="print-hide mb-4 flex flex-wrap items-end gap-2" data-day-handover>
                @csrf
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                <x-ui.select name="from_technician_id" :label="__('service::field.handover_from')" :options="$everyone" placeholder="—" required />
                <x-ui.select name="to_technician_id" :label="__('service::field.handover_to')" :options="$everyone" placeholder="—" required />
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.handover_go') }}</x-ui.button>
            </form>
        @endif
    @endcan

    @forelse ($sheets as $sheet)
        <section data-boxed data-day-sheet="{{ $sheet['technician']->id }}" class="mb-4 break-inside-avoid rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ $sheet['technician']->name() }} · {{ __('service::field.day_sheet_count', ['n' => $sheet['visits']->count()]) }}</h2>
            <table class="ui-list w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.stop_no') }}</th><th class="text-start">{{ __('service::field.day_sheet_time') }}</th><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.customer') }}</th><th class="text-start">{{ __('service::field.customer_phone') }}</th><th class="text-start">{{ __('service::field.address') }}</th><th class="text-start">{{ __('service::field.day_sheet_purpose') }}</th></tr></thead>
                <tbody>
                    @foreach ($sheet['visits'] as $v)
                        <tr class="border-t border-(--color-border)" data-day-sheet-visit="{{ $v->id }}">
                            <td class="tabular-nums" data-stop-no="{{ $v->stop_no }}">
                                @can('create', \App\Modules\Service\Models\FieldVisit::class)
                                    @if ($v->isOpen())
                                        <form method="POST" action="{{ route('service.field.stop', ['visit' => $v->id]) }}" class="print-hide flex items-end gap-1">
                                            @csrf
                                            <div class="w-16"><x-ui.field name="stop_no" :id="'stop-'.$v->id" type="number" min="1" max="50" :label="__('service::field.stop_no')" :value="$v->stop_no" /></div>
                                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.stop_save') }}</x-ui.button>
                                        </form>
                                    @endif
                                @endcan
                                <span>{{ $v->stop_no ?? '—' }}</span>
                            </td>
                            <td class="tabular-nums" data-arrival-window>{{ $v->arrivalWindow() ?? $v->scheduled_at->format('H:i') }}</td>
                            <td><a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $v->id]) }}">{{ $v->job?->document_no }}</a></td>
                            <td>{{ $v->job?->customer_name }}</td>
                            <td>{{ $v->contact_phone ?: $v->job?->customer_phone }}</td>
                            <td>{{ $v->address }}</td>
                            <td>{{ $v->purpose }} @if ($v->lacksSkill())<x-ui.badge tone="danger" data-skill-gap>{{ __('service::field.visit_skill_gap', ['type' => __('service::field.device_type_is.'.$v->job->device_type)]) }}</x-ui.badge>@endif
                                {{-- ⭐ ফাঁক ৩৬৫ — খুব জরুরি যন্ত্র, ঢোকার কথা, অফিসের টীকা: বের হওয়ার আগেই টেকনিশিয়ানের হাতে --}}
                                @if ($v->job?->equipment?->criticality === 'critical')<x-ui.badge tone="danger" data-day-sheet-critical>{{ __('service::field.criticality_is.critical') }}</x-ui.badge>@endif
                                @if ($v->job?->equipment?->access_note)<span class="block text-xs" data-day-sheet-access>{{ __('service::field.equipment_access_note') }}: {{ $v->job->equipment->access_note }}</span>@endif
                                @if ($v->internal_note)<span class="block text-xs" data-day-sheet-note>{{ __('service::field.internal_note') }}: {{ $v->internal_note }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
                {{-- ⭐ ফাঁক ২৯৯ — দিনের যোগফল: ভিজিটের সময়, শেষ কয়টা, কিমি আর পথের খরচ --}}
                <tfoot><tr class="border-t border-(--color-border) font-semibold" data-day-sheet-total>
                    <td colspan="7">{{ __('service::field.day_sheet_total', [
                        'minutes' => (int) $sheet['visits']->sum('duration_minutes'),
                        'done' => $sheet['visits']->where('state', \App\Modules\Service\Models\FieldVisit::DONE)->count(),
                        'all' => $sheet['visits']->count(),
                        'km' => (string) $sheet['visits']->reduce(fn (string $s, $v) => bcadd($s, (string) ($v->travel_km ?? '0'), 1), '0'),
                        'cost' => \App\Core\Support\Money::format((string) $sheet['visits']->reduce(fn (string $s, $v) => bcadd($s, (string) ($v->trip_expense ?? '0'), 4), '0')),
                    ]) }}</td>
                </tr></tfoot>
            </table>
            <x-ui.list-totals :rows="$sheet['visits']" />
            {{-- ⭐ ফাঁক ৩৩১ — সহকারী হিসেবে --}}
            @if ($sheet['helping']->isNotEmpty())
                <div class="mt-3 text-sm" data-day-sheet-helping>
                    <span class="font-medium">{{ __('service::field.day_sheet_helping') }}:</span>
                    <ul class="mt-1">
                        @foreach ($sheet['helping'] as $h)
                            <li data-day-sheet-help="{{ $h->id }}">{{ $h->arrivalWindow() ?? $h->scheduled_at->format('H:i') }} ·
                                <a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $h->id]) }}">{{ $h->job?->document_no }}</a> ·
                                {{ $h->address }} · {{ __('service::field.day_sheet_lead', ['name' => $h->technician?->name() ?? '—']) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            {{-- ⭐ ফাঁক ৩০৮ — ভ্যানে তোলার যন্ত্রাংশ --}}
            @if (($loads[$sheet['technician']->id] ?? collect())->isNotEmpty())
                <div class="mt-3 text-sm" data-van-load>
                    <span class="font-medium">{{ __('service::field.van_load') }}:</span>
                    {{ $loads[$sheet['technician']->id]->map(fn ($p) => $p['name'].' × '.$p['qty'])->implode(' · ') }}
                </div>
            @endif
        </section>
    @empty
        <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
    @endforelse
</x-layouts.app>
