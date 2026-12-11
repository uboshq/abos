<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Core\Support\CompanyContext;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\MailReceipt;
use App\Modules\SalesIntel\Services\Connect\Inbox\ImapSalesInbox;
use App\Modules\SalesIntel\Services\Connect\Inbox\InMail;
use App\Modules\SalesIntel\Services\Connect\Inbox\SalesInbox;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ ইমেইলে ফাইল — পরিকল্পনার গ-৭ (নমুনা v6: "যে ডিপো রোজ রিপোর্ট ইমেইল করে … প্রতিটা ডিপোর নিজের ঠিকানা, যেমন
 *   madina@in.si-abos.com। অচেনা ঠিকানার মেইল ফেরে।"; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ঠিকানা দেখে সংযোগ ([[ApiKey::$mail_name]]), সংযোগ থেকে কোম্পানি। সংযুক্ত .csv / .xlsx — আপলোডের একই [[SalesFile]] পথ:
 *   একই কলাম মেলানো (সংযোগে মনে রাখা), একই যাচাই, অচেনা কোড অপেক্ষায়, একটা ফাইলে একটাও ভুল থাকলে সেই ফাইলের কিছুই নয়,
 *   একই ফাইল দুবার নয়।
 * ⛔ ফেরে, কিছুই পড়া হয় না: অচেনা ঠিকানা · সংযোগে নাম নেই এমন প্রেরক · বাতিল সংযোগ · ডিপোর "হ্যাঁ" নেই বা তুলে নিয়েছে ·
 *   পরীক্ষার চাবি (আসল তথ্য নেয় না) · সেকেন্ডারির অনুমতি নেই।
 * ⓘ প্রতিটা মেইলের উত্তর যায় — কী ঢুকল, কী অপেক্ষায়, কী থামল আর কেন (বাংলা ও English)। যন্ত্রের পাঠানো মেইলের উত্তর নয় (লুপ)।
 * ⓘ একই মেইল দুবার পড়া হলেও একবারই কাজ — Message-ID ([[MailReceipt]])।
 */
final class MailedSales
{
    public function __construct(private readonly SalesFile $files) {}

    /** @return array{read: int, landed: int, waiting: int, refused: int, stopped: int} */
    public function pull(SalesInbox $inbox, int $limit = 50): array
    {
        $tally = ['read' => 0, 'landed' => 0, 'waiting' => 0, 'refused' => 0, 'stopped' => 0];
        foreach ($inbox->unread($limit) as $mail) {
            $tally['read']++;
            try {
                $result = $this->one($mail);
                if ($result !== null && isset($tally[$result])) {
                    $tally[$result]++;
                }
            } catch (Throwable $e) {
                report($e);
            } finally {
                // ⓘ ভুলেও পড়া চিহ্ন — নইলে একটা খারাপ মেইল প্রতি দুই মিনিটে আবার আসত; মেইলটা ইনবক্সেই থাকে, ভুলটা লগে
                $inbox->done($mail);
            }
        }

        return $tally;
    }

    /** ঠিকানা → সংযোগ (সব কোম্পানির মধ্যে; ঠিকানাই কোম্পানি বলে) */
    public static function keyFor(InMail $mail): ?ApiKey
    {
        $pattern = (string) config('abos.sales_intel_inbox.address');
        if (! str_contains($pattern, '{name}')) {
            return null;
        }
        [$before, $after] = explode('{name}', mb_strtolower($pattern), 2);
        $re = '/^'.preg_quote($before, '/').'([a-z0-9-]{1,40})'.preg_quote($after, '/').'$/';
        foreach ($mail->to as $address) {
            if (preg_match($re, mb_strtolower($address), $m) === 1) {
                $key = ApiKey::acrossAllCompanies()->where('mail_name', $m[1])->first();
                if ($key instanceof ApiKey) {
                    return $key;
                }
            }
        }

        return null;
    }

    private function one(InMail $mail): ?string
    {
        if ($mail->automatic || $mail->from === '' || ImapSalesInbox::automatic('', $mail->from)) {
            return null;
        }
        $key = self::keyFor($mail);
        if ($key === null) {
            $this->bounce($mail, ['unknown_address']);

            return 'refused';
        }
        CompanyContext::set((int) $key->company_id);
        if (MailReceipt::query()->where('api_key_id', $key->id)->where('message_id', $mail->messageId)->exists()) {
            return null;
        }

        $refusal = match (true) {
            $key->revoked_at !== null => 'revoked',
            ! $key->consentAllows() => 'no_consent',
            $key->is_test => 'test_key',
            ! $key->mayMailFrom($mail->from) => 'sender',
            ! $key->may('secondary') => 'scope',
            default => null,
        };
        if ($refusal !== null) {
            $this->keep($key, $mail, 'refused', 0, 0, [__('sales_intel::connect.mail.refused.'.$refusal)]);
            $this->bounce($mail, ['refused.'.$refusal]);

            return 'refused';
        }
        if ($mail->files === []) {
            $this->keep($key, $mail, 'stopped', 0, 0, [__('sales_intel::connect.mail.no_file')]);
            $this->answer($mail, ['no_file']);

            return 'stopped';
        }

        $landed = $waiting = 0;
        $lines = [];
        $stopped = $already = 0;
        foreach ($mail->files as $file) {
            $r = $this->file($key, $file);
            $landed += $r['landed'];
            $waiting += $r['waiting'];
            $stopped += $r['state'] === 'stopped' ? 1 : 0;
            $already += $r['state'] === 'already' ? 1 : 0;
            $lines[] = $file['name'].': '.$r['line'];
        }
        $result = match (true) {
            $stopped > 0 => 'stopped',
            $waiting > 0 => 'waiting',
            $already === count($mail->files) => 'already',
            default => 'landed',
        };
        $this->keep($key, $mail, $result, $landed, $waiting, $lines);
        $this->answer($mail, ['result.'.$result], ['landed' => $landed, 'waiting' => $waiting], $lines);

        return $result === 'already' ? null : $result;
    }

    /**
     * একটা সংযুক্ত ফাইল — আপলোডের মতোই পুরোটা নয়তো কিছুই নয়।
     *
     * @param  array{name: string, bytes: string}  $file
     * @return array{state: string, landed: int, waiting: int, line: string}
     */
    private function file(ApiKey $key, array $file): array
    {
        $raw = tempnam(sys_get_temp_dir(), 'si-mail-') ?: throw new \RuntimeException('tmp');
        $csv = null;
        try {
            file_put_contents($raw, $file['bytes']);
            $path = $raw;
            if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) === 'xlsx') {
                $text = XlsxToCsv::convert($raw);
                if ($text === null) {
                    return $this->stop(__('sales_intel::import.sales.unreadable'));
                }
                $csv = tempnam(sys_get_temp_dir(), 'si-mail-') ?: throw new \RuntimeException('tmp');
                file_put_contents($csv, $text);
                $path = $csv;
            }

            $map = $this->files->guess($this->files->headers($path), $key->file_columns);
            if (SalesFile::unmapped($map) !== []) {
                return $this->stop(__('sales_intel::connect.mail.columns'));
            }
            $groups = $this->files->group($path, $map, 'secondary')['groups'];
            if ($groups === []) {
                return $this->stop(__('core.import.empty_file'));
            }
            $why = [];
            foreach ($this->files->check($key, $groups) as $c) {
                if ($c['will'] === 'stop') {
                    $why[] = __('sales_intel::import.sales.on_line', ['line' => $c['lines'][0], 'error' => implode(' · ', $c['why'])]);
                }
            }
            if ($why !== []) {
                return $this->stop(implode(' | ', array_slice($why, 0, 20)));
            }
            try {
                $r = $this->files->bring($key, $groups, (string) hash_file('sha256', $path), WaitingEntries::writer($key));
            } catch (ValidationException) {
                return ['state' => 'already', 'landed' => 0, 'waiting' => 0, 'line' => __('sales_intel::import.sales.already')];
            }

            return ['state' => $r['waiting'] > 0 ? 'waiting' : 'landed', 'landed' => $r['landed'], 'waiting' => $r['waiting'],
                'line' => __('sales_intel::connect.mail.file_done', ['landed' => $r['landed'], 'waiting' => $r['waiting']])];
        } catch (ValidationException $e) {
            return $this->stop(implode(' · ', array_merge(...array_values($e->errors()))));
        } finally {
            @unlink($raw);
            if ($csv !== null) {
                @unlink($csv);
            }
        }
    }

    /** @return array{state: string, landed: int, waiting: int, line: string} */
    private function stop(string $why): array
    {
        return ['state' => 'stopped', 'landed' => 0, 'waiting' => 0, 'line' => $why];
    }

    /** @param list<string> $detail */
    private function keep(ApiKey $key, InMail $mail, string $result, int $landed, int $waiting, array $detail): void
    {
        MailReceipt::query()->create(['api_key_id' => $key->id, 'message_id' => $mail->messageId, 'sender' => mb_substr($mail->from, 0, 190),
            'subject' => $mail->subject !== '' ? $mail->subject : null, 'result' => $result, 'landed' => $landed, 'waiting' => $waiting,
            'detail' => array_map(fn ($l) => mb_substr($l, 0, 500), $detail)]);
    }

    /**
     * ফেরত — একই প্রেরককে দিনে একবারই। ⛔ প্রেরকের ঠিকানা নকল হতে পারে (স্প্যাম): বারবার উত্তর দিলে নির্দোষ মানুষের কাছে
     * আমাদের মেইল যায় আর সার্ভার কালো তালিকায় ওঠে (backscatter)। মূল মেইলের কিছুই উত্তরে যায় না।
     *
     * @param  list<string>  $keys
     */
    private function bounce(InMail $mail, array $keys): void
    {
        if (Cache::add('si-mail-bounce:'.hash('sha256', mb_strtolower($mail->from)), 1, now()->addDay())) {
            $this->answer($mail, $keys);
        }
    }

    /**
     * উত্তর — বাংলা, তার নিচে English; যন্ত্রের উত্তর বলে চিহ্নিত (Auto-Submitted), যাতে তাদের যন্ত্রও উত্তর না দেয়।
     *
     * @param  list<string>  $keys  `sales_intel::connect.mail.*`-এর ভাগ
     * @param  array<string, int>  $numbers
     * @param  list<string>  $lines
     */
    private function answer(InMail $mail, array $keys, array $numbers = [], array $lines = []): void
    {
        $text = [];
        foreach (['bn', 'en'] as $locale) {
            $part = array_map(fn ($k) => __('sales_intel::connect.mail.'.$k, $numbers, $locale), $keys);
            $text[] = implode("\n", [...$part, ...array_map(fn ($l) => '• '.$l, $lines)]);
        }
        $body = implode("\n\n——\n\n", $text);
        $subject = 'Re: '.($mail->subject !== '' ? $mail->subject : 'ABOS Sales Intelligence');
        Mail::raw($body, function (Message $m) use ($mail, $subject): void {
            $m->to($mail->from)->subject(mb_substr($subject, 0, 190));
            $headers = $m->getSymfonyMessage()->getHeaders();
            $headers->addTextHeader('Auto-Submitted', 'auto-replied');
            $id = trim($mail->messageId, '<> ');
            if ($id !== '' && str_contains($id, '@')) {
                $headers->addIdHeader('In-Reply-To', $id);
                $headers->addIdHeader('References', $id);
            }
        });
    }
}
