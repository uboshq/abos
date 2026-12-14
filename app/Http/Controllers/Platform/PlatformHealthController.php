<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Modules\Backup\Models\BackupRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * ⭐ সার্ভারের স্বাস্থ্য — শেষ ব্যাকআপ, যাচাই, ডিস্ক, পটভূমির কাজ, ব্যর্থ কাজ, সংস্করণ (পরিকল্পনা ধাপ B, ১৫ ডিসেম্বর ২০২৬)।
 * ⓘ কেবল দেখা — ব্যাকআপ নেওয়া/ফেরানো ব্যাকআপ মডিউলেই।
 */
final class PlatformHealthController extends PlatformController
{
    public function __invoke(): View
    {
        $this->authorizePlatform('view');

        $runs = BackupRun::query()->withoutGlobalScopes()->latest('id')->limit(10)->get();
        $path = (string) config('abos.backup.path');
        $disk = @disk_free_space(base_path()) ?: null;
        $total = @disk_total_space(base_path()) ?: null;

        return $this->page('health', [
            'runs' => $runs,
            'lastOk' => BackupRun::query()->withoutGlobalScopes()->where('status', 'success')->latest('id')->first(),
            'mirror' => filled(config('abos.backup.mirror')),
            'backupPath' => $path,
            'diskFree' => $disk, 'diskTotal' => $total,
            'failedJobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
            'recentFailed' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->latest('id')->limit(5)->get(['id', 'queue', 'failed_at', 'exception']) : collect(),
            'queued' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : null,
            'version' => (string) config('app.version', ''),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
        ]);
    }
}
