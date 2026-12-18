{{-- ⭐ সার্ভিসের ফাঁক ২৭১ — গ্রাহকের সাইটের রিপোর্ট ([[EquipmentController::site()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.site_report') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.site_report')" :subtitle="$items->first()?->customer_name ?? __('service::field.site_report_hint')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2" data-site-filter>
        <x-ui.field name="phone" :label="__('service::field.customer_phone')" :value="$phone" />
        <x-ui.field name="name" :label="__('service::field.customer')" :value="$name" />
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    {{-- ⭐ ফাঁক ২৮৪ — টিক দেওয়া যন্ত্রগুলোর আজ একসাথে সার্ভিস --}}
    @can('service.field.manage')
        @if ($items->isNotEmpty())
            <form method="POST" id="site-serviced" action="{{ route('service.equipment.serviced_many.store') }}" class="print-hide mb-4 flex flex-wrap items-end gap-2" data-site-serviced>
                @csrf
                <x-ui.field name="service_note" :label="__('service::field.equipment_service_note')" />
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.site_serviced_ticked') }}</x-ui.button>
            </form>
        @endif
    @endcan

    <section data-boxed data-site-report class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.equipment_name') }}</th><th class="text-start">{{ __('service::field.serial_no') }}</th><th class="text-start">{{ __('service::field.equipment_location') }}</th><th class="text-start">{{ __('service::field.equipment_csv.last_service_on') }}</th><th class="text-start">{{ __('service::field.equipment_csv.next_service_on') }}</th><th class="text-start">{{ __('service::field.equipment_warranty_until') }}</th><th class="text-start">{{ __('service::field.equipment_contract') }}</th></tr></thead>
            <tbody>
                @forelse ($items as $e)
                    <tr class="border-t border-(--color-border)" data-site-item="{{ $e->id }}">
                        <td>@can('service.field.manage')<input type="checkbox" form="site-serviced" name="ids[]" value="{{ $e->id }}" class="print-hide size-4" aria-label="{{ $e->tagNo() }}"> @endcan{{ $e->tagNo() }} · {{ $e->name }} {{ trim($e->brand.' '.$e->model) }}</td>
                        <td>{{ $e->serial_no }}</td>
                        <td>{{ $e->location }}</td>
                        <td>{{ $e->last_service_on?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $e->next_service_on?->format('d/m/Y') ?? '—' }} @if ($e->isDue())<x-ui.badge tone="danger">{{ __('service::field.equipment_overdue') }}</x-ui.badge>@endif</td>
                        <td>{{ $e->warranty_until?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $e->underContract() ? $e->contract->document_no : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$items" />
    </section>
</x-layouts.app>
