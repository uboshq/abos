{{--
    ⭐ Material রূপের রঙের ধাঁচ — প্রোফাইল মেনু (মালিক, ৩ ডিসেম্বর ২০২৬: "বেগুনি, নীল, গুগলের যে কালারগুলো আছে সবগুলোই যাতে দেওয়া যায়")।
    Google-এর নিয়মে: একটা বীজ রং → পুরো M3 রঙের ভূমিকা, আলো ও অন্ধকার ([[material-colors.css]])। ডিফল্ট বেগুনি = M3 baseline।
    ⓘ চাপলে সাথে সাথে পুরো পাতা বদলায়, আর সার্ভারে জমা ([[MaterialColorsController]]) — অন্য কম্পিউটার বা ফোনেও একই।
    ⓘ ছোট গোলের রং CSS-এ (`[data-m3-swatch]`) — Blade-এ রং লেখা নিষেধ।
--}}
@php
    $chosen = \App\Core\Support\MaterialColors::chosen(auth()->user());
@endphp
<div data-m3-colors x-data="materialColors" data-url="{{ route('look.material') }}"
     class="border-t border-(--color-border) px-3 py-2 text-sm" role="group" aria-label="{{ __('material.colour') }}">
    <p class="mb-1.5 font-semibold">{{ __('material.colour') }}</p>
    <div class="grid grid-cols-6 gap-1.5">
        @foreach (\App\Core\Support\MaterialColors::ALL as $key)
            <button type="button" data-m3-swatch="{{ $key }}" aria-pressed="{{ $chosen === $key ? 'true' : 'false' }}"
                    title="{{ __('material.'.$key) }}" aria-label="{{ __('material.'.$key) }}" @click="pick"
                    class="size-9 rounded-full"></button>
        @endforeach
    </div>

    {{-- ⭐ মেনু খোলার ধরন — দুইটাই Google-এর নিয়মে (M3 Navigation rail: standard / modal expanded rail); যে যেটা পছন্দ করে --}}
    @php
        $rail = \App\Core\Support\MaterialColors::railOf(auth()->user());
    @endphp
    <p class="mb-1.5 mt-3 font-semibold">{{ __('material.rail') }}</p>
    <div class="grid grid-cols-2 gap-1.5" data-m3-rail-pick>
        @foreach (\App\Core\Support\MaterialColors::RAIL_MODES as $mode)
            <button type="button" data-m3-rail-mode="{{ $mode }}" aria-pressed="{{ $rail === $mode ? 'true' : 'false' }}" @click="pickRail($event)"
                    class="min-h-9 rounded-full border border-(--color-border) px-2 text-xs font-medium">{{ __('material.rail_'.$mode) }}</button>
        @endforeach
    </div>
</div>
