{{-- ⭐ গ্রাহকের জমা টাকা নগদে ফেরত — গ্রাহকের পাতা থেকে (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefundController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::refund.advance_title') }}</x-slot:title>

    <div data-boxed class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <div>
            <h1 data-page-title class="text-lg font-semibold">{{ __('sales::refund.advance_title') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ $customer->nameWithPoint() }}</p>
            <p class="text-sm" data-advance-have>{{ __('sales::refund.have', ['amount' => \App\Core\Support\Money::format(bccomp($have, '0', 4) > 0 ? $have : '0')]) }}</p>
        </div>

        <x-ui.errors />

        @if (bccomp($have, '0', 4) <= 0)
            <p class="text-sm text-(--color-ink-muted)">{{ __('sales::refund.nothing_to_give') }}</p>
        @else
            <form method="POST" action="{{ route('sales.refund.advance.store', $customer) }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <x-ui.field name="amount" id="rf-amount" type="number" step="0.01" min="0" inputmode="decimal" :label="__('sales::refund.amount')"
                            :value="old('amount')" required numeric />
                <x-ui.field name="reason" id="rf-reason" :label="__('sales::refund.reason')" :value="old('reason')" required />
                @if ($approvers !== [])
                    <x-ui.select name="approver_id" id="rf-approver" :label="__('sales::refund.approver')" :placeholder="__('sales::refund.approver')"
                                 :options="collect($approvers)->mapWithKeys(fn ($a) => [$a['id'] => $a['name']])->all()" :selected="old('approver_id')" />
                    <x-ui.field name="approver_pin" id="rf-pin" type="password" inputmode="numeric" autocomplete="off" :label="__('sales::refund.approver_pin')" />
                @endif
                <p class="text-2xs text-(--color-ink-muted) sm:col-span-2">{{ __('sales::refund.approval_hint') }}</p>
                <div class="sm:col-span-2">
                    <x-ui.button type="submit" tone="primary">{{ __('sales::refund.give') }}</x-ui.button>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
