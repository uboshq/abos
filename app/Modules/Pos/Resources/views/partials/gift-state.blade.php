{{-- ⭐ গিফট কার্ডের অবস্থার ব্যাজ — তালিকা আর কার্ডের পাতা ([[GiftCard::stateKey()]]) --}}
<x-ui.badge :tone="$card->stateTone()" data-gift-state="{{ $card->stateKey() }}">{{ __('pos::gift.state.'.$card->stateKey()) }}</x-ui.badge>
