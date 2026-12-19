<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Booking\Contracts\ReminderSource;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বুকিং ইঞ্জিনের মনে-করানোর ঘড়ি — প্রতি ১৫ মিনিটে; প্রতিটা বুকিং একবারই ([[ReminderSource]])।
 * ⓘ কোনো মডিউল দরজা না বাঁধলে কিছুই করে না; SMS যায় কোম্পানির নিজের SMS-সারিতে।
 */
final class BookingRemind extends Command
{
    protected $signature = 'booking:remind';

    protected $description = 'Booking engine: queue one reminder SMS for each confirmed booking inside its reminder window';

    public function handle(): int
    {
        if (! app()->bound(ReminderSource::class)) {
            $this->info('no reminder source bound');

            return self::SUCCESS;
        }

        $sent = 0;
        $now = CarbonImmutable::now('UTC');
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent, $now): void {
                $source = app(ReminderSource::class);
                foreach ($source->due($now) as $row) {
                    // ⛔ আগে দাগ, তারপর SMS — অন্য রান আগে দাগ দিয়ে থাকলে এটা বাদ (দুবার SMS নয়)
                    $queued = DB::transaction(function () use ($source, $row, $now): bool {
                        if (! $source->markReminded($row['id'], $now)) {
                            return false;
                        }
                        // a source with its own road (Beauty: approved WhatsApp template) tries it first; else SMS as before
                        if (! ($source instanceof \App\Core\Engines\Booking\Contracts\SendsItsOwnReminders && $source->sendItself($row))) {
                            app(SmsOutboxService::class)->queue($row['phone'], $row['body'], 'booking_reminder', $row['id']);
                        }

                        return true;
                    });
                    $sent += $queued ? 1 : 0;
                }
            });
        }
        $this->info("reminders: {$sent}");

        return self::SUCCESS;
    }
}
