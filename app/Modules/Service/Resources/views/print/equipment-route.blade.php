{{--
    ⭐ সার্ভিসের ফাঁক ৩০২ — এলাকার রুট-কাগজ: সার্ভিস বাকি যন্ত্র এলাকা আর ঠিকানা ধরে, টিক আর সইয়ের ঘরসহ।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; font-size: 9pt; }
    h1 { font-size: 13pt; margin: 0 0 2mm; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border-bottom: 0.2mm solid; text-align: left; vertical-align: top; }
    .box { width: 12mm; }
    .sign { width: 30mm; }
</style>

<h1>{{ __('service::field.route_sheet') }} @if ($area !== '') · {{ $area }} @endif</h1>
<div>{{ __('service::field.equipment_due_only', ['d' => $days]) }} · {{ now()->format('d/m/Y') }} · {{ count($items) }}</div>

<table>
    <thead><tr><th>{{ __('service::field.equipment_area') }}</th><th>{{ __('service::field.equipment_location') }}</th><th>{{ __('service::field.equipment_name') }}</th><th>{{ __('service::field.customer') }}</th><th>{{ __('service::field.equipment_csv.next_service_on') }}</th><th class="box">✓</th><th class="sign">{{ __('service::field.route_sheet_sign') }}</th></tr></thead>
    <tbody>
        @forelse ($items as $e)
            <tr>
                <td>{{ $e->area ?? '—' }}</td>
                <td>{{ $e->location ?? '—' }} @if ($e->access_note)<br>{{ __('service::field.equipment_access_note') }}: {{ $e->access_note }}@endif</td>
                <td>{{ $e->tagNo() }} · {{ $e->name }} {{ trim($e->brand.' '.$e->model) }} {{ $e->serial_no }}</td>
                <td>{{ $e->customer_name }} {{ $e->customer_phone }}</td>
                <td>{{ $e->next_service_on?->format('d/m/Y') ?? '—' }}</td>
                <td class="box"></td>
                <td class="sign"></td>
            </tr>
        @empty
            <tr><td colspan="7">{{ __('service::message.no_rows') }}</td></tr>
        @endforelse
    </tbody>
</table>
