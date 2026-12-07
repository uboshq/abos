<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Core\Security\PasswordResetCodes;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ⭐ "পাসওয়ার্ড ভুলে গেছেন" — ৬ অঙ্কের কোডের চিঠি (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৭)।
 *
 * ⓘ পুরনো লিংকের চিঠি ([[PasswordResetLink]]) যেমন ছিল তেমনই — যাঁর ইনবক্সে আগের লিংক আছে, সেটা মেয়াদ পর্যন্ত চলে।
 * নতুন কার্ড কোড পাঠায়: লিংক খুললে নতুন ট্যাবে আরেকটা পাতা, কোড হলে মানুষ একই কার্ডে থাকেন।
 *
 * ⛔ ভাষা আর পাঠানোর নিয়ম লিংকের চিঠির সমান: ভাষা তাঁর নিজের রেকর্ড থেকে, মেয়াদ কোডের নিজের ধ্রুবক থেকে — চিঠিতে
 * হাতে লেখা "৫ মিনিট" থাকলে একদিন ধ্রুবক বদলালে চিঠি মিথ্যা বলত।
 */
final class PasswordResetCode extends Notification
{
    public function __construct(private readonly string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = in_array($notifiable->locale ?? null, ['bn', 'en'], true)
            ? $notifiable->locale
            : (string) config('app.locale');

        return (new MailMessage)
            ->subject(__('auth.code_mail_subject', ['code' => $this->code], $locale))
            ->view('mail.password_code', [
                'name' => $notifiable->name,
                'code' => $this->code,
                'minutes' => PasswordResetCodes::MINUTES,
                'locale' => $locale,
            ]);
    }
}
