<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\Billing\BillNotifier;
use App\Core\Platform\Billing\PlatformBilling;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Platform\PlatformRole;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ মাস শেষের বিল, রোজ একবার (মালিক, ১৫ ডিসেম্বর ২০২৬ রাত) — কেবল ভাড়ার ইনস্টলে ([[PlatformRole::enabled()]])।
 * ১) এই মাসের বিল যার হয়নি তার বানানো (১ তারিখে, বা সার্ভার বন্ধ থাকলে পরের দিন) → ইমেইল + ভয়েস "নতুন বিল"।
 * ২) শেষ তারিখের ৩ দিন আগে "শেষ তারিখ আসছে"; ৩ দিন পরে "পেরিয়েছে" — ইমেইল + ভয়েস। একই খবর দুবার নয়।
 */
final class PlatformBills extends Command
{
    protected $signature = 'platform:bills {--date= : এই দিন ধরে (YYYY-MM-DD)} {--dry : কেবল দেখাও, বানিও না}';

    protected $description = 'Platform: issue this month\'s company bills and send email + voice notices';

    public function handle(PlatformBilling $billing, BillNotifier $notifier): int
    {
        if (! PlatformRole::enabled()) {
            $this->line('platform off — nothing to bill');

            return self::SUCCESS;
        }
        $day = $this->option('date') ? Carbon::parse((string) $this->option('date'))->startOfDay() : today();

        if ($this->option('dry')) {
            foreach (\App\Models\Company::query()->where('platform_status', 'active')->with('platformPlan')->get() as $c) {
                $b = $billing->preview($c, $day);
                $this->line($c->code.' '.$b['total'].($billing->billable($c, $day) ? '' : ' (not this month)'));
            }

            return self::SUCCESS;
        }

        $made = $billing->issueAll($day);
        foreach ($made as $invoice) {
            $notifier->send($invoice, 'issued');
        }

        $soon = 0;
        $late = 0;
        foreach (PlatformInvoice::query()->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])->with('company')->get() as $invoice) {
            if ($invoice->due_on->isSameDay($day->copy()->addDays(3))) {
                $soon += $notifier->send($invoice, 'due_soon') > 0 ? 1 : 0;
            } elseif ($invoice->due_on->copy()->addDays(3)->lte($day)) {
                $late += $notifier->send($invoice, 'overdue') > 0 ? 1 : 0;
            }
        }

        $this->info(sprintf('bills made %d · due-soon notices %d · overdue notices %d', count($made), $soon, $late));

        return self::SUCCESS;
    }
}
