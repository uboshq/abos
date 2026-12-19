{{-- ⭐ কার্ডের পদের এক ঘর ([[cards/show]]) — চাবি থাকলে সারির নিজের ফর্মে (`item-{id}`) জমা হয়, নইলে কেবল লেখা --}}
@if ($which === 'save')
    @if ($canManage)<x-ui.button type="submit" :form="'item-'.$i->id" tone="primary">{{ __('restaurant::cards.save') }}</x-ui.button>@endif
@elseif (! $canManage)
    {{ $which === 'section' ? $i->section : $money($i->effectivePrice()) }}
@elseif ($which === 'section')
    <div class="[&_label]:sr-only"><x-ui.field :id="'item-section-'.$i->id" name="section" :form="'item-'.$i->id" :value="$i->section" maxlength="40" :label="__('restaurant::cards.section').' — '.$i->product?->name()" /></div>
@else
    <div class="[&_label]:sr-only"><x-ui.field :id="'item-price-'.$i->id" name="price" :form="'item-'.$i->id" type="number" min="0" step="0.01" numeric
        :value="$i->price !== null ? str_replace(',', '', \App\Core\Support\Money::quantity((string) $i->price, 2)) : ''" :label="__('restaurant::cards.price').' — '.$i->product?->name()" /></div>
@endif
