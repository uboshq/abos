{{--
    রিটেইল ঙ · বাংলা-ইংরেজি — মল, ব্র্যান্ডের আউটলেট: প্রতিটা ঘর দুই ভাষায়, বাক্সে "বিল · INVOICE", নিচে বারকোড।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'both', 'header' => 'center', 'rule' => 'double', 'items' => 'pos', 'total' => 'double', 'headline' => 'box', 'barcode' => true, 'size' => 7.5]])
