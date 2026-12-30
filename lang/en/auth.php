<?php

declare(strict_types=1);

return [
    /*
     * One failure message for every case — section 16.5. Telling somebody
     * "no such user" separately from "wrong password" hands an attacker the
     * user list first and lets them spend their attempts only on real names.
     */
    'failed' => 'Incorrect username or password.',
    'throttle' => 'Too many attempts. Try again in :seconds seconds.',
    'locked' => 'Too many failed attempts. Try again in :minutes minutes.',

    'welcome_back' => 'Welcome back',

    /* Greeting by time of day, on the quiet door (/signin). */
    /* Link back to the full page from the quiet door. */

    'greeting' => [
        'morning' => 'Good morning',
        'afternoon' => 'Good afternoon',
        'evening' => 'Good evening',
    ],
    'sign_in_to_workspace' => 'Log in to your workspace',
    'awaits_you' => "Today's books are waiting for you",
    'sign_in' => 'Log in',
    'authenticating' => 'Authenticating…',

    'identifier' => 'Username, email or mobile',
    'password' => 'Password',
    'show_password' => 'Show password',
    'hide_password' => 'Hide password',
    'caps_lock_on' => 'Caps Lock is on',
    'remember_device' => 'Remember this device',
    'forgot_password' => 'Forgot password?',
    'back_to_sign_in' => 'Back to log in',
    'email' => 'Email address',
    'new_password' => 'New password',
    'confirm_password' => 'Type the new password again',
    'password_rule' => 'At least 8 characters (12 for a super admin), including at least one letter and one number.',

    /*
     * Conditional wording — "if". Saying "we have sent it" would itself be
     * a fact: that the address exists. Anyone could then count the staff
     * list one address at a time. This sentence gives the same comfort and
     * leaks nothing.
     */
    'forgot_title' => 'Get your password back',
    'forgot_lead' => 'Give us your email address and we will send a link for setting a new password.',
    'forgot_submit' => 'Send the link',
    'forgot_sending' => 'Sending…',
    'forgot_sent' => 'If that address is in our books, a link for setting a new password has been sent. Check your inbox, and the spam folder too.',

    /*
     * The only honest path for someone with no real mailbox. A depot
     * worker's email is often on paper only — an address nobody opens.
     * The letter goes nowhere for them, and without this line they would
     * sit watching an inbox all day.
     */
    'forgot_no_mail' => 'If no email arrives, ask your manager — they can set your password directly.',

    'reset_title' => 'Set a new password',
    'reset_lead' => 'This link works once, and only for a short while.',
    'reset_submit' => 'Set the password',
    'reset_saving' => 'Saving…',

    /*
     * One message for two different failures. The broker says "no user
     * with that email" and "invalid token" separately, but this screen can
     * be reached without a valid token — so separate messages would reopen
     * the very enumeration hole the first step closes.
     */
    'reset_link_dead' => 'That link no longer works — it has either expired or already been used. Ask for a new one.',
    'reset_done' => 'Your new password is set. Log in with it now.',

    /* The letter itself — [[PasswordResetLink]] and `mail.password_reset`. */
    'reset_mail_subject' => 'Set your password — UBOS',
    'reset_mail_heading' => 'Password reset request',
    'reset_mail_greeting' => ':name, this was requested for your account.',
    'reset_mail_body' => 'Press the button below to set a new password. The link stops working after :minutes minutes, and after one use.',
    'reset_mail_button' => 'Set a new password',
    'reset_mail_fallback' => 'If the button does not work, copy this address into your browser:',
    'reset_mail_ignore' => 'If you did not ask for this, there is nothing to do — leave the link alone and your old password keeps working.',

    /*
     * ⓘ `coming_soon` used to live here — removed 13 Sep 2026.
     *
     * Its own note said the key would go once SMTP arrived and a real link
     * could take its place. That day came: the link now works
     * (`password.request`), so the badge has no job left.
     *
     * ⚠️ Removed from BOTH languages — leaving it in one would turn
     * [[BothLanguagesSayTheSameThingTest]] red, and rightly so.
     */

    'code' => 'Code from your app',
    'code_hint' => 'The six digits from your authenticator app, or one recovery code.',
    'code_needed' => 'Two-step login is on for this account — enter the code.',
    'code_wrong' => 'That code did not match. The app changes it every 30 seconds — read the current one.',
    'mfa_title' => 'Two-step login',
    'mfa_subtitle' => 'Your password plus a code from your phone — the books stay shut even if the password leaks',
    'mfa_why' => 'Right now a single password is the only lock on your books. Anyone who learns it has every bill, every cost price and every bank balance. With two-step on, knowing the password is not enough without your phone.',
    'mfa_turn_on' => 'Turn it on',
    'mfa_turn_off' => 'Turn it off',
    'mfa_is_on' => 'Two-step login is on.',
    'mfa_off' => 'Two-step login has been turned off.',
    'mfa_turn_off_first' => 'Two-step login is on. To set it up again, first turn it off with your password.',
    'mfa_step_one' => '1 · Put this key into your app',
    'mfa_step_one_note' => 'In Google Authenticator or any authenticator app, choose "enter a setup key" and type this. It needs no internet.',
    'mfa_step_two' => '2 · The code your app is showing',
    'mfa_confirm' => 'Check it and turn on',
    'confirm_with_password' => 'Enter your password to confirm',
    'password_wrong' => 'That password did not match.',
    'recovery_title' => 'Recovery codes — write these down now',
    'recovery_note' => 'If the phone is lost or broken, any one of these gets you in. Each works once, and once you leave this page they can never be shown again.',
    'recovery_left' => '{0} No recovery codes left — a lost phone would lock you out|{1} Only 1 recovery code left|[2,*] :count recovery codes left',

    'no_company' => 'Your login is correct, but you have not been added to a company yet. Ask your manager.',

    'dismissed' => 'Your account has been switched off, so you have been logged out. If this looks wrong, ask your manager.',
    'password_changed_elsewhere' => 'Your password was changed somewhere else, so this session has ended. Log in again with the new password.',
    'two_step_required' => 'Two-step login is required for a super admin. Set it up first; the rest of the screens open after that.',
    'try_again_shortly' => 'The server is busy for a moment — it will try again in a few seconds. You are still signed in.',
    'two_step_set_up_on_web_first' => 'Two-step login is required for your account but is not set up yet. Log in on the web first and set it up, then log in on the phone.',
    'two_step_reset_done' => 'Their two-step login has been reset. They will set it up again on their next login.',
    'two_step_reset_needs_reason' => 'Say why you are resetting it — this is the answer that stays in the audit trail.',
    'two_step_reset_not_self' => 'Your own two-step cannot be reset from here — use your own screen with your password.',
    'mfa_or_type' => 'If the camera will not read it, type the key below',
    'mfa_uri_hint' => 'Opening this link on the phone adds it to the app directly.',
    'two_step_now_required' => 'Two-step login is now required for this user. They will get the setup page on their next visit.',
    'two_step_now_off' => 'Two-step login is off, and the reason is in the audit trail.',
    'two_step_state_on' => 'On',
    'two_step_state_pending' => 'Not set up',
    'two_step_state_off' => 'Off',
    'two_step_turn_on' => 'Require two-step',
    'two_step_turn_off' => 'Turn two-step off',
    'two_step' => 'Two-step',

    /*
     * The new login card — the owner's approved sample, 7 Dec 2026. A separate `card.*` group: the older keys are read
     * by the portal and other screens, so their wording stays.
     */
    'card' => [
        'identifier' => 'Email, mobile or username',
        'password' => 'Password',
        'password_write' => 'Enter password',
        'hold_to_show' => 'Hold to show',
        'keep_open' => 'Keep it shown',
        'keep_closed' => 'Hide it again',
        'caps' => 'Caps Lock is on',
        'remember' => 'Remember me',
        'forgot' => 'Forgot password?',
        'enter' => 'Sign in',
        'entering' => 'Checking…',
        'or' => 'or',
        'other_ways' => 'Other ways to sign in',
        'via_authenticator' => 'Code from Google Authenticator',
        'way_off' => 'This is not set up yet — it does not work for now',
        'authenticator_title' => 'Sign in with Authenticator',
        'authenticator_hint' => 'The 6 digits from your Authenticator app (they change every 30 seconds)',
        'trust' => "Don't ask again on this computer for :days days",
        'other_way_back' => '← Other ways',
        'code_label' => '6-digit code',
        'two_step_title' => 'Two-step check',
        'two_step_lead' => 'Enter the 6-digit code from your Authenticator app',
        'verify' => 'Verify',
        'checking' => 'Checking…',
        'saving' => 'Changing…',
        'change' => 'Change',
        'change_label' => 'Sign in with another name',
        'locked_title' => 'Locked for :minutes minutes',
        'locked_lead' => 'A wrong password was entered :tries times in a row. The account is locked for a while to keep it safe.',
        'locked_timer' => 'You can try again after',
        'locked_forgot' => 'Forgot password? Set a new one',
        'locked_not_me' => 'Was it not you? Tell your administrator — a warning has also gone to the account’s email.',
        'locked_other' => '← Sign in with another name',
        'forgot_title' => 'Set a new password',
        'forgot_lead' => 'Enter your email, mobile or username — we will send a code',
        'send_code' => 'Send the code',
        'sending' => 'Sending…',
        'back' => '← Back to sign in',
        'code_sent_title' => 'Code sent',
        'code_life' => 'valid for :minutes minutes',
        'no_code' => 'No code?',
        'send_again' => 'Send again',
        'send_again_in' => 'Send again (:seconds seconds)',
        'sent_again' => 'A new code has been sent — the earlier one no longer works.',
        'new_title' => 'Enter a new password',
        'new_password' => 'New password',
        'again_label' => 'Type it again',
        'matches' => 'They match',
        'change_password' => 'Change password',
        'others_out' => 'After the change, every other device will be signed out.',
        'strength_weak' => 'Weak',
        'strength_fair' => 'Fair',
        'strength_strong' => 'Strong ✓',
        'strength_length' => ':count characters',
        'strength_cases' => 'upper and lower case',
        'strength_digit' => 'a number',
        'strength_symbol' => 'a symbol',
        'strength_label' => 'How strong the password is',
        // ⭐ phase kha — "N tries left", two-step setup, backup codes (owner sample, 7 Dec 2026, screens 4, 9, 10, 13)
        'tries_left' => '{1} You can try once more.|[2,*] You can try :count more times.',
        'setup_title' => 'Turn on two-step verification',
        'setup_lead' => 'Open Google Authenticator or Microsoft Authenticator on your phone and scan this QR',
        'setup_qr' => 'QR for the Authenticator app',
        'setup_type' => 'If it will not scan, type this key:',
        'setup_go' => 'Turn on',
        'setup_later' => '← Later',
        'codes_title' => 'It is on — keep your backup codes',
        'codes_lead' => 'If the phone is lost, these get you in. Each one works once.',
        'codes_copy' => 'Copy',
        'codes_copied' => 'Copied',
        'codes_download' => 'Download (.txt)',
        'codes_saved' => 'I have kept the codes somewhere safe',
        'codes_done' => 'Done',
        'codes_once' => 'Once you leave this page the codes can never be shown again.',
        'codes_file_head' => ':app — backup codes for two-step login (:date). Each one works once.',
        'backup_ask' => 'No phone with you?',
        'backup_link' => 'Use a backup code',
        'backup_title' => 'Enter a backup code',
        'backup_lead' => 'Any one of the :total codes you kept when you turned it on',
        'backup_label' => 'Backup code',
        'backup_after' => '{0} This code will now be used up, and it is the last one — sign in and set up two-step again.|{1} This code will now be used up. 1 will be left.|[2,*] This code will now be used up. :count will be left.',
        'backup_none' => 'No backup codes are left. Ask an administrator to reset your two-step login.',
        'backup_back' => '← Back to Authenticator',
        // ⭐ phase ga — fingerprint or face (passkey) (owner sample, 7 Dec 2026, screens 3, 14-18, 20)
        'passkey_icon' => 'Fingerprint or face',
        'passkey_finger' => 'With fingerprint',
        'passkey_face' => 'With face',
        'passkey_choose' => 'How to unlock',
        'passkey_enter' => 'Sign in with fingerprint or face',
        'or_password' => 'or password',
        'password_enter' => 'Sign in with password',
        'other_ways_line' => 'Other ways:',
        'other_ways_list' => 'Authenticator',
        'passkey_waiting' => 'Show your face or touch the sensor…',
        'passkey_waiting_setup' => 'Show your face or touch the sensor in the computer\'s window…',
        'cancel' => 'Cancel',
        'passkey_failed' => 'Fingerprint or face did not match, or it was cancelled. Try again, or use your password.',
        'try_again' => 'Try again',
        'passkey_unsupported' => 'This browser cannot sign in with fingerprint or face — use your password.',
        'offer_title' => 'Sign in with :lock next time?',
        'offer_lead' => 'No password needed — the computer\'s own lock opens it: face, fingerprint or PIN, whichever is on.',
        'offer_yes' => 'Yes, turn it on',
        'offer_not_now' => 'Not now',
        'offer_never' => 'Don\'t ask again',
        'lock_windows' => 'Windows Hello',
        'lock_apple' => 'Touch ID or Face ID',
        'lock_other' => 'fingerprint or face',
        'passkey_on_title' => 'Fingerprint or face is on',
        'passkey_on_where' => 'This computer: :device · :date',
        // ⭐ মিলে গেলে (পর্দা ১৯) আর অনেকক্ষণ কিছু না করলে (পর্দা ২৬) — মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬
        'idle_title' => 'Signed out for your safety',
        'idle_lead' => 'Nothing was done for :minutes minute. Sign in again to return to the page you were on.|Nothing was done for :minutes minutes. Sign in again to return to the page you were on.',
        'idle_capped_lead' => ':hours hours have passed since you signed in — for your safety, sign in again. You will return to the page you were on.',
        'welcome' => 'Welcome, :name',
        'opening' => 'Opening your dashboard…',
        'last_sign_in' => 'Last sign-in:',
        'last_today' => 'Today :time',
        'last_yesterday' => 'Yesterday :time',
        'last_day' => ':date :time',
        'not_me' => 'This wasn’t me',
        'go_dashboard' => 'Go to the dashboard',
        'devices_hint' => 'To see every device:',
        'devices_path' => 'Profile › My devices',
        'passkey_add_failed' => 'It could not be turned on — try again, or later from Profile › My devices.',
        'passkey_off' => 'Fingerprint sign-in is off in this company. Use your password, or tell the administrator.',
        // ⭐ ফোনে QR দিয়ে ঢোকা (পর্দা ২১–২২) — মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬
        'qr_icon' => 'Phone QR',
        'qr_title' => 'Sign in with your phone',
        'qr_new_in' => 'New code in :seconds seconds',
        'qr_loading' => 'Getting the code…',
        'qr_step_1' => 'Scan this code with the phone camera or the UBOS app',
        'qr_step_2' => 'If you are signed in to UBOS on the phone, the approval page opens',
        'qr_step_3' => 'After the scan a number appears here — pick it on the phone',
        'qr_pick' => 'Pick this number on your phone',
        'qr_waiting_phone' => 'Waiting for the phone…',
        'qr_denied' => 'It was refused on the phone. Show a new code to try again.',
        'qr_failed' => 'Could not sign in — show a new code and try again, or use your password.',
        'qr_tired' => 'The code was open for a long time, so it has stopped.',
        'qr_again' => 'Show a new code',
        'qr_close' => 'Close',
        'qr_phone_title' => 'Approve a computer sign-in',
        'qr_browser' => 'Browser',
        'qr_where' => 'From',
        'qr_where_unknown' => 'Not known',
        'qr_company' => 'Company',
        'qr_time' => 'Time',
        'qr_now' => 'Just now',
        'qr_which' => 'The number on the computer screen',
        'qr_not_me' => 'No, it’s not me',
        'qr_approve' => 'Approve',
        'qr_done_title' => 'Approved',
        'qr_done_lead' => 'The computer signs itself in. You can close this page now.',
        'qr_wrong_title' => 'The number did not match',
        'qr_wrong_lead' => 'For your safety the sign-in was cancelled. If it was you, show a new code on the computer and scan again.',
        'qr_denied_title' => 'Refused',
        'qr_denied_lead' => 'The computer cannot sign in. If you did not scan it yourself, change your password.',
        'qr_expired_title' => 'This code no longer works',
        'qr_expired_lead' => 'Show a new code on the computer and scan again.',
        'qr_off_title' => 'Phone QR sign-in is off in this company',
        'qr_off_lead' => 'An administrator can turn it on in System admin › Ways to sign in. Use your password on the computer.',
        'qr_taken_title' => 'Someone else scanned this code',
        'qr_taken_lead' => 'Show a new code on the computer and try again.',
    ],

    'two_step_expired' => 'That took too long — start again with your password.',
    'reset_code_dead' => 'That code no longer works — start again.',
    'reset_code_wrong' => 'That code did not match. Check the 6 digits in the email and try again.',
    'reset_code_sent_generic' => 'If that name is in our books, a 6-digit code has gone to its email',
    'reset_code_sent_to' => 'A 6-digit code has gone to :address (if that address is in our books)',
    'reset_same_password' => 'That is your current password — choose a new one.',
    'code_mail_subject' => ':code — your UBOS password code',
    'code_mail_heading' => 'Code for a new password',
    'code_mail_body' => 'Enter these 6 digits on the sign-in screen. The code works for :minutes minutes, and only once.',
    'code_mail_ignore' => 'If you did not ask for this, there is nothing to do — without the code your old password keeps working.',
    'lock_mail_subject' => 'Repeated wrong passwords on your UBOS account',
    'lock_mail_heading' => 'Account locked for :minutes minutes',
    'lock_mail_body' => 'A wrong password was entered :tries times in a row on your account, so signing in is blocked for :minutes minutes.',
    'lock_mail_where' => 'When: :at · From: :device · IP :ip',
    'lock_mail_advice' => 'If this was not you, set a new password and tell your administrator. If it was you, there is nothing to do — you can sign in again once the time is up.',
    /*
     * ⭐ Profile › My devices and sign-ins (owner login sample, 7 Dec 2026, screen 27).
     */
    'devices' => [
        'title' => 'My devices and sign-ins',
        'add' => '+ Add this device',
        'adding' => 'Adding…',
        'col_device' => 'Device',
        'col_kind' => 'Kind',
        'col_added' => 'Added',
        'col_used' => 'Last used',
        'col_action' => 'Action',
        'kind_passkey' => 'Fingerprint or face',
        'kind_phone' => 'Phone · app',
        'kind_trusted' => 'No code — :days days',
        'kind_authenticator' => 'Two-step verification',
        'authenticator' => 'Authenticator app',
        'remove' => 'Remove',
        'sign_out' => 'Sign out',
        'change' => 'Change',
        'turn_on' => 'Turn on',
        'never' => '—',
        'empty' => 'No device has been added yet.',
        'remove_confirm' => 'This device will no longer sign you in. Remove it?',
        'removed' => 'Removed.',
        'new_codes' => 'Make :count new ones',
        'new_codes_confirm' => 'Enter your password — every old backup code stops working',
        'make' => 'Make',
        'codes_left' => '{0} Backup codes: none left|{1} Backup codes: 1 left|[2,*] Backup codes: :count left',
        'new_codes_title' => 'New backup codes',
        'not_me_title' => 'Wasn’t the last sign-in yours?',
        'not_me_lead' => 'Change your password now, and remove any phone, computer or key below that you don’t recognise.',
        'change_password' => 'Change password',
        'unsupported' => 'This browser cannot add fingerprint or face.',
    ],
    /*
     * ⭐ Signing out when idle — each person's own minutes (owner, 8 Dec 2026; [[IdleClock]], [[IdleChoiceController]]).
     */
    'idle' => [
        'choose_title' => 'Sign out after how long without activity?',
        'choose_lead' => 'If you leave the computer open, nobody else should see your books. Signing back in with your fingerprint or face is quick.',
        'choose_legend' => 'Sign out when idle',
        'choose_save' => 'Keep this',
        'choose_saving' => 'Saving…',
        'choose_later_note' => 'You can change it later in your profile.',
        'minutes_unit' => 'min',
        'minutes' => ':n minutes',
        'recommended' => ':n minutes (recommended)',
        'company_max' => 'Your company allows at most :n minutes.',
        'profile_title' => 'Sign out when idle',
        'profile_note' => 'After this long without activity you are signed out for your safety. Even while working, you sign in again :hours hours after signing in.',
        'saved' => 'Saved — :n minutes.',
        'warn_title' => 'You will be signed out soon',
        'warn_lead' => 'You will be signed out in :seconds seconds.',
        'warn_stay' => 'Stay signed in',
        'warn_leave' => 'Sign out now',
    ],

    /*
     * ⭐ Google · Microsoft · office SSO — login sample, 7 Dec 2026, screens 1, 24, 25, 27, 28 ([[SingleSignOn]]).
     */
    'sso' => [
        'name' => ['google' => 'Google', 'microsoft' => 'Microsoft', 'oidc' => 'Office SSO', 'any' => 'SSO'],
        'button' => ['google' => 'Sign in with Google', 'microsoft' => 'Sign in with Microsoft', 'oidc' => 'Sign in with office SSO'],
        'again' => ['google' => 'Another Google account', 'microsoft' => 'Another Microsoft account', 'oidc' => 'Try office SSO again'],
        'which' => 'We could not tell which office :provider to use. Type your office email in the name box and press it again.',
        'expired' => 'The return from :provider took too long. Please try again.',
        'cancelled' => 'Signing in at :provider was cancelled.',
        'off' => 'Signing in with :provider is off in this company. Use your password, or tell the administrator.',
        'refused' => 'The return from :provider could not be verified. Try again, or use your password.',
        'not_linked' => 'This :provider account is not linked to any user of this company. Try your office account, or tell the administrator.',
        'go_on' => 'Open now',
        'linked' => ':provider account linked. Next time, press :provider on the sign-in page.',
        'unlinked' => 'Account unlinked. It can no longer sign you in.',
        'link_expired' => 'The return from :provider took too long. Link again.',
        'link_cancelled' => 'Linking at :provider was cancelled.',
        'link_off' => ':provider is not on in this company.',
        'link_refused' => 'The return from :provider could not be verified. Try again.',
        'link_taken' => 'This :provider account is linked to someone else. Choose your own account.',
        'password_wrong' => 'The password did not match.',
        'title' => 'Google · Microsoft · office SSO',
        'lead' => 'Link your own office account and the sign-in page lets you in with one press. Linking or unlinking asks for your password again.',
        'none' => 'No account linked.',
        'linked_on' => 'Linked :date',
        'used_on' => 'Last used :date',
        'link' => 'Link :provider',
        'unlink' => 'Unlink',
        'password_again' => 'Your password',
    ],

    /*
     * ⭐ Login invitation — the person the link was sent to (sample, 9 Dec 2026, screens 2–5; [[InviteController]]).
     * ⛔ A link that no longer works says one thing — never whether it expired, was used, cancelled or the account is off.
     */
    'invite' => [
        'welcome' => 'Welcome, :name',
        'lead' => 'Your account at :company is ready. Set your way in once.',
        'link' => ['google' => 'Link a Google account', 'microsoft' => 'Link a Microsoft account', 'oidc' => 'Link office SSO'],
        'or_password' => 'or your own password',
        'set_password' => 'Set password',
        'saving' => 'Setting…',
        'once' => 'The link works once · until :until (:hours hours).',
        'two_step' => 'With two-step on, you will set that up at your first sign-in too.',
        'done_password' => 'Password set',
        'done_password_lead' => 'The link is now closed. Sign in on the login page with your email and the new password.',
        'done_sso' => ':provider linked',
        'done_sso_lead' => 'From now on, press :provider on the login page to get in. The link is now closed.',
        'no_password_yet' => 'No password is set — you can set one later from My devices or with "Forgot password".',
        'to_login' => 'Go to the login page',
        'dead_title' => 'This link no longer works',
        'dead_lead' => 'It expired, was already used once, or the administrator cancelled it. Ask your administrator for a new link.',
        'page_title' => 'Invitation',
    ],

    /*
     * ⭐ The phone app PIN — login sample, screen 23 ([[AppPin]]).
     */
    'pin' => [
        'weak' => 'This PIN is easy to guess (one digit repeated, or a run). Choose another 4 digits.',
        'unverified' => 'A PIN can be set only on a phone that signed in with the two-step code. Turn two-step on and sign in again first.',
        'off' => 'The app PIN is off in this company. Use your password.',
        'wrong' => '{1} Wrong PIN. 1 more try.|[2,*] Wrong PIN. :count more tries.',
        'locked' => ':tries wrong PINs — this phone is signed out. Sign in with your password again.',
        'not_set' => 'No PIN is set on this phone.',
        'device' => 'PIN',
    ],
    // ⭐ এক দোকানের নিজের ঠিকানা ([[HostCompany]], ১৪ ডিসেম্বর ২০২৬)
    'not_this_business' => 'This address belongs to one business only, and your account is not part of it. Please sign in at your own business\'s address.',

    // Outside the office network ([[OfficeNetwork]], 30 Dec 2026)
    'office_only' => [
        'title' => 'This company is worked in only from the office network',
        'body' => 'You are outside the office network now. Open it again at the office. If you need to work from outside, ask your administrator.',
        'other_company' => 'Go to :name',
        'leave' => 'Log out',
    ],
];
