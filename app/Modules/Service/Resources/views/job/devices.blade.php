{{-- ⭐ সার্ভিসের ফাঁক ৯২ — গ্রাহকের সব যন্ত্র: কাজ, ওয়ারেন্টি, বসানো যন্ত্রাংশ ([[CustomerDevicesController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.customer_devices') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.customer_devices').' · '.$job->customer_name" />
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ $job->customer_phone }} · <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a></p>

    <div class="grid gap-4" data-customer-devices>
        @foreach ($devices as $d)
            <section data-boxed data-device="{{ $d['key'] }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ $d['name'] }}</span>
                    @if ($d['code'])<span class="text-sm text-(--color-ink-muted)">{{ $d['code'] }}</span>@endif
                    @unless ($d['coded'])<x-ui.badge tone="draft">{{ __('service::field.device_no_code') }}</x-ui.badge>@endunless
                    @if ($d['open'])<x-ui.badge tone="info">{{ __('service::field.device_in_shop') }}</x-ui.badge>@endif
                    @if ($d['repair_warranty_to'])
                        <x-ui.badge :tone="$d['repair_warranty_to']->endOfDay()->isPast() ? 'draft' : 'success'">{{ __('service::field.repair_warranty_to') }} {{ $d['repair_warranty_to']->format('d/m/Y') }}</x-ui.badge>
                    @endif
                    @if ($d['warranty_to'])
                        <x-ui.badge :tone="$d['warranty_to']->endOfDay()->isPast() ? 'draft' : 'success'">{{ __('service::field.device_warranty_to') }} {{ $d['warranty_to']->format('d/m/Y') }}</x-ui.badge>
                    @endif
                </p>
                <ul class="ui-list mt-2 text-sm">
                    @foreach ($d['jobs'] as $j)
                        <li data-device-job="{{ $j->id }}">
                            <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a>
                            · {{ $j->received_at?->format('d/m/Y') }} · {{ __('service::field.state_is.'.$j->status) }}@if ($j->outcome) · {{ __('service::field.outcome_is.'.$j->outcome) }}@endif
                            @if ($j->problem)<span class="block text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit($j->problem, 120) }}</span>@endif
                        </li>
                    @endforeach
                </ul>
                @if ($d['parts']->isNotEmpty())
                    <h3 class="mt-2 text-sm font-medium">{{ __('service::field.device_parts') }}</h3>
                    <ul class="ui-list text-sm">
                        @foreach ($d['parts'] as $p)
                            <li>{{ $p->description }} · {{ $p->part_serial }}@if ($p->part_warranty_to) · {{ __($p->part_warranty_to->endOfDay()->isPast() ? 'service::field.part_warranty_over' : 'service::field.part_warranty_on', ['date' => $p->part_warranty_to->format('d/m/Y')]) }}@endif</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.app>
