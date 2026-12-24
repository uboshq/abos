{{--
    রিটেইল ঘ · ছোট দোকান — ৫৮ মিমি বা ব্লুটুথ প্রিন্টার: লোগো ছাড়া, ঘন তালিকা, বাক্সে "বিল"; সবচেয়ে কম কাগজ।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'bn', 'header' => 'center', 'rule' => 'dashed', 'items' => 'dense', 'total' => 'plain', 'headline' => 'box', 'logo' => 'none', 'size' => 7]])
