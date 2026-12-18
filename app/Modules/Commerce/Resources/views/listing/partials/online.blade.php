{{-- ⓘ পণ্য দোকানে তোলা, বা প্রকাশ/লুকানো — তালিকার সারির ফর্ম (sv23: প্রতিটা POST ফর্মে @csrf) --}}
@if ($row === null)
    <form method="POST" action="{{ route('commerce.listing.store') }}">
        @csrf
        <input type="hidden" name="storefront_id" value="{{ $shop->id }}">
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::listing.list') }}</button>
    </form>
@else
    <form method="POST" action="{{ route('commerce.listing.update', $row) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="published" value="{{ $row->published ? '0' : '1' }}">
        <input type="hidden" name="publish_from" value="{{ $row->publish_from?->format('Y-m-d H:i:s') }}">
        <input type="hidden" name="publish_to" value="{{ $row->publish_to?->format('Y-m-d H:i:s') }}">
        <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ $row->published ? __('commerce::listing.unpublish') : __('commerce::listing.publish') }}</button>
    </form>
@endif
