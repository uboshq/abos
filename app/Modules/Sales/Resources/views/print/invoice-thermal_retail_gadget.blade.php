{{--
    রিটেইল চ · মোবাইল ও ইলেকট্রনিক্স — প্রতিটা পণ্যের নিচে IMEI/সিরিয়াল আর ওয়ারেন্টির শেষ দিন, "বিল ও ওয়ারেন্টি · INVOICE", নিচে বারকোড।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'bn', 'header' => 'center', 'rule' => 'dashed', 'items' => 'pos', 'total' => 'box', 'headline' => 'bar', 'title' => 'warranty', 'barcode' => true, 'size' => 7.5]])
