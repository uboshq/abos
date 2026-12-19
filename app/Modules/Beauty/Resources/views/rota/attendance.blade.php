{{-- ⭐ বিউটি — রোস্টার বনাম হাজিরা ([[RotaAttendanceController]], [[RotaAttendance]]): প্রতিটা শিফটের পাশে HR-এর হাজিরা — দেরি, আসেননি, ছুটি, লেখা হয়নি (§13-58) --}}
@php
    $tones = ['ok' => 'success', 'late' => 'pending', 'absent' => 'danger', 'leave' => 'info', 'holiday' => 'info', 'missing' => 'draft', 'no_hr' => 'draft'];
    $columns = [
        ['key' => 'date', 'label' => __('beauty::rota.att.date'), 'width' => '8rem', 'render' => fn ($r) => \Carbon\CarbonImmutable::parse($r->date)->format('d/m/Y')],
        ['key' => 'name', 'label' => __('beauty::rota.att.person'), 'width' => '12rem'],
        ['key' => 'shift', 'label' => __('beauty::rota.att.shift'), 'width' => '8rem', 'render' => fn ($r) => $r->start.'–'.$r->end],
        ['key' => 'outcome', 'label' => __('beauty::rota.att.outcome'), 'width' => '10rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $tones[$r->outcome] ?? 'draft', 'text' => __('beauty::rota.att.outcomes.'.$r->outcome)])],
        ['key' => 'in', 'label' => __('beauty::rota.att.in'), 'width' => '6rem', 'render' => fn ($r) => $r->in ?? '—'],
        ['key' => 'out', 'label' => __('beauty::rota.att.out'), 'width' => '6rem', 'render' => fn ($r) => $r->out ?? '—'],
        ['key' => 'late_minutes', 'label' => __('beauty::rota.att.late'), 'width' => '7rem', 'numeric' => true, 'render' => fn ($r) => $r->late_minutes ?: '—'],
    ];
    $totals = [];
    foreach (['late' => 'bad', 'absent' => 'bad', 'missing' => 'ink'] as $k => $tone) {
        $totals[] = ['label' => __('beauty::rota.att.outcomes.'.$k), 'value' => (string) ($counts[$k] ?? 0), 'tone' => $tone];
    }
    $totals[] = ['label' => __('beauty::rota.att.late_total'), 'value' => (string) $lateMinutes, 'tone' => 'ink'];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::rota.att.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::rota.att.title')" :subtitle="($branches[$branch] ?? '').' · '.$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-rota-attendance-filter>
        <x-ui.select name="branch" :label="__('beauty::rota.att.branch')" :options="$branches" :selected="$branch" />
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::rota.att.from') }}</span>
            <input type="date" name="from" value="{{ $from->toDateString() }}" max="{{ $today->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('beauty::rota.att.to') }}</span>
            <input type="date" name="to" value="{{ $to->toDateString() }}" max="{{ $today->toDateString() }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm"></label>
        <x-ui.select name="outcome" :label="__('beauty::rota.att.outcome')" :selected="$outcome" :placeholder="__('beauty::rota.att.all')"
            :options="collect(\App\Modules\Beauty\Rota\RotaAttendance::OUTCOMES)->mapWithKeys(fn ($o) => [$o => __('beauty::rota.att.outcomes.'.$o)])->all()" />
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::rota.att.show') }}</x-ui.button>
    </form>
    <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('beauty::rota.att.hint', ['grace' => \App\Modules\Beauty\Rota\RotaAttendance::GRACE_MINUTES]) }}</p>

    <div data-boxed data-rota-attendance class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::rota.att.title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :filter="false" />
        <x-ui.table :empty="__('beauty::rota.att.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::rotaShift($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="$totals" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
