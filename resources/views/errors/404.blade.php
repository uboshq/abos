{{-- ⭐ এক শাখার কোম্পানির বন্ধ পাতা নিজের কথা বলে — কেন নেই, আর কোথায় প্যাকেজ বাড়ানো যায় ([[Tenancy::hides()]]; ২০ ডিসেম্বর ২০২৬).
     ⓘ কেবল ওই একটা বার্তা — বাকি ৪০৪-এর ভিতরের লেখা (ইংরেজি, কারিগরি) পর্দায় আসে না। --}}
@php
    $said = isset($exception) ? (string) $exception->getMessage() : '';
    $oneBranch = $said !== '' && $said === __('core.single_branch.closed');
@endphp
@include('errors.layout', [
    'code' => '404',
    'title' => __('core.error.title_404'),
    'body' => $oneBranch ? $said : __('core.error.body_404'),
])
