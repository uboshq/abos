<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\StorageUsage;
use App\Models\Company;
use Illuminate\Console\Command;

/**
 * ⭐ প্রতিটা কোম্পানির স্টোরেজ ডিস্ক থেকে আবার গোনা (মালিক, ২০ ডিসেম্বর ২০২৬; [[StorageUsage::recount()]])।
 *
 * ⓘ চলতি মোট প্রতিটা জমায় বাড়ে; কিন্তু কোনো জমা লেনদেনে ফিরে গেলে, বা কেউ হাতে ফাইল সরালে মোটটা ডিস্কের সঙ্গে মেলে না —
 *   এটা ডিস্কের `attachments/{company}` ঘুরে আসল মাপ বসায়। ⓘ নিজে থেকে চলে না — যখন দরকার, হাতে।
 */
class StorageRecount extends Command
{
    protected $signature = 'abos:storage-recount
        {--company= : কেবল একটা কোম্পানির কোড, খালি হলে সবগুলো}';

    protected $description = 'প্রতিটা কোম্পানির ফাইল কত জায়গা নিল, ডিস্ক থেকে আবার গোনে';

    public function handle(): int
    {
        $companies = Company::query()->withoutGlobalScopes()
            ->when($this->option('company'), fn ($q, $code) => $q->where('code', $code))
            ->orderBy('code')
            ->get();

        if ($companies->isEmpty()) {
            $this->error('কোনো কোম্পানি পাওয়া যায়নি।');

            return self::FAILURE;
        }

        foreach ($companies as $company) {
            $bytes = StorageUsage::recount($company);
            $max = StorageUsage::max($company);
            $this->line($company->code.': '.StorageUsage::human($bytes).($max === null ? '' : ' / '.StorageUsage::human($max)));
        }

        return self::SUCCESS;
    }
}
