<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\ExportDesk;
use Illuminate\Console\Command;

/** ⭐ পেছনে তৈরি তালিকার ফাইল সাত দিন পরে মোছা ([[ExportDesk::prune()]])। ⓘ কে কী নামালেন সেই খাতা (`export_log`) থাকে। */
final class ExportsPrune extends Command
{
    protected $signature = 'abos:exports-prune';

    protected $description = 'Delete list files built in the background once their seven days are over';

    public function handle(ExportDesk $desk): int
    {
        $this->info('deleted: '.$desk->prune());

        return self::SUCCESS;
    }
}
