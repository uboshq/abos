{{-- একটা মেইলের অবস্থা: পাঠানো / খোলা (কতবার) / ক্লিক (কতবার) --}}
@if ($email->clicked_at)
    <x-ui.badge tone="success">{{ __('crm::email.clicked_n', ['n' => $email->click_count]) }}</x-ui.badge>
@elseif ($email->opened_at)
    <x-ui.badge tone="info">{{ __('crm::email.opened_n', ['n' => $email->open_count]) }}</x-ui.badge>
@else
    <x-ui.badge tone="neutral">{{ __('crm::email.sent_only') }}</x-ui.badge>
@endif
