<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Services\ExportDesk;
use App\Models\ExportFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * ⭐ বড় তালিকার ফাইল — এক টুকরো করে ([[ExportDesk::work()]])।
 *
 * ⓘ সারি প্রতি মিনিটে ৫০ সেকেন্ড চলে, তাই গোটা ফাইল এক কাজে নয়: প্রতিবার কয়েক পাতা তুলে জায়গা লিখে রাখে, তারপর নিজেকে আবার
 *   সারিতে দেয়। মাঝে বিজ্ঞপ্তি আর SMS-ও যেতে পারে।
 */
final class BuildExportFile implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    // ⓘ `retry_after` ৯০ সেকেন্ডের নিচে — নাহলে একই টুকরো দুবার চলত
    public int $timeout = 80;

    public function __construct(public readonly int $exportFileId) {}

    public function handle(ExportDesk $desk): void
    {
        if ($desk->work($this->exportFileId)) {
            self::dispatch($this->exportFileId);
        }
    }

    public function failed(?Throwable $e): void
    {
        $file = ExportFile::acrossAllCompanies()->find($this->exportFileId);

        if ($file !== null) {
            app(ExportDesk::class)->fail($file, 'broken');
        }
    }
}
