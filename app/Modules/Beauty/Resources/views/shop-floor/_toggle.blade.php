{{-- ⓘ চেকলিস্ট চালু/বন্ধ — [[ShopCheckController::toggleList()]] --}}
<form method="POST" action="{{ route('beauty.shop_check.lists.toggle', ['checklist' => $list->public_id]) }}" data-shop-checklist-toggle>
    @csrf
    <x-ui.button type="submit" tone="secondary">{{ __($list->active ? 'beauty::shopfloor.turn_off' : 'beauty::shopfloor.turn_on') }}</x-ui.button>
</form>
