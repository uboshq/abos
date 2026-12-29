<?php

declare(strict_types=1);

/*
 * ⓘ পরীক্ষার মেশিনে PHP-র imap নেই। ImapMailServer ফাংশনগুলো নামের আগে `\` ছাড়া ডাকে, তাই এখানে একই নামস্থানে PHP 8.3-এর হুবহু
 * ধরনের নকল বসে — strict_types-এ ভুল ধরন দিলে আসলটার মতোই TypeError। imap থাকা মেশিনে নকল বসে না, পরীক্ষাটাও তখন চলে না।
 */

namespace App\Modules\Mail\Services {
    if (! extension_loaded('imap')) {
        foreach (['SORTARRIVAL' => 1, 'SE_UID' => 1, 'SE_NOPREFETCH' => 4, 'FT_UID' => 1, 'IMAP_OPENTIMEOUT' => 1, 'IMAP_READTIMEOUT' => 2] as $name => $value) {
            defined($name) || define($name, $value);
        }

        final class ImapStub
        {
            public static bool $on = false;

            /** @var list<mixed> */
            public static array $sorted = [];
        }

        function function_exists(string $name): bool
        {
            return (ImapStub::$on && $name === 'imap_open') || \function_exists($name);
        }

        function imap_timeout(int $timeout_type, int $timeout = -1): int|bool
        {
            return true;
        }

        function imap_open(string $mailbox, string $user, string $password, int $flags = 0, int $retries = 0, array $options = []): object|false
        {
            return new \stdClass;
        }

        function imap_sort(object $imap, int $criteria, bool $reverse, int $flags = 0, ?string $search_criteria = null, ?string $charset = null): array|false
        {
            ImapStub::$sorted = [$criteria, $reverse, $search_criteria];

            return $reverse ? [2, 1] : [1, 2];
        }

        function imap_fetch_overview(object $imap, string $sequence, int $flags = 0): array|false
        {
            return array_map(fn (string $uid) => (object) ['uid' => (int) $uid, 'from' => 'Karim <karim@example.com>', 'to' => 'b@adi.test',
                'subject' => 'Mail '.$uid, 'date' => 'Tue, 29 Dec 2026 10:00:00 +0600', 'message_id' => '<'.$uid.'@x>', 'seen' => 0, 'flagged' => 0],
                explode(',', $sequence));
        }

        function imap_fetchstructure(object $imap, int $message_num, int $flags = 0): object|false
        {
            return new \stdClass;
        }

        function imap_mime_header_decode(string $string): array|false
        {
            return [(object) ['charset' => 'default', 'text' => $string]];
        }

        function imap_rfc822_parse_adrlist(string $string, string $default_hostname): array
        {
            return [(object) ['mailbox' => 'karim', 'host' => 'example.com', 'personal' => 'Karim']];
        }

        function imap_close(object $imap, int $flags = 0): bool
        {
            return true;
        }

        function imap_errors(): array|false
        {
            return false;
        }

        function imap_alerts(): array|false
        {
            return false;
        }
    }
}

namespace Tests\Feature\Modules\Mail {
    use App\Modules\Mail\Models\MailAccount;
    use App\Modules\Mail\Services\ImapMailServer;
    use App\Modules\Mail\Services\ImapStub;
    use Tests\TestCase;

    /**
     * ⭐ ইনবক্সের তালিকা আসে, নতুনটা আগে।
     *
     * ⛔ `imap_sort()`-এর তৃতীয় ঘর PHP 8-এ bool; কোড দিত `1`, আর ফাইলটা strict_types — আসল মেইলবক্স জুড়লেই তালিকা প্রতিবার
     * TypeError দিত। সব পরীক্ষা নকল সার্ভারে চলে, তাই কেউ দেখেনি (PHPStan-এর পুরনো তালিকা থেকে ধরা, ২৯ ডিসেম্বর ২০২৬)।
     */
    final class TheInboxListAsksImapWithTheRightTypesTest extends TestCase
    {
        protected function setUp(): void
        {
            parent::setUp();

            if (extension_loaded('imap')) {
                $this->markTestSkipped('The real imap extension is here; the stand-ins are for machines without it.');
            }

            ImapStub::$on = true;
        }

        protected function tearDown(): void
        {
            if (class_exists(ImapStub::class, false)) {
                ImapStub::$on = false;
            }

            parent::tearDown();
        }

        public function test_the_list_comes_newest_first(): void
        {
            // ⓘ সংখ্যার ঠিকানা — নাম খোঁজার নেট লাগে না
            $account = (new MailAccount)->forceFill(['email' => 'b@adi.test', 'imap_host' => '8.8.8.8', 'imap_port' => 993, 'imap_secure' => 'ssl']);

            $page = (new ImapMailServer)->list($account, 'INBOX', 1, 20);

            $this->assertSame(2, $page['total']);
            $this->assertSame([2, 1], array_column($page['items'], 'uid'), '⛔ নতুন মেইল আগে নয়।');
            $this->assertSame('karim@example.com', $page['items'][0]['fromEmail']);
            $this->assertSame([SORTARRIVAL, true, 'ALL'], ImapStub::$sorted);
        }
    }
}
