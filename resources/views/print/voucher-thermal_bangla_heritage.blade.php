{{--
    থার্মাল ৮০মিমি · ভাউচার · ১৬ · পুরো বাংলা (আমাদের বাছাই)। একই নম্বরের নকশা বিল-ভাউচার-চালানে একই সাজের।
    ⓘ কাঠামো, সুইচ আর `data-*` চিহ্ন partial-এ; এখানে কেবল সাজ ([[PaperLook]])।
--}}
@include('print.partials.voucher-look-thermal', ['look' => ['accent' => '#8b1e1e', 'lang' => \App\Core\Support\PaperLanguage::pin('bn'), 'head' => 'center', 'table' => 'grid', 'amount' => 'line', 'cards' => 'box', 'tint' => '#fbf1f1', 'size' => 'thermal']])
