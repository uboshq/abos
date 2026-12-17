{{--
    ⭐ সার্ভিসের ফাঁক ৮২ — তালিকা থেকে বাছা কাজগুলোর ট্যাগ একসাথে: প্রতিটা আলাদা স্টিকার (এক পাতায় একটা)।
--}}
@foreach ($jobs as $job)
    @if (! $loop->first)
        <pagebreak />
    @endif
    @include('service::print.tag', ['job' => $job])
@endforeach
