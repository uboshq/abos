<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Services\Connect\GoogleSheet;
use Illuminate\Console\Command;
use Throwable;

/**
 * ⭐ Google Sheet থেকে বিক্রয় টানা — মালিক, ৭ ডিসেম্বর ২০২৬ ("গুগল শিট থেকে … ডাটা কানেক্ট করে নিতে পারে যাতে")।
 *
 * ⓘ ১৫ মিনিটে একবার: শিটের লিংকওয়ালা প্রতিটা চালু সংযোগ (বাতিল নয়, সম্মতি আছে বা লাগে না) — প্রতিটা তার নিজের কোম্পানির ঘরে।
 * ⓘ এক সংযোগের ভুল অন্যটাকে থামায় না; ফল সংযোগের `sheet_status`-এ ([[GoogleSheet::sync()]])।
 */
final class SyncSalesSheets extends Command
{
    protected $signature = 'abos:sales-sheets {--key= : কেবল এই সংযোগ (id)}';

    protected $description = 'Pull sales rows from the Google Sheets linked to Sales Intelligence connections';

    public function handle(GoogleSheet $sheets): int
    {
        $keys = ApiKey::acrossAllCompanies()->whereNotNull('sheet_url')->whereNull('revoked_at')->whereIn('consent', ['none', 'granted'])
            ->when($this->option('key'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('id')->get();

        foreach ($keys as $key) {
            if (! $key instanceof ApiKey) {
                continue;
            }
            try {
                CompanyContext::set((int) $key->company_id);
                $s = $sheets->sync($key);
                $this->line(sprintf('#%d %s: landed %d, waiting %d, stopped %d, changed %d%s', $key->id, $key->name, $s['landed'], $s['waiting'],
                    count($s['stopped']), count($s['changed']), $s['error'] ? ' — '.$s['error'] : ''));
            } catch (Throwable $e) {
                report($e);
                $this->error('#'.$key->id.' failed');
            }
        }

        return self::SUCCESS;
    }
}
