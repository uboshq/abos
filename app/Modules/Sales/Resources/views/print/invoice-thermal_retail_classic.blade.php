{{--
    রিটেইল ক · সুপারশপ ক্লাসিক — সুপারশপ, মুদি, ফার্মেসি: প্রতিটা পণ্য দুই লাইনে, মাথায় কালো পট্টিতে "বিল · INVOICE", নিচে বিল নম্বরের বারকোড।
    ⓘ মালিকের দেখা নমুনা (২৪ ডিসেম্বর ২০২৬); কাঠামো, সুইচ আর `data-*` চিহ্ন একটাই থার্মাল partial-এ — এখানে কেবল সাজ।
--}}
@include('sales::print.partials.invoice-thermal', ['style' => ['font' => 'hindsiliguri', 'lang' => 'bn', 'header' => 'center', 'rule' => 'dashed', 'items' => 'pos', 'total' => 'double', 'headline' => 'bar', 'barcode' => true, 'size' => 8]])
