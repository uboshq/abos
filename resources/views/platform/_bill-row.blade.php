{{-- ⭐ বিলের এক সারি — বিল তালিকা আর কোম্পানির পাতা দুই জায়গায় এক রকম (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $late = $inv->overdue();
    $tone = match (true) {
        $inv->status === 'void' => 'text-(--color-ink-muted) line-through',
        $inv->status === 'paid' => 'text-(--color-success)',
        $late => 'text-(--color-danger) font-semibold',
        default => 'text-(--color-warning-ink)',
    };
@endphp
<tr data-bill="{{ $inv->number }}">
    <td class="{{ $td }}"><a class="font-medium text-(--color-link) hover:underline" href="{{ route('platform.billing.show', $inv) }}">{{ $inv->number }}</a></td>
    @if ($withCompany ?? false)<td class="{{ $td }}">@if ($inv->company)<a class="hover:underline" href="{{ route('platform.company.show', $inv->company) }}">{{ $inv->company->name() }}</a>@endif</td>@endif
    <td class="{{ $td }} tabular-nums">{{ $inv->period }}</td>
    <td @class([$td, 'tabular-nums', 'text-(--color-danger)' => $late])>{{ $inv->due_on?->translatedFormat('j M Y') }}</td>
    <td class="{{ $td }} text-right"><x-ui.amount :value="$inv->total" /></td>
    <td class="{{ $td }} text-right"><x-ui.amount :value="$inv->paid" /></td>
    <td class="{{ $td }} text-right"><x-ui.amount :value="$inv->status === 'void' ? '0' : $inv->due()" /></td>
    <td class="{{ $td }} {{ $tone }}">{{ $late ? __('platform.bill.status_overdue') : __('platform.bill.status_'.$inv->status) }}</td>
</tr>
