<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\Backup\BackupSeal;
use Illuminate\Console\Command;
use Throwable;

/**
 * বাইরের ব্যাকআপ কপির তালার চাবি ([[BackupSeal]]; ৩১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চাবি বসানো থাকলে কেবল তার চিহ্ন দেখায়, চাবি নয়। ⛔ আর তখন নতুন চাবি বানায় না — বদলালে আগের কপিগুলো আর খুলত না।
 */
final class BackupKey extends Command
{
    protected $signature = 'abos:backup-key';

    protected $description = 'A new key for the lock on backup copies that leave the server, or the mark of the one in use';

    public function handle(BackupSeal $seal): int
    {
        if ($seal->isOn()) {
            try {
                $this->info(__('backup::message.lock_on', ['mark' => $seal->keyMark()]));
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $this->line('ABOS_BACKUP_KEY='.BackupSeal::newKey());
        $this->warn(__('backup::message.lock_keep_the_key'));

        return self::SUCCESS;
    }
}
