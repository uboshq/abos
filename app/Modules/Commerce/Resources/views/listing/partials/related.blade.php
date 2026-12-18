{{-- ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন": পণ্যের কোড, কমা দিয়ে ([[RelatedPickController]]; sv23: প্রতিটা POST ফর্মে @csrf) --}}
<form method="POST" class="flex items-center gap-1" action="{{ route('commerce.listing.related', $row) }}">
    @csrf
    @method('PUT')
    <input type="text" name="related" maxlength="500" value="{{ implode(', ', app(\App\Modules\Commerce\Services\RelatedPicks::class)->codes($row)) }}"
           aria-label="{{ __('commerce::related.column') }}" placeholder="{{ __('commerce::related.placeholder') }}"
           class="w-40 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-1 py-0.5 font-mono text-xs">
    <button type="submit" class="text-sm text-(--color-link) underline-offset-2 hover:underline">{{ __('commerce::limits.save') }}</button>
</form>
