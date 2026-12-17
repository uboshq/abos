<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** ⭐ D5জ — ফেলে যাওয়া কার্টের মেইল; লিংকে কার্ট ভরা পাতা আর থামানোর পথ ([[CartReminders]]) */
final class CartReminderMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $shop, private readonly string $link) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('commerce::cart.mail_subject', ['shop' => $this->shop]))
            ->line(__('commerce::cart.mail_line', ['shop' => $this->shop]))
            ->action(__('commerce::cart.mail_action'), $this->link)
            ->line(__('commerce::cart.mail_stop'));
    }
}
