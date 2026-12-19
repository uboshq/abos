package com.abos.abos_mobile

import android.app.Activity
import android.content.Intent
import android.os.Bundle

/**
 * ⭐ Google / Microsoft-এর পর ফেরার দরজা — `com.abos.abosmobile:/sso?code=…` (RFC 8252; সার্ভারের
 * SingleSignOn::appReturn)।
 *
 * লগইন খোলে ফোনের ব্রাউজারের ট্যাবে (Custom Tab), অ্যাপের নিজের task-এ। ফেরার ঠিকানা এই ছোট পর্দায় আসে, আর
 * এটা ঠিকানাটা [MainActivity]-কে দিয়ে নিজে বন্ধ হয়। CLEAR_TOP ব্রাউজারের ট্যাবটা সরায়, আর SINGLE_TOP চলমান
 * Flutter-কে onNewIntent-এ ঠিকানা দেয়, নতুন করে চালু করে না। AppAuth-Android-এর
 * RedirectUriReceiverActivity একই কাজ করে।
 *
 * ⓘ দরজাটা exported, তাই অন্য অ্যাপও এখানে একটা ঠিকানা পাঠাতে পারে। তাতে ক্ষতি নেই: টিকিট টোকেনে বদলায়
 * কেবল এই অ্যাপের মনে রাখা PKCE verifier আর এই ফোনের deviceId দিয়ে (POST /auth/sso)।
 */
class SsoReturnActivity : Activity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        val back = intent?.data
        if (back != null && back.scheme == MainActivity.ssoScheme(this)) {
            startActivity(
                Intent(this, MainActivity::class.java).apply {
                    action = Intent.ACTION_VIEW
                    data = back
                    addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP)
                }
            )
        }
        finish()
    }
}
