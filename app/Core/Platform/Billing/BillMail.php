<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** ⭐ বিলের ইমেইল — নতুন বিল, শেষ তারিখ আসছে, শেষ তারিখ পেরিয়েছে (১৫ ডিসেম্বর ২০২৬) */
final class BillMail extends Notification
{
    public function __construct(private readonly PlatformInvoice $invoice, private readonly string $kind) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $i = $this->invoice;
        $mail = (new MailMessage())
            ->subject(__('platform.bill.mail_subject_'.$this->kind, ['no' => $i->number, 'app' => config('app.name')]))
            ->greeting(__('platform.bill.mail_hello', ['company' => $i->company?->name() ?? '']))
            ->line(__('platform.bill.mail_line_'.$this->kind, ['period' => $i->period, 'due' => $i->due_on->format('d-m-Y')]));

        foreach ($i->lines as $line) {
            $mail->line('• '.$line['label'].' — ৳'.Money::format($line['amount']));
        }
        if (bccomp((string) $i->vat, '0', 2) > 0) {
            $mail->line(__('platform.bill.vat').': ৳'.Money::format($i->vat));
        }

        return $mail
            ->line('**'.__('platform.bill.total').': ৳'.Money::format($i->due()).'**')
            ->line(\App\Core\Platform\Models\PlatformSetting::get('pay_instructions') ?: __('platform.bill.mail_pay'))
            ->salutation(config('app.name'));
    }
}
