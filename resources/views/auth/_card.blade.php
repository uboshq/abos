{{--
    ⭐ লগইন কার্ডের ভিতরটা — অবস্থা ধরে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, "সব পর্দা, ক্রমে")।

    ⓘ একই কার্ড, একই জমিন — কেবল ভিতরটা বদলায়; নতুন পাতা নয়। অবস্থাটা সার্ভার ঠিক করে
    ([[LoginController::card()]], [[PasswordCodeController]]), এখানে কেবল বাছাই:

        sign_in / authenticator   পর্দা ১–২ / ১১   [[auth._form]]
        locked                    পর্দা ৫         [[auth.card.locked]]
        two_step                  পর্দা ১২        [[auth.card.two-step]]
        two_step_backup           পর্দা ১৩        [[auth.card.two-step-backup]]
        mfa_setup / mfa_codes     পর্দা ৯ / ১০    [[auth.card.mfa-setup]] / [[auth.card.mfa-codes]] ([[MfaController::show()]])
        forgot_ask                পর্দা ৬         [[auth.card.forgot-ask]]
        forgot_code               পর্দা ৭         [[auth.card.forgot-code]]
        forgot_new                পর্দা ৮         [[auth.card.forgot-new]]
        passkey_first             পর্দা ১৭/১৮/২০  [[auth.card.passkey-first]] ([[LoginController::card()]])
        passkey_offer / _on       পর্দা ১৪–১৫ / ১৬ [[auth.card.passkey-offer]] / [[auth.card.passkey-on]] ([[PasskeyController]])
        devices                   পর্দা ২৭        [[auth.card.devices]] — চওড়া বোর্ড
        idle                      পর্দা ২৬        [[auth.card.idle]] ([[LogsOutWhenIdle]], [[LoginController::card()]])
        idle_choose               ৮ ডিসেম্বর      [[auth.card.idle-choose]] ([[IdleChoiceController]], [[AsksForIdleMinutesOnce]])
        sso_welcome               পর্দা ২৫        [[auth.card.sso-welcome]] ([[SingleSignOnController::back()]])
        qr_phone                  পর্দা ২২ (ফোন)   [[auth.card.qr-phone]] ([[QrSignInController::open()]]); কম্পিউটারের পপআপ [[auth.card.qr-pop]]
        invite / _done / _dead    আমন্ত্রণ ২–৫     [[auth.card.invite]] / [[auth.card.invite-done]] / [[auth.card.invite-dead]] ([[InviteController]], ৯ ডিসেম্বর)
--}}
@switch($step ?? 'sign_in')
    @case('locked')
        @include('auth.card.locked')
        @break
    @case('two_step')
        @include('auth.card.two-step')
        @break
    @case('two_step_backup')
        @include('auth.card.two-step-backup')
        @break
    @case('mfa_setup')
        @include('auth.card.mfa-setup')
        @break
    @case('mfa_codes')
        @include('auth.card.mfa-codes')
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
    @case('passkey_first')
        @include('auth.card.passkey-first')
        @break
    @case('passkey_offer')
        @include('auth.card.passkey-offer')
        @break
    @case('passkey_on')
        @include('auth.card.passkey-on')
        @break
    @case('devices')
        @include('auth.card.devices')
        @break
    @case('idle')
        @include('auth.card.idle')
        @break
    @case('idle_choose')
        @include('auth.card.idle-choose')
        @break
    @case('sso_welcome')
        @include('auth.card.sso-welcome')
        @break
    @case('qr_phone')
        @include('auth.card.qr-phone')
        @break
    @case('invite')
        @include('auth.card.invite')
        @break
    @case('invite_done')
        @include('auth.card.invite-done')
        @break
    @case('invite_dead')
        @include('auth.card.invite-dead')
        @break
    @default
        @include('auth._form')
@endswitch
