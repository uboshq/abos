{{-- ⭐ সার্ভিসের ফাঁক ১৪৮ — যন্ত্রপাতির খাতা ([[ToolController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.tools') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.tools')" :subtitle="__('service::field.tools_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <form method="POST" action="{{ route('service.tool.store') }}" data-tool-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        @csrf
        <x-ui.field name="code" :label="__('service::field.tool_code')" required />
        <x-ui.field name="name" :label="__('service::field.tool_name')" required />
        <x-ui.field name="note" :label="__('service::field.note')" />
        <x-ui.field name="calibration_months" type="number" min="1" max="60" :label="__('service::field.tool_calibration_months')" />
        <div class="flex items-end"><x-ui.button type="submit">{{ __('service::field.tool_add') }}</x-ui.button></div>
    </form>

    {{-- ⭐ ফাঁক ২৬৭ --}}
    <form method="GET" class="mb-3 flex items-center gap-2 text-sm" data-tool-filter>
        <label class="flex min-h-(--spacing-touch) items-center gap-2"><input type="checkbox" name="late" value="1" class="size-4" @checked($late)> {{ __('service::field.tool_late_only', ['d' => $loanDays]) }}</label>
        <label class="flex min-h-(--spacing-touch) items-center gap-2" data-tool-calibration-filter><input type="checkbox" name="calibration" value="1" class="size-4" @checked($calibration)> {{ __('service::field.tool_calibration_only') }}</label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="download" :href="route('service.tool.export', array_filter(['late' => $late ? 1 : null, 'calibration' => $calibration ? 1 : null]))" data-tool-export>{{ __('service::field.export_csv') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="download" :href="route('service.tool.calibrations_csv')" data-tool-cal-export>{{ __('service::field.tool_cal_export') }}</x-ui.button>{{-- ⭐ ফাঁক ৩৩৩ --}}
    </form>

    <section data-boxed data-tool-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($tools as $t)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-tool="{{ $t->code }}">
                    <div>
                        <a href="{{ route('service.tool.show', ['tool' => $t->id]) }}" class="font-mono font-semibold underline" data-tool-open>{{ $t->code }}</a> · {{ $t->name }}
                        @if ($t->openLoan)
                            @if ($t->openLoan->out_at->lt(now()->subDays($loanDays)))<x-ui.badge tone="danger" data-tool-late>{{ __('service::field.tool_late', ['d' => $loanDays]) }}</x-ui.badge>@endif
                            <x-ui.badge tone="pending">{{ __('service::field.tool_with', ['name' => $t->openLoan->technician?->name() ?? '—', 'days' => (int) $t->openLoan->out_at->diffInDays(now())]) }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="success">{{ __('service::field.tool_free') }}</x-ui.badge>
                        @endif
                        @if ($t->damaged_count > 0)<x-ui.badge tone="danger" data-tool-damaged-count>{{ __('service::field.tool_damaged_count', ['n' => $t->damaged_count, 'all' => $t->loans_count]) }}</x-ui.badge>@endif
                        @if ($t->note) <div class="text-xs text-(--color-ink-muted)">{{ $t->note }}</div> @endif
                        {{-- ⭐ ফাঁক ৩২৫ — বাদ দেওয়া যন্ত্র --}}
                        @if (! $t->is_active && $t->retired_on)
                            <div class="text-xs" data-tool-retired><x-ui.badge tone="draft">{{ __('service::field.tool_retired', ['date' => $t->retired_on->format('d/m/Y')]) }}</x-ui.badge> {{ $t->retired_reason }}</div>
                        @endif
                        {{-- ⭐ ফাঁক ২৬৬ — ক্যালিব্রেশন --}}
                        @if ($t->calibration_due)
                            <div class="text-xs" data-tool-calibration="{{ $t->calibrationState() ?? 'ok' }}">{{ __('service::field.tool_calibration_due', ['date' => $t->calibration_due->format('d/m/Y')]) }}
                                @if ($t->calibrationState() === 'overdue')<x-ui.badge tone="danger">{{ __('service::field.tool_calibration_overdue') }}</x-ui.badge>@elseif ($t->calibrationState() === 'soon')<x-ui.badge tone="pending">{{ __('service::field.tool_calibration_soon') }}</x-ui.badge>@endif
                            </div>
                            <form method="POST" action="{{ route('service.tool.calibrated', ['tool' => $t->id]) }}" class="mt-1 flex flex-wrap items-end gap-2" data-tool-calibrate>
                                @csrf
                                {{-- ⭐ ফাঁক ৩২৩ — ল্যাব আর সনদ নম্বর খাতায় --}}
                                <x-ui.field name="lab" :id="'cal-lab-'.$t->id" :label="__('service::field.tool_cal_lab')" />
                                <x-ui.field name="cert_no" :id="'cal-cert-'.$t->id" :label="__('service::field.tool_cal_cert')" />
                                <x-ui.field name="cal_note" :id="'cal-note-'.$t->id" :label="__('service::field.note')" />
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.tool_calibrated') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                    @if ($t->openLoan)
                        <form method="POST" action="{{ route('service.tool.back', ['tool' => $t->id]) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <x-ui.field name="back_note" :id="'back-note-'.$t->id" :label="__('service::field.note')" />
                            <label class="flex min-h-(--spacing-touch) items-center gap-2"><input type="checkbox" name="damaged" value="1" class="size-4"> {{ __('service::field.tool_damaged') }}</label>
                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.tool_take_back') }}</x-ui.button>
                        </form>
                    @elseif ($t->is_active)
                        <div class="flex flex-col gap-2">
                            <form method="POST" action="{{ route('service.tool.lend', ['tool' => $t->id]) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <x-ui.select name="technician_id" :id="'tech-'.$t->id" :label="__('service::field.technician')" :options="$technicians" placeholder="—" required />
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.tool_lend') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('service.tool.retire', ['tool' => $t->id]) }}" class="flex flex-wrap items-end gap-2" data-tool-retire>
                                @csrf
                                <x-ui.field name="retired_reason" :id="'retire-'.$t->id" :label="__('service::field.tool_retire_reason')" required />
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.tool_retire') }}</x-ui.button>
                            </form>
                        </div>
                    @endif
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$tools" />
        <div class="mt-3">{{ $tools->links() }}</div>
    </section>
</x-layouts.app>
