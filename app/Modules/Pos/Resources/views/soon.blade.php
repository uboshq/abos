{{-- ⭐ POS কাউন্টার — "শীঘ্রই আসছে" (সেলস ইন্টেলিজেন্সের একই পাতা, একই নকশা; মালিক, ৪ ডিসেম্বর ২০২৬)।
     ⓘ কিছু লেখে না, কিছু পড়ে না; আসল পর্দা এলে এই পাতা সরে যায়। --}}
<x-layouts.app :menu="$menu ?? []">
    <x-slot:title>{{ $title }}</x-slot:title>

    <div class="space-y-4">
        <x-ui.page-header :title="$title" />

        <section class="si-soon" data-pos-soon>
            <div class="si-soon-badge"><x-ui.licon name="hourglass" :size="22" /> {{ __('pos::soon.coming') }}</div>
            <h2 class="si-soon-title">{{ $title }}</h2>
            <p class="si-soon-what">{{ $what }}</p>
            <p class="si-soon-phase">{{ __('pos::soon.step', ['n' => $step]) }}</p>
        </section>
    </div>
</x-layouts.app>
