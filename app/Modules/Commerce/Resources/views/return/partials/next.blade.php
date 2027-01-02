{{-- ⭐ এক ফেরতের পরের ধাপ — রায়, মাল নেওয়া, টাকা ফেরত ([[ReturnController]]); তালিকার ঘরে --}}
@if ($r->status === 'received' && $r->salesReturn)
    @if (Route::has('sales.return.show'))
        <a href="{{ route('sales.return.show', $r->salesReturn) }}" class="underline">{{ $r->salesReturn->document_no }}</a>
    @endif
    @if ($r->refund && $r->refund->status !== 'rejected')
        <span class="block text-xs">{{ $r->refund->status === 'done' ? __('commerce::return.money_back_done') : $r->refund->waitingWords() }}</span>
        @if ($r->refund->needsPortalNumber())
            <a href="{{ route('commerce.order.show', $r->order) }}" class="text-xs underline">{{ __('commerce::return.write_number') }}</a>
        @endif
    @elseif (auth()->user()?->can('commerce.payment.refund'))
        <form method="POST" action="{{ route('commerce.return.refund', $r) }}" class="space-y-2">
            @csrf
            <x-ui.field name="refund_ref" :label="__('commerce::payment.refund_ref')" :hint="__('commerce::payment.refund_ref_hint')" maxlength="120" />
            <x-ui.button type="submit" tone="danger">{{ __('commerce::return.refund') }}</x-ui.button>
        </form>
    @endif
@elseif ($canManage && $r->status === 'requested')
    <form method="POST" action="{{ route('commerce.return.decide', $r) }}" class="space-y-2">
        @csrf
        <x-ui.field name="answer" :label="__('commerce::return.answer')" maxlength="500" />
        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" name="decision" value="approve" tone="primary">{{ __('commerce::return.approve') }}</x-ui.button>
            <x-ui.button type="submit" name="decision" value="reject" tone="danger">{{ __('commerce::return.reject') }}</x-ui.button>
        </div>
    </form>
@elseif ($canManage && $r->status === 'approved')
    @if (($bills[$r->id] ?? []) === [])
        <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::return.no_bill') }}</span>
    @else
        <form method="POST" action="{{ route('commerce.return.receive', $r) }}" class="space-y-2">
            @csrf
            <x-ui.select name="sales_invoice_id" :label="__('commerce::return.bill')" :options="$bills[$r->id]" required />
            <x-ui.select name="reason_code_id" :label="__('commerce::return.reason_code')" :options="$reasons" required />
            <x-ui.button type="submit" tone="primary">{{ __('commerce::return.receive') }}</x-ui.button>
        </form>
    @endif
@endif
