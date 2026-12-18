{{-- ⭐ গ্যাপ ৫০ — অর্ডার একজন কর্মীকে দেওয়া ([[OrderAssignController]]); খালি = কাউকে নয় --}}
@can('commerce.order.manage')
    <form method="POST" action="{{ route('commerce.order.assign', $order) }}" class="space-y-2 border-t border-(--color-border) pt-3" data-order-assign>
        @csrf
        @method('PUT')
        <x-ui.select name="assigned_to" :label="__('commerce::order_assign.field')" :placeholder="__('commerce::order_assign.nobody')"
            :options="($assignable ?? collect())->mapWithKeys(fn ($u) => [$u->id => $u->name])->all()"
            :selected="old('assigned_to', $order->assigned_to)" :hint="__('commerce::order_assign.hint')" />
        <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_assign.save') }}</x-ui.button>
    </form>
@endcan
