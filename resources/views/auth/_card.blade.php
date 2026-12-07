{{--
    ⭐ লগইন কার্ডের ভিতরটা — অবস্থা ধরে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, "সব পর্দা, ক্রমে")।

    ⓘ একই কার্ড, একই জমিন — কেবল ভিতরটা বদলায়; নতুন পাতা নয়। অবস্থাটা সার্ভার ঠিক করে
    ([[LoginController::card()]], [[PasswordCodeController]]), এখানে কেবল বাছাই:

        sign_in / authenticator   পর্দা ১–২ / ১১   [[auth._form]]
        locked                    পর্দা ৫         [[auth.card.locked]]
        two_step                  পর্দা ১২        [[auth.card.two-step]]
        forgot_ask                পর্দা ৬         [[auth.card.forgot-ask]]
        forgot_code               পর্দা ৭         [[auth.card.forgot-code]]
        forgot_new                পর্দা ৮         [[auth.card.forgot-new]]
--}}
@switch($step ?? 'sign_in')
    @case('locked')
        @include('auth.card.locked')
        @break
    @case('two_step')
        @include('auth.card.two-step')
        @break
    @case('forgot_ask')
        @include('auth.card.forgot-ask')
        @break
    @case('forgot_code')
        @include('auth.card.forgot-code')
        @break
    @case('forgot_new')
        @include('auth.card.forgot-new')
        @break
    @default
        @include('auth._form')
@endswitch
