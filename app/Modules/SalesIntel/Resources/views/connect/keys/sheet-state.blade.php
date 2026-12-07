{{-- ⭐ শিটের শেষ টানা — তালিকার এক ঘর (মালিক, ৭ ডিসেম্বর ২০২৬; [[GoogleSheet::sync()]]) --}}
@php $s = (array) $key->sheet_status; @endphp
@if ($key->sheet_url === null)
    —
@elseif ($key->sheet_synced_at === null)
    <span class="text-(--color-ink-muted)">{{ __('sales_intel::connect.sheet.never') }}</span>
@elseif (! empty($s['error']))
    <span class="text-(--color-badge-danger-ink)">{{ $s['error'] }}</span>
    <span class="block text-xs text-(--color-ink-muted) tabular-nums">{{ $key->sheet_synced_at->format('d-m-Y H:i') }}</span>
@else
    <span class="tabular-nums">{{ __('sales_intel::connect.sheet.summary', ['landed' => $s['landed'] ?? 0, 'waiting' => $s['waiting'] ?? 0]) }}</span>
    @if (! empty($s['stopped']) || ! empty($s['changed']))
        <span class="block text-xs text-(--color-badge-danger-ink)"
              title="{{ collect($s['stopped'] ?? [])->map(fn ($x) => __('sales_intel::import.sales.on_line', ['line' => $x['line'], 'error' => $x['why']]))->implode("\n") }}">
            {{ __('sales_intel::connect.sheet.problems', ['stopped' => count($s['stopped'] ?? []), 'changed' => count($s['changed'] ?? [])]) }}
        </span>
    @endif
    <span class="block text-xs text-(--color-ink-muted) tabular-nums">{{ $key->sheet_synced_at->format('d-m-Y H:i') }}</span>
@endif
