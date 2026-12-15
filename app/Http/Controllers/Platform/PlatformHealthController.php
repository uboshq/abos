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
    public function __invoke(\Illuminate\Http\Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬) — ব্যাকআপের তালিকা অবস্থা আর তারিখে ছাঁকা যায়
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => BackupRun::query()->withoutGlobalScopes()->when($term, fn ($q, $t) => $q->where('error', 'like', "%{$t}%")),
            [
                \App\Core\ListFilter\Columns::is('status', __('platform.bill.status'), 'status', ['success' => 'success', 'failed' => 'failed', 'running' => 'running']),
                \App\Core\ListFilter\Columns::between(__('platform.activity.when'), 'started_at'),
            ],
            ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']],
        );
        $runs = $query->paginate(10)->withQueryString();
        $path = (string) config('abos.backup.path');
        $disk = @disk_free_space(base_path()) ?: null;
        $total = @disk_total_space(base_path()) ?: null;

        return $this->page('health', [
            'runs' => $runs, 'filters' => $filters,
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
