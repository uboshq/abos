{{--
    ⭐ দ্বিতীয় ফাঁক ৭ — গ্রাহকের দিক: ভাগ করা PDF ([[DocPublicController]])। ⛔ কেবল কাগজটা আর কোম্পানির নাম: কে পাঠাল, কোন রেকর্ড — দেখানো হয় না।
--}}
<x-auth.plain :title="$doc->title" :lead="$company?->name() ?? ''">
    <iframe src="{{ route('crm.doc.file', $token) }}" title="{{ $doc->title }}" class="h-[70vh] w-full rounded-(--radius-field) border border-(--color-border)"></iframe>
    <p class="mt-3 text-sm"><a class="text-(--color-link) underline" href="{{ route('crm.doc.file', $token) }}" download>{{ __('crm::doc.download') }}</a></p>

    <span hidden data-doc-beat="{{ route('crm.doc.beat', $token) }}" data-view="{{ $view->public_id }}" data-csrf="{{ csrf_token() }}"></span>
    <script src="{{ asset('crm-doc-beat.js') }}" nonce="{{ \App\Core\Support\Csp::nonce() }}" defer></script>
</x-auth.plain>
