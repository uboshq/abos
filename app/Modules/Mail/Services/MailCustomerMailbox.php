<?php

declare(strict_types=1);

namespace App\Modules\Mail\Services;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Mail\Http\Controllers\MailController;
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
        private readonly MailServer $server,
        private readonly MailSends $sends,
        private readonly MailOptOuts $optOuts,
        private readonly SettingsService $settings,
    ) {}

    public function canSend(User $user): bool
    {
        return $this->box($user) !== null;
    }

    public function send(User $user, string $to, string $subject, string $text, array $tracking = [], ?string $fromBox = null): string
    {
        $box = $this->branchBox($user, $fromBox) ?? $this->box($user);

        if ($box === null) {
            throw new LogicException('You have no mailbox to send from — ask for one in Mail.');
        }

        return $this->sender->send($user, $box, [
            'to' => [$to],
            'subject' => $subject,
            // ⭐ CRM-এর ১:১ মেইলে খোলা-ক্লিক মাপা — প্রচারণার একই পথ ([[linked()]]); খালি হলে আগের মতোই সাদা লেখা
            'html' => $tracking === [] ? nl2br(e($text))
                : MailController::safe(self::linked(nl2br(e($text)), $tracking['links'] ?? []), true)
                    .(isset($tracking['open']) ? '<img src="'.e($tracking['open']).'" width="1" height="1" alt="">' : ''),
            'signature' => 'reply',
        ]);
    }

    public function sharedBoxes(): array
    {
        return MailAccount::query()->where('kind', MailAccount::SHARED)->usable()->orderBy('label')->orderBy('email')->get()
            ->mapWithKeys(fn (MailAccount $box): array => [(string) $box->public_id => $box->boxTitle()])->all();
    }

    public function stopped(string $to): bool
    {
        return $this->optOuts->stopped($to);
    }

    public function canSendPromotions(): bool
    {
        return $this->autoBox() !== null;
    }

    /**
     * ⓘ [[MailAuto]]-এর একই পথ: `mail.auto_from`-এর বাক্স, প্রেরকের নাম বাক্সের বা কোম্পানির, বন্ধের লিংক-ফুটার-header,
     *   খাতায় "নিজে থেকে" ([[MailSends::record()]])।
     */
    public function sendPromotion(string $to, string $subject, string $text, string $source, array $tracking = []): ?string
    {
        $box = $this->autoBox();

        if ($box === null) {
            throw new LogicException('No company mailbox is set for automatic mail (Mail settings).');
        }

        if ($this->optOuts->stopped($to)) {
            return null;
        }

        $link = $this->optOuts->link($to, $source);
        $company = (string) (Company::query()->whereKey(CompanyContext::id())->value('name_en') ?? '');

        try {
            $id = $this->server->send($box, ['to' => [$to], 'subject' => $subject,
                'html' => MailController::safe(self::linked(nl2br(e($text)), $tracking['links'] ?? []), true)
                    .(isset($tracking['open']) ? '<img src="'.e($tracking['open']).'" width="1" height="1" alt="">' : '')
                    .$this->optOuts->footer($link),
                'fromName' => $box->sender_name ?: $company, 'headers' => $this->optOuts->headers($link)]);
        } catch (\Throwable $e) {
            throw new LogicException('The mail did not go: '.$e->getMessage(), 0, $e);
        }

        $this->sends->record($box, null, ['to' => [mb_strtolower($to)], 'subject' => $subject, 'messageId' => $id, 'auto' => true]);

        return $id;
    }

    /**
     * সাদা লেখার http(s) লিংক ক্লিকযোগ্য — দেখানো লেখা আসল ঠিকানা, href চাইলে ঘুরপথ (CRM-এর ক্লিক মাপা)।
     * ⓘ লেখা আগেই e() করা, তাই ঠিকানায় `&amp;` — মিলানোর সময় আসলটায় ফেরানো হয়।
     *
     * @param  array<string, string>  $hrefs  আসল লিংক → ঘুরপথ
     */
    public static function linked(string $escaped, array $hrefs): string
    {
        return (string) preg_replace_callback('#https?://[^\s<>"\']+#u', function (array $m) use ($hrefs): string {
            $shown = $m[0];
            $trail = '';
            while ($shown !== '' && str_contains('.,;:!?)]', mb_substr($shown, -1))) {
                $trail = mb_substr($shown, -1).$trail;
                $shown = mb_substr($shown, 0, -1);
            }
            $raw = html_entity_decode($shown, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $href = isset($hrefs[$raw]) ? e($hrefs[$raw]) : $shown;

            return '<a href="'.$href.'">'.$shown.'</a>'.$trail;
        }, $escaped);
    }

    private function autoBox(): ?MailAccount
    {
        $from = (string) $this->settings->get('mail.auto_from', '');
        $box = $from !== '' ? MailAccount::query()->where('public_id', $from)->first() : null;

        return $box !== null && $box->isUsable() ? $box : null;
    }

    /** ⓘ শাখার প্রেরক — ভাগের বাক্স, চালু, আর কর্মীর সেখান থেকে পাঠানোর অধিকার আছে; না হলে null (তখন নিজের বাক্স) */
    private function branchBox(User $user, ?string $fromBox): ?MailAccount
    {
        if ($fromBox === null || $fromBox === '') {
            return null;
        }
        $box = MailAccount::query()->where('public_id', $fromBox)->where('kind', MailAccount::SHARED)->first();

        return $box !== null && $box->isUsable() && $this->access->canSendFrom($user, $box) ? $box : null;
    }

    private function box(User $user): ?MailAccount
    {
        return $this->access->listed($user)->first(fn (MailAccount $box): bool => $this->access->canSendFrom($user, $box));
    }
}
