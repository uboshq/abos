{{-- ⭐ নতুন এন্ট্রি — চার ধরন, তালিকার মাথায় (মালিক, ৩০ ডিসেম্বর ২০২৬: তৈরির সারি মেনুতে নয়, "+" বোতামে আর তালিকায়); দোকানের "+"-এ এগুলো নেই, তাই এখানে --}}
@can('sales_intel.entry.create')
    <div class="flex flex-wrap justify-end gap-2" data-si-new-entry>
        @foreach (['secondary', 'delivery', 'return', 'primary'] as $kind)
            <x-ui.button tone="secondary" icon="plus" :href="route('sales_intel.entries.create', ['kind' => $kind])">{{ __('sales_intel::menu.new_'.$kind) }}</x-ui.button>
        @endforeach
    </div>
@endcan
