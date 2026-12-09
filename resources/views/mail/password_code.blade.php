{{--
    ⭐ পাসওয়ার্ড ভুলে গেলে ৬ অঙ্কের কোডের চিঠি — মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৭)।
    ⓘ ছাঁচ লিংকের চিঠির ([[mail.password_reset]]) একই, একই কারণে: ইনলাইন CSS (মেইল প্রোগ্রাম <style> ফেলে দেয়),
    নিজের ভিউ (Laravel-এর markdown ছাঁচে ইংরেজি বাক্য মেশানো)। কোডটা বড় আর ফাঁকা অক্ষরে — ফোনে দেখে টাইপ করার জন্য।
--}}
<div dir="ltr"
     style="margin:0;padding:24px;background:#f6f7f9;
            font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Noto Sans Bengali',sans-serif;
            color:#1f2328;line-height:1.7;">

    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e3e6ea;
                border-radius:10px;padding:28px;">

        <p style="margin:0 0 4px;font-size:18px;font-weight:600;color:#1f2328;">
            {{ __('auth.code_mail_heading', [], $locale) }}
        </p>

        <p style="margin:0 0 18px;font-size:14px;color:#5b6670;">
            {{ __('auth.reset_mail_greeting', ['name' => $name], $locale) }}
        </p>

        <p style="margin:0 0 12px;font-size:14px;">
            {{ __('auth.code_mail_body', ['minutes' => $minutes], $locale) }}
        </p>

        <p style="margin:0 0 22px;font-size:30px;font-weight:700;letter-spacing:8px;color:#0b2a31;
                  font-family:ui-monospace,Consolas,monospace;">{{ $code }}</p>

        <hr style="border:0;border-top:1px solid #e3e6ea;margin:0 0 16px;">

        {{-- ⓘ "না চেয়ে থাকলে কিছুই করতে হবে না" — লিংকের চিঠির একই লাইন, একই কারণে --}}
        <p style="margin:0;font-size:12px;color:#5b6670;">
            {{ __('auth.code_mail_ignore', [], $locale) }}
        </p>
    </div>
</div>
