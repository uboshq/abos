{{-- ⭐ বিউটি — অতিথির "আজকের পথ" ([[JourneyController::show()]], [[SpaJourney]]): কখন, কোন রুমে, কে করবেন — ছাপা বা পর্দায় (§13-94) --}}
@php
    $tones = ['done' => 'draft', 'now' => 'success', 'next' => 'info'];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::journey.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::journey.title')" :subtitle="trim(($guest ?? '').' · '.($branch ?? '').' · '.($steps[0]['starts']->format('d/m/Y')), ' ·')" />

    <div class="print-hide mb-3 flex flex-wrap gap-2">
        <x-ui.button tone="secondary" :href="route('beauty.journey.desk', ['branch' => $appointment->branch_id])">{{ __('beauty::journey.desk_title') }}</x-ui.button>
    </div>

    <section data-boxed data-journey="{{ $appointment->public_id }}" class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
        <table class="ui-list w-full">
            <thead><tr>
                <th>{{ __('beauty::journey.f.time') }}</th><th>{{ __('beauty::journey.f.service') }}</th><th>{{ __('beauty::journey.f.room') }}</th>
                <th>{{ __('beauty::journey.f.who') }}</th><th class="print-hide">{{ __('beauty::journey.f.state') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($steps as $i => $s)
                    <tr data-journey-step="{{ $s['state'] }}">
                        <td class="tabular-nums">{{ $s['starts']->format('H:i') }}–{{ $s['ends']->format('H:i') }}</td>
                        <td class="font-medium">{{ $i + 1 }}. {{ $s['service'] }}</td>
                        <td>{{ $s['rooms'] === [] ? '—' : implode(', ', $s['rooms']) }}</td>
                        <td>{{ $s['people'] === [] ? __('beauty::journey.anyone') : implode(', ', $s['people']) }}</td>
                        <td class="print-hide"><x-ui.badge :tone="$tones[$s['state']]">{{ __('beauty::journey.states.'.$s['state']) }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-ui.list-totals :rows="count($steps)" :totals="[['label' => __('beauty::journey.f.time'), 'value' => $steps[0]['starts']->format('H:i').'–'.end($steps)['ends']->format('H:i')]]" />
    </section>
</x-layouts.app>
