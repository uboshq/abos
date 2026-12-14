{{--
    ⭐ Managio-র লগইনের তিনটা সমান কাচের বাক্স (মালিক, ১৩ ডিসেম্বর ২০২৬, নমুনা ৯ ok) — [[auth.signin]] login_brand = managio।
    বাঁয়ে ABOS-এর জীবন্ত লোগো + সংস্করণ, নিচে প্রকাশ/হালনাগাদ; মাঝে "A product of" UBOS, নিচে পুরো নাম; ডানে "Powered by" UNIVER,
    নামের ঠিক নিচে স্লোগান। ⓘ তিনটার মাপ এক, লেখা মাঝখানে; লোগো আর স্লোগানের চওড়া মেলানো ([[signin-glass.css]] .mg-box)।
--}}
<div class="mg-box mg-box--v">
    <div class="mg-l1">
        <x-brand.live-logo class="mg-live" :abos="true" />
        <b class="tabular-nums" data-release-line>ABOS Version {{ \App\Core\Support\Release::padded() }}</b>
    </div>
    <p class="mg-l2 tabular-nums" data-release-dates>
        @if (\App\Core\Support\Release::shownDate() !== '')
            {{ __('core.brand.released') }} {{ \App\Core\Support\Release::shownDate() }}
        @endif
        @if (\App\Core\Support\Release::updatedDate())
            · {{ __('core.brand.updated') }} {{ \App\Core\Support\Release::updatedDate() }}
        @endif
    </p>
</div>
<div class="mg-box mg-box--p" lang="en">
    <div class="mg-l1">A product of <img src="{{ asset('brand/managio/ubos.png') }}" alt="UBOS"></div>
    <p class="mg-l2">Univer Business Operating System</p>
</div>
<div class="mg-box mg-box--u" lang="en">
    <div class="mg-l1">
        {{ __('core.brand.powered_by') }}
        <img src="{{ asset('brand/univer-mark.png') }}" alt="" aria-hidden="true">
        <span class="mg-nm"><b>{{ __('core.brand.powered_by_name') }}</b><em>{{ __('core.brand.powered_by_slogan') }}</em></span>
    </div>
</div>
