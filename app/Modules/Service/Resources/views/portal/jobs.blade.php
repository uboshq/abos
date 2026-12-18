{{-- ⭐ ফাঁক ৯৩ — গ্রাহকের সব কাজ; প্রতিটা থেকে অবস্থার পাতা ([[PortalController]]) --}}
<x-auth.plain :title="__('service::field.portal_jobs')" :lead="$company?->name() ?? ''">
    @if ($jobs->isEmpty())
        <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
    @else
        <ul class="divide-y divide-(--color-border) text-sm" data-portal-jobs>
            @foreach ($jobs as $j)
                <li class="flex items-center justify-between gap-2 py-2">
                    <span>
                        <a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.track.show', ['code' => $j->public_id]) }}">{{ $j->document_no }}</a>
                        · {{ $j->deviceName() }}
                        <span class="block text-xs text-(--color-ink-muted)">{{ $j->received_at?->format('d/m/Y') }}</span>
                    </span>
                    <x-ui.badge :tone="$j->isOpen() ? 'info' : 'success'">{{ __('service::field.state_is.'.$j->status) }}</x-ui.badge>
                </li>
            @endforeach
        </ul>
    @endif

    {{-- ⭐ ফাঁক ২৮৫ — গ্রাহকের বসানো যন্ত্র: পরের সার্ভিস আর ওয়ারেন্টি --}}
    @if ($equipment->isNotEmpty())
        <h2 class="mt-6 mb-2 font-semibold">{{ __('service::field.portal_equipment') }}</h2>
        <ul class="divide-y divide-(--color-border) text-sm" data-portal-equipment>
            @foreach ($equipment as $e)
                <li class="py-2">
                    <span class="font-medium">{{ $e->name }} {{ trim($e->brand.' '.$e->model) }}</span> @if ($e->serial_no) · {{ $e->serial_no }} @endif
                    <span class="block text-xs text-(--color-ink-muted)">{{ __('service::field.portal_equipment_next', ['date' => $e->next_service_on?->format('d/m/Y') ?? '—']) }}
                        @if ($e->warranty_until) · {{ __('service::field.equipment_warranty_until') }} {{ $e->warranty_until->format('d/m/Y') }} @endif</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-auth.plain>
