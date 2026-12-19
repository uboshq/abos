{{--
    বিশ্ব-মানক (ইংরেজি) — সারা বিশ্বে সবচেয়ে চালু বিলের গড়ন; কাঠামো [[invoice-world]]-এ, বাংলা রূপ `world_standard_bn`।
--}}
@include('sales::print.partials.invoice-world', ['lang' => \App\Core\Support\PaperLanguage::pin('en')])
