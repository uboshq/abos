{{--
    ⭐ "পরপর ৫ বার ভুল — কিছুক্ষণ বন্ধ" — অ্যাকাউন্টের মানুষটার কাছে সতর্কবার্তা (মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৫)।
    ⓘ ছাঁচ পাসওয়ার্ডের চিঠির ([[mail.password_reset]]) একই, একই কারণে।
--}}
<div dir="ltr"
     style="margin:0;padding:24px;background:#f6f7f9;
            font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Noto Sans Bengali',sans-serif;
            color:#1f2328;line-height:1.7;">

    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e3e6ea;
                border-radius:10px;padding:28px;">

        <p style="margin:0 0 4px;font-size:18px;font-weight:600;color:#b91c1c;">
            {{ __('auth.lock_mail_heading', ['minutes' => $minutes], $locale) }}
        </p>

        <p style="margin:0 0 18px;font-size:14px;color:#5b6670;">
            {{ __('auth.reset_mail_greeting', ['name' => $name], $locale) }}
        </p>

        <p style="margin:0 0 16px;font-size:14px;">
            {{ __('auth.lock_mail_body', ['tries' => $tries, 'minutes' => $minutes], $locale) }}
        </p>

        <p style="margin:0 0 20px;font-size:13px;color:#1f2328;background:#f6f7f9;border-radius:8px;padding:10px 12px;">
            {{ __('auth.lock_mail_where', ['at' => $at, 'device' => $device, 'ip' => $ip], $locale) }}
        </p>

        <hr style="border:0;border-top:1px solid #e3e6ea;margin:0 0 16px;">

        <p style="margin:0;font-size:12px;color:#5b6670;">
            {{ __('auth.lock_mail_advice', [], $locale) }}
        </p>
    </div>
</div>
