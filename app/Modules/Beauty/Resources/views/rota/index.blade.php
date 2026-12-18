{{-- ⭐ বিউটি রোস্টার — শাখার সপ্তাহ, কর্মী × দিন ([[RotaController::index()]]); ঘরে চাপলে নিচের ফর্মে সেই কর্মী আর দিন বসে --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $hours = fn (int $m) => intdiv($m, 60).':'.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::rota.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::rota.title').' · '.($branches[$branchId] ?? '')" :subtitle="__('beauty::rota.week_of', ['date' => $monday->format('d/m/Y')])" />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <x-ui.button tone="secondary" :href="route('beauty.rota.index', ['week' => $monday->subWeek()->toDateString()])">{{ __('beauty::rota.prev') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('beauty.rota.index', ['week' => $monday->addWeek()->toDateString()])">{{ __('beauty::rota.next') }}</x-ui.button>
        @can('beauty.rota.manage')
            <form method="POST" action="{{ route('beauty.rota.copy') }}" data-rota-copy>
                @csrf <input type="hidden" name="week" value="{{ $monday->toDateString() }}">
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::rota.copy') }}</x-ui.button>
            </form>
        @endcan
    </div>
    <x-ui.errors />

    <div data-boxed data-rota-week class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        @if ($grid['people'] === [])
            <p class="p-4 text-sm text-(--color-ink-muted)">{{ __('beauty::rota.empty') }}</p>
        @else
            <table class="ui-grid w-full text-sm">
                <thead><tr>
                    <th class="text-start">{{ __('beauty::rota.f.professional') }}</th>
                    @foreach ($grid['days'] as $d)
                        <th class="text-start">{{ \Carbon\CarbonImmutable::parse($d)->translatedFormat('D d/m') }}</th>
                    @endforeach
                    <th class="num">{{ __('beauty::rota.hours') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($grid['people'] as $p)
                        <tr data-rota-person="{{ $p['id'] }}">
                            <td class="font-medium">{{ $p['name'] }}
                                @if ($p['home_branch_id'] !== null && $p['home_branch_id'] !== $branchId)<x-ui.badge tone="info">{{ __('beauty::rota.transfer') }}</x-ui.badge>@endif
                            </td>
                            @foreach ($grid['days'] as $d)
                                @php($cell = $p['cells'][$d])
                                <td data-rota-cell="{{ $cell['kind'] }}">
                                    <a class="block hover:underline" href="{{ route('beauty.rota.index', ['week' => $monday->toDateString(), 'professional_id' => $p['id'], 'date' => $d]) }}#rota-edit">
                                        @if ($cell['kind'] === 'shift')
                                            <span class="tabular-nums">{{ $cell['start'] }}–{{ $cell['end'] }}</span>
                                            @foreach ($cell['breaks'] as $b)<span class="block text-xs text-(--color-ink-muted)">⏸ {{ $b[0] }}–{{ $b[1] }}</span>@endforeach
                                        @elseif ($cell['kind'] === 'leave')
                                            <x-ui.badge tone="pending">{{ __('beauty::rota.leave') }}</x-ui.badge>
                                        @elseif ($cell['kind'] === 'elsewhere')
                                            <x-ui.badge tone="info">{{ __('beauty::rota.elsewhere') }}</x-ui.badge>
                                        @else
                                            <span class="text-(--color-ink-muted)">{{ __('beauty::rota.off') }}</span>
                                        @endif
                                    </a>
                                </td>
                            @endforeach
                            <td class="num tabular-nums">{{ $hours($p['minutes']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @can('beauty.rota.manage')
        <section id="rota-edit" data-boxed data-rota-edit class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::rota.edit') }}</h2>
            <form method="POST" action="{{ route('beauty.rota.save') }}" class="grid gap-3 sm:grid-cols-3" id="rota-form">
                @csrf
                <x-ui.select name="professional_id" :label="__('beauty::rota.f.professional')" :options="$professionals" :selected="old('professional_id', $pick)" required />
                <x-ui.select name="branch_id" :label="__('beauty::rota.f.branch')" :options="$branches" :selected="old('branch_id', $branchId)" required />
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::rota.f.date') }}</span><input type="date" name="date" required value="{{ old('date', $day) }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::rota.f.start') }}</span><input type="time" name="start" required value="{{ old('start', '10:00') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::rota.f.end') }}</span><input type="time" name="end" required value="{{ old('end', '20:00') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::rota.f.breaks') }}</span><input name="breaks" maxlength="200" value="{{ old('breaks') }}" class="{{ $field }}"><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::rota.h.breaks') }}</span></label>
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('beauty::rota.h.transfer') }}</p>
                <div class="flex flex-wrap gap-2 sm:col-span-3">
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::rota.save') }}</x-ui.button>
                    <x-ui.button type="submit" tone="danger" formaction="{{ route('beauty.rota.remove') }}" data-rota-remove>{{ __('beauty::rota.remove') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endcan
</x-layouts.app>
