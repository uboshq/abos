<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect\Inbox;

use RuntimeException;

/**
 * ⭐ আসল ইনবক্স — PHP-র imap দিয়ে সার্ভারের একটাই বিক্রয়ের ইনবক্স (`abos.sales_intel_inbox`; পরিকল্পনার গ-৭)।
 *
 * ⓘ কেবল INBOX-এর না-পড়া মেইল; পড়া মেইলে `\Seen` বসে, মোছা হয় না (ইনবক্সেই প্রমাণ থাকে)।
 * ⓘ কেবল .csv আর .xlsx সংযুক্তি নেওয়া হয়, প্রতিটা বড়জোর 10 MB, একটা মেইলে বড়জোর 5টা — বাকিগুলো খোলাই হয় না।
 * ⛔ সেলস ইন্টেলিজেন্সের নিজের — Mail মডিউলের ImapMailServer নয়: "শুধু সেলস ইন্টেলিজেন্স" সংস্করণে Mail মডিউল থাকে না।
 */
final class ImapSalesInbox implements SalesInbox
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public const MAX_FILES = 5;

    /** @var resource|\IMAP\Connection|null */
    private $stream = null;

    public function __destruct()
    {
        if ($this->stream !== null) {
            @imap_close($this->stream);
            imap_errors();
            imap_alerts();
        }
    }

    public static function configured(): bool
    {
        return (string) config('abos.sales_intel_inbox.host') !== '' && (string) config('abos.sales_intel_inbox.username') !== '';
    }

    public function unread(int $limit): array
    {
        $s = $this->open();
        $uids = imap_search($s, 'UNSEEN', SE_UID) ?: [];
        sort($uids);
        $mails = [];
        foreach (array_slice($uids, 0, max(1, $limit)) as $uid) {
            $mails[] = $this->mail($s, (int) $uid);
        }

        return $mails;
    }

    public function done(InMail $mail): void
    {
        imap_setflag_full($this->open(), $mail->id, '\\Seen', ST_UID);
    }

    /** @param resource|\IMAP\Connection $s */
    private function mail($s, int $uid): InMail
    {
        $raw = (string) imap_fetchheader($s, $uid, FT_UID);
        $head = imap_rfc822_parse_headers($raw);
        $addr = fn ($list): array => array_values(array_filter(array_map(
            fn ($a) => isset($a->mailbox, $a->host) ? mb_strtolower($a->mailbox.'@'.$a->host) : '', (array) ($list ?? [])), fn ($x) => $x !== ''));
        $from = $addr($head->from ?? [])[0] ?? '';

        return new InMail(
            id: (string) $uid,
            messageId: mb_substr(trim((string) ($head->message_id ?? '')) ?: 'uid-'.$uid.'-'.hash('sha256', $raw), 0, 190),
            from: $from,
            to: array_values(array_unique([...$addr($head->to ?? []), ...$addr($head->cc ?? [])])),
            subject: mb_substr(trim((string) iconv_mime_decode((string) ($head->subject ?? ''), ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')), 0, 190),
            automatic: self::automatic($raw, $from),
            files: $this->files($s, $uid),
        );
    }

    /** যন্ত্রের পাঠানো মেইল (RFC 3834 Auto-Submitted, ফেরত-মেইল, তালিকা) — এর উত্তর নয় */
    public static function automatic(string $rawHeaders, string $from): bool
    {
        if (preg_match('/^auto-submitted:\s*(?!no\b)\S+/mi', $rawHeaders) === 1
            || preg_match('/^precedence:\s*(bulk|junk|list|auto_reply)\b/mi', $rawHeaders) === 1
            || preg_match('/^(x-autoreply|x-autorespond|list-id|list-unsubscribe):/mi', $rawHeaders) === 1
            || preg_match('/^return-path:\s*<>\s*$/mi', $rawHeaders) === 1) {
            return true;
        }

        return preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply)@/i', $from) === 1;
    }

    /**
     * @param resource|\IMAP\Connection $s
     * @return list<array{name: string, bytes: string}>
     */
    private function files($s, int $uid): array
    {
        $structure = imap_fetchstructure($s, $uid, FT_UID);
        if ($structure === false) {
            return [];
        }
        $found = [];
        $walk = function (object $part, string $number) use (&$walk, &$found, $s, $uid): void {
            foreach (array_values((array) ($part->parts ?? [])) as $i => $child) {
                $walk($child, ltrim($number.'.'.($i + 1), '.'));
            }
            if (count($found) >= self::MAX_FILES || ! empty($part->parts)) {
                return;
            }
            $name = '';
            foreach ([...(array) ($part->dparameters ?? []), ...(array) ($part->parameters ?? [])] as $p) {
                if (in_array(strtolower((string) $p->attribute), ['filename', 'name'], true)) {
                    $name = (string) iconv_mime_decode((string) $p->value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
                    break;
                }
            }
            if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['csv', 'xlsx'], true)
                || (int) ($part->bytes ?? 0) > self::MAX_FILE_BYTES * 1.4) {
                return;
            }
            $body = (string) imap_fetchbody($s, $uid, $number === '' ? '1' : $number, FT_UID | FT_PEEK);
            $bytes = match ((int) ($part->encoding ?? 0)) {
                3 => (string) base64_decode($body, false),
                4 => quoted_printable_decode($body),
                default => $body,
            };
            if ($bytes !== '' && strlen($bytes) <= self::MAX_FILE_BYTES) {
                $found[] = ['name' => mb_substr(basename($name), 0, 120), 'bytes' => $bytes];
            }
        };
        $walk($structure, '');

        return $found;
    }

    /** @return resource|\IMAP\Connection */
    private function open()
    {
        if ($this->stream !== null) {
            return $this->stream;
        }
        if (! function_exists('imap_open')) {
            throw new RuntimeException('The PHP imap extension is not installed on this server.');
        }
        $c = (array) config('abos.sales_intel_inbox');
        $secure = ($c['secure'] ?? 'ssl') === 'none' ? '/novalidate-cert/notls' : '/'.($c['secure'] ?: 'ssl');
        imap_timeout(IMAP_OPENTIMEOUT, 10);
        imap_timeout(IMAP_READTIMEOUT, 20);
        $stream = @imap_open('{'.$c['host'].':'.((int) $c['port'] ?: 993).'/imap'.$secure.'}INBOX', (string) $c['username'], (string) $c['password'],
            0, 1, ['DISABLE_AUTHENTICATOR' => 'GSSAPI']);
        if ($stream === false) {
            $why = (string) (imap_last_error() ?: 'connect failed');
            imap_errors();
            imap_alerts();
            throw new RuntimeException('The Sales Intelligence inbox could not be opened: '.$why);
        }

        return $this->stream = $stream;
    }
}
