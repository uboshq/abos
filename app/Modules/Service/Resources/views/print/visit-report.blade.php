{{--
    ⭐ সার্ভিসের ফাঁক ৩২৬ — ভিজিটের সার্ভিস রিপোর্ট: কাজ, গ্রাহক, সময়, কী করা হলো, তালিকার ফল, গ্রাহকের সই।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; font-size: 9.5pt; }
    h1 { font-size: 14pt; margin: 0 0 2mm; }
    table { width: 100%; border-collapse: collapse; margin-top: 3mm; }
    th, td { border-bottom: 0.2mm solid; text-align: left; vertical-align: top; }
    .sign { height: 25mm; margin-top: 2mm; }
</style>

<h1>{{ __('service::field.visit_report') }}</h1>
<div>{{ $visit->job?->document_no }} · {{ $visit->job?->customer_name ?? $visit->job?->customer?->name() }} · {{ $visit->contact_phone }}</div>
<div>{{ $visit->address }}</div>
@if ($visit->job?->equipment)
    <div>{{ $visit->job->equipment->tagNo() }} · {{ $visit->job->equipment->name }} {{ $visit->job->equipment->serial_no }}</div>
@endif

<table>
    <tbody>
        <tr><th>{{ __('service::field.technician') }}</th><td>{{ $visit->technician?->name() ?? '—' }} @if ($visit->helper)· {{ __('service::field.visit_helper') }}: {{ $visit->helper->name() }}@endif</td></tr>
        <tr><th>{{ __('service::field.visit_at') }}</th><td>{{ $visit->scheduled_at?->format('d/m/Y H:i') }}</td></tr>
        <tr><th>{{ __('service::field.arrived_at') }}</th><td>{{ $visit->arrived_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
        <tr><th>{{ __('service::field.finished_at') }}</th><td>{{ $visit->finished_at?->format('d/m/Y H:i') }}</td></tr>
        <tr><th>{{ __('service::field.visit_purpose') }}</th><td>{{ $visit->purpose }}</td></tr>
        <tr><th>{{ __('service::field.work_done') }}</th><td>{{ $visit->work_done }}</td></tr>
        <tr><th>{{ __('service::field.travel') }}</th><td>{{ $visit->travel_minutes === null ? '—' : __('service::field.travel_is', ['m' => $visit->travel_minutes, 'km' => $visit->travel_km ?? '—']) }}</td></tr>
        @if (! empty($visit->safety))
            <tr><th>{{ __('service::field.visit_safety') }}</th><td>{{ implode(' · ', $visit->safety) }}</td></tr>
        @endif
        @if ($visit->hazard_note)
            <tr><th>{{ __('service::field.visit_hazard_note') }}</th><td>{{ $visit->hazard_note }}</td></tr>
        @endif
        <tr><th>{{ __('service::field.visit_photos') }}</th><td>{{ $photos['before'] }} / {{ $photos['after'] }}</td></tr>
    </tbody>
</table>

@if (! empty($visit->checks))
    <table>
        <thead><tr><th>{{ __('service::field.visit_checklist') }}</th><th>✓</th></tr></thead>
        <tbody>
            @foreach ($visit->checks as $c)
                <tr><td>{{ $c['item'] ?? '' }}</td><td>{{ __('service::field.result_is.'.($c['result'] ?? 'untested')) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- ⭐ ফাঁক ৩৬৩ — আর যা করা দরকার --}}
@if (($recommendations ?? collect())->isNotEmpty())
    <table data-report-recommendations>
        <thead><tr><th>{{ __('service::field.recommendations') }}</th><th>{{ __('service::field.rec_urgency') }}</th><th>{{ __('service::field.rec_amount') }}</th></tr></thead>
        <tbody>
            @foreach ($recommendations as $rec)
                <tr><td>{{ $rec->work }}</td><td>{{ __('service::field.rec_urgency_is.'.$rec->urgency) }}</td><td>{{ $rec->est_amount === null ? '—' : \App\Core\Support\Money::format((string) $rec->est_amount) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

<p>{{ __('service::field.signer_name') }}: {{ $visit->signer_name }} @if ($visit->visit_rating)· {{ __('service::field.visit_rating') }}: {{ $visit->visit_rating }}/5 {{ $visit->visit_comment }}@endif</p>
@if ($signature)
    <img src="{{ $signature }}" alt="" class="sign">
@endif
