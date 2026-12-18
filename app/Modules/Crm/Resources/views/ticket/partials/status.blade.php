@php
    $ticketTone = match ($ticket->status) {
        'open' => 'pending',
        'in_progress' => 'info',
        'resolved' => 'success',
        default => 'draft',
    };
@endphp
<x-ui.badge :tone="$ticketTone">{{ __('crm::desk.status.' . $ticket->status) }}</x-ui.badge>
