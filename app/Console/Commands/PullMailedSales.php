<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\SalesIntel\Services\Connect\Inbox\ImapSalesInbox;
use App\Modules\SalesIntel\Services\Connect\MailedSales;
use Illuminate\Console\Command;

/**
 * ⭐ ইমেইলে আসা বিক্রয়ের ফাইল টানা — পরিকল্পনার গ-৭ (নমুনা v6: "ইমেইল আসার 2 মিনিটে")।
 *
 * ⓘ দুই মিনিটে একবার; সার্ভারে ইনবক্স বসানো না থাকলে (`SI_INBOX_HOST` ফাঁকা) কিছুই করে না।
 * ⓘ প্রতিটা মেইল নিজের সংযোগের কোম্পানির ঘরে; এক মেইলের ভুল অন্যটাকে থামায় না ([[MailedSales::pull()]])।
 */
final class PullMailedSales extends Command
{
    protected $signature = 'abos:sales-mail {--limit=50 : এক টানায় বড়জোর কয়টা মেইল}';

    protected $description = 'Read sales files mailed to the Sales Intelligence inbox';

    public function handle(MailedSales $mailed): int
    {
        if (! ImapSalesInbox::configured()) {
            $this->line('Sales inbox is not set up on this server (SI_INBOX_HOST) — nothing to do.');

            return self::SUCCESS;
        }
        $t = $mailed->pull(new ImapSalesInbox, max(1, (int) $this->option('limit')));
        $this->line(sprintf('read %d: landed %d, waiting %d, stopped %d, returned %d', $t['read'], $t['landed'], $t['waiting'], $t['stopped'], $t['refused']));

        return self::SUCCESS;
    }
}
