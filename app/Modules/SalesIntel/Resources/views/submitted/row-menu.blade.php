{{--
    জমা দেওয়া রিপোর্টের সারির ⋯ — দেখুন সবসময়; "ঠিক করুন" কেবল খসড়া বা সংশোধনে-ফেরত এন্ট্রিতে ([[Entry::isEditable()]])।
    ⓘ জমার পরে চুপচাপ বদলানো নেই — তাই অপেক্ষায় বা অনুমোদিত এন্ট্রিতে সম্পাদনার কোনো পথই দেখানো হয় না।
--}}
@php
    $items = [
        \App\Core\Support\RowMenu::head('SI-'.$entry->id, ''),
        \App\Core\Support\RowMenu::group('look'),
        ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('sales_intel.entries.show', $entry->id), 'peek' => false, 'key' => 'Enter', 'opens' => true],
    ];
    if ($entry->isEditable()) {
        $items[] = ['label' => __('sales_intel::submitted.fix'), 'icon' => 'edit', 'url' => route('sales_intel.entries.edit', $entry->id), 'peek' => false];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" :paper="$entry" />
