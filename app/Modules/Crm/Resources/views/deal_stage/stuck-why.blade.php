{{-- ⓘ ডিল কেন আটকে — পুরনো, পরের ধাপ নেই --}}
@if ($row['stale'])
    <x-ui.badge tone="danger">{{ __('crm::alert.stale') }}</x-ui.badge>
@endif
@if ($row['no_next_step'])
    <x-ui.badge tone="pending">{{ __('crm::alert.no_next_step') }}</x-ui.badge>
@endif
