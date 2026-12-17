<?php

declare(strict_types=1);

namespace App\Modules\Mail\Services;

use App\Core\Contracts\CustomerMailbox;
use App\Models\User;
use App\Modules\Mail\Models\MailAccount;
use LogicException;

/**
 * ⭐ অন্য মডিউলের "গ্রাহককে মেইলে উত্তর" — Mail-এর নিজের দরজায় ([[MailSender]]), নিজের নিয়মে ([[MailAccess]])।
 *
 * ⓘ কোন বাক্স: কর্মীর তালিকার প্রথম যেটা থেকে তিনি পাঠাতে পারেন — নিজের আগে, তারপর দলের ([[MailAccess::listed()]]-এর ক্রম)।
 *   সই "উত্তর"-এর সই; লেখা সাদা, HTML-এ নিরাপদ করে বসানো। খাতা আর অডিট MailSender নিজেই রাখে।
 * ⛔ পাঠানোর বাক্স না থাকলে পাঠায় না — কারণসহ ফেরে।
 */
final class MailCustomerMailbox implements CustomerMailbox
{
    public function __construct(
        private readonly MailAccess $access,
        private readonly MailSender $sender,
    ) {}

    public function canSend(User $user): bool
    {
        return $this->box($user) !== null;
    }

    public function send(User $user, string $to, string $subject, string $text): string
    {
        $box = $this->box($user);

        if ($box === null) {
            throw new LogicException('You have no mailbox to send from — ask for one in Mail.');
        }

        return $this->sender->send($user, $box, [
            'to' => [$to],
            'subject' => $subject,
            'html' => nl2br(e($text)),
            'signature' => 'reply',
        ]);
    }

    private function box(User $user): ?MailAccount
    {
        return $this->access->listed($user)->first(fn (MailAccount $box): bool => $this->access->canSendFrom($user, $box));
    }
}
