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
        $warned = 0;
        $suspended = 0;
        $before = \App\Core\Platform\Models\PlatformSetting::int('remind_before_days');
        $after = \App\Core\Platform\Models\PlatformSetting::int('remind_after_days');
        $warnAt = \App\Core\Platform\Models\PlatformSetting::int('warn_after_days');
        $suspendAt = \App\Core\Platform\Models\PlatformSetting::int('suspend_after_days');
        $autoSuspend = \App\Core\Platform\Models\PlatformSetting::get('auto_suspend') === '1';
        foreach (PlatformInvoice::query()->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY])->with('company')->get() as $invoice) {
            $lateDays = (int) $invoice->due_on->diffInDays($day, false);
            if ($before > 0 && $invoice->due_on->isSameDay($day->copy()->addDays($before))) {
                $soon += $notifier->send($invoice, 'due_soon') > 0 ? 1 : 0;
            } elseif ($lateDays >= $after && $lateDays < max($warnAt, $after + 1)) {
                $late += $notifier->send($invoice, 'overdue') > 0 ? 1 : 0;
            }
            // ⭐ বকেয়ার ধাপ — শেষ সতর্কতা → (চালু থাকলে) স্থগিত; দিনগুলো প্ল্যাটফর্ম সেটিংয়ে (পরিকল্পনা ধাপ C)
            if ($warnAt > 0 && $lateDays >= $warnAt && $invoice->dunning_level < 1) {
                $notifier->send($invoice, 'warning');
                $invoice->forceFill(['dunning_level' => 1])->save();
                \App\Core\Platform\Models\PlatformEvent::write(null, $invoice->company_id, 'dunning', $invoice->number, '0', '1', __('platform.bill.dunning_warned', ['days' => $lateDays]));
                $warned++;
            }
            if ($autoSuspend && $suspendAt > 0 && $lateDays >= $suspendAt && $invoice->dunning_level < 2 && $invoice->company?->platform_status === 'active') {
                app(\App\Core\Platform\PlatformDesk::class)->move($invoice->company, 'suspended', __('platform.bill.dunning_suspended', ['no' => $invoice->number, 'days' => $lateDays]), null);
                $invoice->forceFill(['dunning_level' => 2])->save();
                $suspended++;
            }
        }

        $this->info(sprintf('bills made %d · due-soon %d · overdue %d · warned %d · suspended %d', count($made), $soon, $late, $warned, $suspended));

        return self::SUCCESS;
    }
}
