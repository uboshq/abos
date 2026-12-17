<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** ⭐ D6 Flow — কর্মীকে মেইল: নিয়মের নাম, লেখা, অর্ডারের লিংক ([[Flows]]) */
final class FlowMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $flow, private readonly string $text, private readonly string $link) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->flow)
            ->line($this->text)
            ->action(__('commerce::flow.open_order'), $this->link);
    }
}
