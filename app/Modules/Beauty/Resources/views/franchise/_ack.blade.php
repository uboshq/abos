{{-- ⓘ তথ্যপত্র গ্রহণের তারিখ — লেখার ঘর লাগে, তাই সারিতেই ([[AgreementController::acknowledge()]]); মেনু এখানে নিয়ে আসে --}}
@if ($d->acknowledged_on)
    {{ $d->acknowledged_on->format('d/m/Y') }}
@else
    @can('beauty.franchise.manage')
        <form method="POST" action="{{ route('beauty.franchise.acknowledge', ['agreement' => $agreement->id, 'disclosure' => $d->id]) }}" id="ack-{{ $d->id }}" class="print-hide flex items-end gap-1">
            @csrf
            <x-ui.date name="acknowledged_on" :value="today()->toDateString()" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.acknowledge') }}</x-ui.button>
        </form>
    @else
        —
    @endcan
@endif
