{{--
    থার্মাল ৮০মিমি · চালান · মোনো ক্লাসিক হালকা (বাংলা) — A4-এর সাদা-কালো রোল-রূপ ([[PaperLook]])।
--}}
{{-- ⭐ বাংলা নকশা — লেখা বাংলায়, টাকা আর সংখ্যা ইংরেজি অঙ্কে (মালিক, ২৪ অক্টোবর ২০২৬: "বাংলা কাগজে টাকা ইংরেজি অঙ্কে থাকবে, শুধু কথায় লেখা টাকা বাংলায়" — "ok"; ১০ অক্টোবরের বাংলা-অঙ্ক নিয়ম বদলায়) --}}
@include('sales::print.partials.challan-look-thermal', ['look' => ['accent' => '#000000', 'ink' => '#000000', 'head' => 'left', 'table' => 'underline', 'amount' => 'line', 'cards' => 'plain', 'lang' => \App\Core\Support\PaperLanguage::pin('bn'), 'size' => 'thermal']])
