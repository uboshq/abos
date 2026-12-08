<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Notifications;

use App\Core\Support\Money;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * ⭐ রোজ সকালের সারাংশ (পরিকল্পনার গ-১০) — গতকাল কী এল, এ মাসে কত হল, কী অপেক্ষায়, কে দেয়নি; নিচে ড্যাশবোর্ডের লিংক।
 * ⓘ ভাষা: পাওয়া মানুষের নিজের ভাষা (তাঁর locale), না থাকলে বাংলা। অঙ্ক সবসময় ইংরেজি (মালিকের নিয়ম)।
 */
final class MorningSummaryMail extends Notification
{
    /**
     * ⛔ ভাষা Laravel-এর নিজের Notification::$locale-এ — একই নামের `readonly` promoted property দিলে PHP ক্লাসই লোড করে না
     *    ("Cannot redeclare non-readonly property … as readonly", Mac Architecture, ৮ ডিসেম্বর ২০২৬)।
     *    ⓘ পাঠানোর সময় Laravel নিজেও এই ভাষায় চলে।
     *
     * @param array{day: string, sent: array<string, string>, month_secondary: string, waiting: int, waiting_amount: string, srs: int, reported: int, missing: list<string>} $s
     */
    public function __construct(
        private readonly array $s,
        private readonly string $companyName,
        string $locale,
    ) {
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
        $t = fn (string $key, array $r = []): string => (string) __('sales_intel::summary.morning.'.$key, $r, $l);
        $day = Carbon::parse($this->s['day'])->format('d-m-Y');

        $mail = (new MailMessage)
            ->subject($t('subject', ['date' => $day, 'company' => $this->companyName]))
            ->greeting($t('greeting'))
            ->line($t('intro', ['date' => $day]));

        foreach (Entry::KINDS as $kind) {
            $mail->line(__('sales_intel::message.entry_kind.'.$kind, [], $l).': ৳ '.Money::format($this->s['sent'][$kind]));
        }
        $mail->line('**'.$t('month', ['amount' => '৳ '.Money::format($this->s['month_secondary'])]).'**')
            ->line($t('reported', ['reported' => $this->s['reported'], 'srs' => $this->s['srs']]));
        if ($this->s['missing'] !== []) {
            $names = array_slice($this->s['missing'], 0, 10);
            $more = count($this->s['missing']) - count($names);
            $mail->line($t('missing', ['names' => implode(', ', $names).($more > 0 ? ' '.$t('and_more', ['n' => $more]) : '')]));
        }
        $mail->line($t('waiting', ['n' => $this->s['waiting'], 'amount' => '৳ '.Money::format($this->s['waiting_amount'])]));

        return $mail->action($t('open'), route('module.dashboard', ['module' => 'sales_intel']))->line($t('outro'));
    }
}
