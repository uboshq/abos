{{-- ⓘ খসড়া মডেল প্রকাশ — তালিকার সারির ডান ঘরে --}}
<form method="POST" action="{{ route('platform.catalog.publish', $m) }}">@csrf<x-ui.button tone="secondary" type="submit">{{ __('platform.catalog_publish') }}</x-ui.button></form>
