{{--
    রিটেইল গ · ভ্যাট-সহ — ভ্যাট-নিবন্ধিত দোকান: কালো পট্টিতে "কর চালান · TAX INVOICE", ছকে পণ্য, ভ্যাটের ভাগ বাক্সে।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'bn', 'header' => 'center', 'rule' => 'solid', 'items' => 'grid', 'total' => 'box', 'headline' => 'bar', 'title' => 'tax', 'size' => 7.5]])
