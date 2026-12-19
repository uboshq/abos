{{-- ⓘ EFD-র লগের "EFD নম্বর" ঘর — পাঠানো হলে নম্বর, না হলে চাবি থাকলে হাতে বসানোর ছোট ফর্ম ([[EfdController::record()]]) --}}
@if ($send->status === 'sent')
    <span class="font-semibold tabular-nums">{{ $send->efd_no }}</span>
@elseif ($canManage)
    <form method="POST" action="{{ route('pos.efd_link.record', $send->id) }}" class="flex flex-wrap items-end gap-2" data-efd-record>
        @csrf
        <input name="efd_no" required maxlength="60" autocomplete="off" placeholder="{{ __('pos::efd.efd_no') }}" aria-label="{{ __('pos::efd.efd_no') }}" class="w-36 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal tabular-nums">
        <input name="qr" maxlength="500" autocomplete="off" placeholder="{{ __('pos::efd.qr') }}" aria-label="{{ __('pos::efd.qr') }}" class="w-44 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal">
        <x-ui.button type="submit" tone="primary">{{ __('pos::efd.record') }}</x-ui.button>
    </form>
@else
    —
@endif
