{{--
    রিটেইল খ · বড় অঙ্ক — দ্রুত কাউন্টার, ফ্যাশন, গ্যাজেট: পণ্য এক লাইনে, সর্বমোট বড় বাক্সে, দুই দাগের মাঝে "বিল · INVOICE", নিচে QR।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'bn', 'header' => 'center', 'rule' => 'dashed', 'items' => 'dense', 'total' => 'big', 'headline' => 'line', 'size' => 8]])
