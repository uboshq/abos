{{-- ⭐ গ্যাপ ৪৪ — কর্মীর ট্যাগ ([[OrderTagController]]); কমা দিয়ে; খালি = সব মোছে --}}
@can('commerce.order.manage')
    <form method="POST" action="{{ route('commerce.order.tags', $order) }}" class="space-y-2 border-t border-(--color-border) pt-3" data-order-tags>
        @csrf
        @method('PUT')
        <x-ui.field name="tags" maxlength="800" :label="__('commerce::order_tags.field')" :value="old('tags', \App\Modules\Commerce\Services\OrderTags::shown($order->tags))" :hint="__('commerce::order_tags.hint')" />
        <x-ui.button type="submit" tone="secondary">{{ __('commerce::order_tags.save') }}</x-ui.button>
    </form>
@endcan
