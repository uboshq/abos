{{-- ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন": পণ্যের কোড, কমা দিয়ে ([[RelatedPickController]]; sv23: প্রতিটা POST ফর্মে @csrf) --}}
<form method="POST" class="flex items-center gap-1" action="{{ route('commerce.listing.related', $row) }}">
    @csrf
    @method('PUT')
    <x-ui.field cell name="related" :id="'related-'.$row->id" maxlength="500" :value="implode(', ', app(\App\Modules\Commerce\Services\RelatedPicks::class)->codes($row))"
                :label="__('commerce::related.column')" :placeholder="__('commerce::related.placeholder')" class="w-40 font-mono text-xs" />
    <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::limits.save') }}</button>
</form>
