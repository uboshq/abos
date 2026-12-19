<?php

declare(strict_types=1);

namespace App\Modules\Pos\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ⭐ ই-গিফট কার্ডের মেইল — নম্বর, বাকি টাকা, মেয়াদ আর বার্তা ([[\App\Modules\Pos\Services\GiftCardService::resend()]])।
 * ⛔ গোপন কোড কখনো মেইলে নয়।
 */
final class GiftCardMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $code, private readonly string $text) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('pos::gift.mail_subject', ['code' => $this->code]))
            ->line($this->text);
    }
}
