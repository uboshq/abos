{{-- ⭐ ফাঁক ১৪১ — যন্ত্রাংশ-মডেলের জোড় সরানো (sv24a: টোকেন আর দ্বৈত-জমার পাহারা একসাথে) --}}
<form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('service.fit.destroy', ['fit' => $fit->id]) }}">
    @csrf
    @method('DELETE')
    <button type="submit" class="text-(--color-link) hover:underline">{{ __('service::field.fit_remove') }}</button>
</form>
