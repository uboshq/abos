{{--
    ২৬ · মোনো সাহসী ক্লাসিক — ২২ (মোনো সাহসী ২০২৬)-এর সবকিছু, তিন বদলে। মালিক, ৩০ সেপ্টেম্বর ২০২৬:
    সারাংশের পট্টি বাদ; বিলের তারিখ-নম্বর-ধরন DETAILS ঘরে; উপরে ডানের "INVOICE" আরও সুন্দর অক্ষরে।
    ⓘ অক্ষর `$titleFont` — mPDF-এর নিজের হরফ (freeserif · dejavuserif · dejavuserifcondensed), বাইরের হরফ লাগে না।
    ⓘ সুইচ আর `data-*` চিহ্ন ভাগের partial-এ ([[InvoicePaperView]])।
--}}
@include('sales::print.partials.invoice-mono-bold-classic', ['lang' => \App\Core\Support\PaperLanguage::pin('en')])
