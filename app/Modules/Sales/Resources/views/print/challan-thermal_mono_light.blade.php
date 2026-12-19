{{--
    থার্মাল ৮০মিমি · চালান · মোনো ক্লাসিক হালকা (ইংরেজি) — A4-এর সাদা-কালো রোল-রূপ ([[PaperLook]])।
--}}
@include('sales::print.partials.challan-look-thermal', ['look' => ['accent' => '#000000', 'ink' => '#000000', 'head' => 'left', 'table' => 'underline', 'amount' => 'line', 'cards' => 'plain', 'lang' => \App\Core\Support\PaperLanguage::pin('en'), 'size' => 'thermal']])
