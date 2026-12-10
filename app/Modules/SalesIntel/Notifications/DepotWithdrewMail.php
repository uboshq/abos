<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ⭐ ডিপো সম্মতি বন্ধ করলে খবর — নমুনা v6-এর পর্দা ২৪ ("বন্ধ করলে NSM খবর পান, আগের তথ্য থাকে, নতুন আসে না"; ১০ ডিসেম্বর ২০২৬)।
 * ⓘ ভাষা: পাওয়া মানুষের নিজের (তাঁর locale), না থাকলে বাংলা। ⓘ Laravel-এর নিজের `$locale` — promoted readonly নয় ([[MorningSummaryMail]]-এর শিক্ষা)।
 */
final class DepotWithdrewMail extends Notification
{
    /** @param array{key: string, distributor: string, by: string, at: string, before: string} $f */
    public function __construct(private readonly array $f, string $locale)
    {
        $this->locale = $locale;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $l = (string) ($this->locale ?? 'bn');
        $t = fn (string $k, array $r = []): string => (string) __('sales_intel::connect.withdrawn_mail.'.$k, $r, $l);

        return (new MailMessage)
            ->subject($t('subject', ['distributor' => $this->f['distributor']]))
            ->line($t('what', ['distributor' => $this->f['distributor'], 'key' => $this->f['key'], 'at' => $this->f['at']]))
            ->line($t('by', ['by' => $this->f['by']]))
            ->line($t('before_'.$this->f['before']))
            ->line($t('kept'))
            ->action($t('open'), route('sales_intel.connect.keys'));
    }
}
