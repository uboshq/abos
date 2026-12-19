<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Retention\Contracts\RetentionSource;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Console\Command;

/**
 * ⭐ গ্রাহক ধরে রাখার ঘড়ি — প্রতি ঘণ্টায় নিজে-চলা ধরনগুলো (মতামত, আবার বুকিং, শুভেচ্ছা), প্রতিটা কোম্পানিতে ([[RetentionEngine]])।
 * ⓘ কোনো মডিউল উৎস না দিলে (bindings) কিছুই করে না; ধরন কোম্পানি চালু না করলে কিছু যায় না; প্রতিটা চাবি একবারই, তাই দুবার চললেও ক্ষতি নেই।
 */
final class RetentionRun extends Command
{
    protected $signature = 'retention:run';

    protected $description = 'Retention engine: ask for reviews after visits, remind to rebook, greet birthdays and anniversaries (only kinds the company turned on; SMS through the outbox, promotions only with consent)';

    public function handle(): int
    {
        if (! app()->bound(RetentionSource::class)) {
            $this->info('no retention source bound');

            return self::SUCCESS;
        }

        $tally = [];
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            // ⓘ এক কোম্পানির (বা এক ধরনের) ভুলে বাকিরা থামে না (abos-64-এর review ৬) — ভুল report()-এ
            try {
                CompanyContext::forCompany((int) $companyId, function () use (&$tally): void {
                    $engine = app(RetentionEngine::class);
                    foreach (RetentionEngine::AUTOMATIC as $kind) {
                        try {
                            foreach ($engine->run($kind) as $outcome => $n) {
                                $tally[$kind.'.'.$outcome] = ($tally[$kind.'.'.$outcome] ?? 0) + $n;
                            }
                        } catch (\Throwable $e) {
                            report($e);
                            $tally[$kind.'.failed'] = ($tally[$kind.'.failed'] ?? 0) + 1;
                        }
                    }
                });
            } catch (\Throwable $e) {
                report($e);
                $tally['company.failed'] = ($tally['company.failed'] ?? 0) + 1;
            }
        }
        $this->info($tally === [] ? 'nothing to send' : json_encode($tally, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
