{{--
    ⭐ মালিকের সব প্রতিষ্ঠান, ব্র্যান্ড আর পণ্যের হালকা লোগো, লগইনের জমিনে (মালিক, ২ ডিসেম্বর ২০২৬; NEXUS-এর "লগইন — লিকুইড গ্লাস
    (Univer), চূড়ান্ত নমুনা" — "অন্যান্য প্রতিষ্ঠান যেগুলো আছে এগুলো সবগুলো লোগো এখানে অ্যাড করবে", "ubosbd.com এর মধ্যে যে প্রোডাক্টের
    লোগোগুলো আছে সবগুলো")। ক্রম আর শ্রেণি নমুনার হুবহু।
    ⓘ জায়গা ঠিক করে [[signin-watermarks.js]] — মাপা ঘর, দুই পাশে আয়নার মতো; কোনো লোগো অন্যটার উপরে, বৃত্তের ভিতরে, কার্ড বা
       কোণের বোতামের নিচে, বা পর্দার কিনারায় কাটা পড়ে না — জায়গা না থাকলে লুকায়। ভারী: ব্র্যান্ড .৩০, প্রতিষ্ঠান .২৬, পণ্য .২০, বাকি .১০।
    ⛔ জমিন ABOS-এরই (মুক্তা-সাদা, টিয়া বৃত্ত, "A" জলছাপ) — "নিচের ব্যাকগ্রাউন্ড এগুলো সবগুলাই ঠিক থাকবে"।
--}}
@php
    $wm = [
        ['edge', 'wm-side.svg'], ['top', 'wm-stacked.svg'], ['edge', 'wm-middle.svg'], ['edge', 'wm-sign.svg'],
        ['edge', 'ubd-en-full.svg'], ['edge', 'ubd-bn-full.svg'], ['edge', 'univer-english-lockup.svg'], ['edge', 'univer-bangla-lockup.svg'],
        ['edge', 'globe.svg'], ['edge', 'globe.svg'], ['edge', 'wm-side.svg'],
        ['br', 'brand-wellbite.png'], ['br', 'brand-tooyumm.png'], ['br', 'brand-kame.png'], ['br', 'brand-rid.png'],
        ['br mul', 'brand-tooyumm-bn.jpg'], ['br mul', 'brand-tooyumm-en.jpg'], ['br', 'brand-cares.png'], ['br', 'brand-jomdut.png'],
        ['br org', 'org-adi-mark.png'], ['br org', 'org-adi.png'], ['br org', 'org-ubos.png'], ['br org', 'org-avatrade.png'], ['br org mul', 'org-tradedepot.jpg'],
        ['pr', 'prod-ava.png'], ['pr', 'prod-abos.png'], ['pr hl', 'prod-abos-si.png'], ['pr', 'prod-manager.png'], ['pr', 'prod-nexus.png'],
        ['pr mul', 'prod-ubos-dms.png'], ['pr', 'prod-craftkit.png'], ['pr hl', 'prod-safar.png'], ['pr hl', 'prod-retail-pos.png'],
        ['pr', 'prod-pharma-erp.png'], ['pr', 'prod-healthcare.png'], ['pr', 'prod-garments-erp.png'], ['pr', 'prod-dropnest.png'],
        ['pr hl', 'prod-worklens.png'], ['pr hl', 'prod-pharma-sfa.png'], ['pr', 'prod-depot.png'], ['pr', 'prod-dealership.png'],
        ['pr big', 'prod-online-sales.png'],
    ];
@endphp
@foreach ($wm as [$kind, $file])
    {{-- ⓘ ছবি নামে পাতা পুরো খোলার পরে ([[bootWatermarks]]; data-src) — ৪২টা লোগো (~১.৪ MB) প্রথম পর্দার সাথে লড়ত (মোবাইল Lighthouse, ৯ ডিসেম্বর ২০২৬: LCP 5.1s); জায়গা না পাওয়া পর্যন্ত লুকানোই থাকে, তাই চেহারা একই --}}
    <img data-src="{{ asset('brand/wm/'.$file) }}" alt="" decoding="async" data-wm="{{ $kind }}" class="sig-wm" style="display: none">
@endforeach
