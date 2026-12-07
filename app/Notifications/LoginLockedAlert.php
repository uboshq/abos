<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Core\Security\LoginLock;
use App\Modules\Assistant\Support\Device;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ⭐ "পরপর ৫ বার ভুল — কিছুক্ষণ বন্ধ" — অ্যাকাউন্টের মানুষটার কাছে চিঠি (মালিকের অনুমোদিত লগইনের নমুনা,
 * ৭ ডিসেম্বর ২০২৬, পর্দা ৫: "ইমেইলে সতর্কবার্তা যায়")।
 *
 * ⓘ কোথা থেকে চেষ্টা হলো (IP, ব্রাউজার) চিঠিতে থাকে — তিনি নিজে হলে চিনবেন, না হলে বুঝবেন কেউ তাঁর পাসওয়ার্ড
 * আন্দাজ করছে। ⛔ চিঠি পাঠানোর সিদ্ধান্ত আর "এক তালায় একটাই" [[CredentialCheck]]-এ।
 */
final class LoginLockedAlert extends Notification
{
    public function __construct(
        private readonly ?string $ip,
        private readonly string $agent,
    ) {}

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
            ->subject(__('auth.lock_mail_subject', [], $locale))
            ->view('mail.login_locked', [
                'name' => $notifiable->name,
                'tries' => LoginLock::TRIES,
                'minutes' => LoginLock::MINUTES,
                'ip' => $this->ip ?? '—',
                'device' => Device::name($this->agent),
                'at' => now()->format('d M Y, h:i A'),
                'locale' => $locale,
            ]);
    }
}
