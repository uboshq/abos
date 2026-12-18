{{-- ⭐ সার্ভিসের ফাঁক ৩৪৮ — সপ্তাহের হাতে-সময় ([[OpsReports::availability()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.availability') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.availability')" :subtitle="$week->format('d/m/Y').' – '.$week->copy()->addDays(6)->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.avail_week') }}</span><x-ui.date name="week" :value="$week->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('service.report.availability', ['week' => $week->copy()->subWeek()->toDateString()])">{{ __('service::field.avail_prev') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('service.report.availability', ['week' => $week->copy()->addWeek()->toDateString()])">{{ __('service::field.avail_next') }}</x-ui.button>
    </form>

    <section data-boxed data-availability class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th>
                @for ($k = 0; $k < 7; $k++)
                    <th class="text-center">{{ __('service::field.weekday_is.'.$week->copy()->addDays($k)->dayOfWeekIso) }} {{ $week->copy()->addDays($k)->format('d/m') }}</th>
                @endfor
                <th class="text-end">{{ __('service::field.avail_booked') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr class="border-t border-(--color-border)" data-avail-row="{{ $r['id'] }}">
                        <td>{{ $r['technician'] }}</td>
                        @foreach ($r['days'] as $d)
                            <td class="text-center" data-avail-day="{{ $d['date'] }}" data-avail-state="{{ $d['state'] }}">
                                @if ($d['state'] === 'open' || $d['state'] === 'full')
                                    <x-ui.badge :tone="$d['state'] === 'full' ? 'danger' : ($d['n'] > 0 ? 'info' : 'success')">{{ $d['n'] }}{{ $d['cap'] > 0 ? '/'.$d['cap'] : '' }}</x-ui.badge>
                                @else
                                    <x-ui.badge :tone="$d['state'] === 'leave' ? 'pending' : 'draft'">{{ __('service::field.avail_state.'.$d['state']) }}</x-ui.badge>
                                @endif
                            </td>
                        @endforeach
                        <td class="text-end">{{ $r['booked'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$rows" />
    </section>
</x-layouts.app>
