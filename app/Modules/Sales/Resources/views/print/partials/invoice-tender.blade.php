{{--
    ⭐ জমা ও ফেরত — "মোট ৳৭০০ · নগদ জমা ৳১,০০০ · ফেরত ৳৩০০" (MRG, ২১ ডিসেম্বর ২০২৬; [[InvoiceExtra::tenderLine()]])।
    চাই (ঐচ্ছিক): $tenderInvoice, $paper। ফেরত না থাকলে কিছুই নয় — রাখা বিল, পরে শেষ করা বিল, ঠিক টাকার বিল।
    ⛔ কেবল কাগজের কথা: খাতায় আদায় বিলের টাকাই।
--}}
@php($tenderText = isset($tenderInvoice) ? $tenderInvoice->extra?->tenderLine((string) $tenderInvoice->total, fn (string $a): string => isset($paper) ? (string) $paper->money(\App\Core\Support\Money::format($a)) : \App\Core\Support\Money::format($a)) : null)
@if ($tenderText !== null)
    <div class="small" data-tender>{{ $tenderText }}</div>
@endif
