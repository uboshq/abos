<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Crm\Models\ReportSubscription;
use App\Modules\Crm\Models\SavedReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৩ — রাখা রিপোর্ট নিজে থেকে আসে, যিনি নিয়েছেন কেবল তাঁর কাছে, তাঁর নিজের দেখার দেয়ালে।
 *
 * ⓘ ঘড়ি ([[CrmClock]], পাঁচ মিনিটে) দেখে কোনটার সময় হল: দিনে একবার, সপ্তাহের নেওয়ার দিনে, বা মাসের নেওয়ার তারিখে
 *   (২৮-এর পরে নয়), নির্দিষ্ট ঘণ্টার পরে, আজ এখনো না গেলে। খবরে সারির সংখ্যা (আগের বারের পাশে) আর টাকার যোগফল, আর
 *   রিপোর্টটা খোলার লিংক — বিজ্ঞপ্তির একই পথে, একই দিনে দু'বার নয় (idempotency চাবি)।
 * ⛔ রিপোর্ট চলে প্রাপকের নামে — ঘড়িতে কেউ ঢোকা থাকেন না, তাই চলার সময়টুকু প্রাপককেই "ঢোকা" ধরা হয়, তারপর ফেরানো;
 *   নইলে শাখার পাহারা ([[ScopedToUserBranch]]) চলত না আর সব শাখা দেখা যেত।
 * ⛔ দেখা হারালে (রিপোর্ট আর দেখেন না, চাবি নেই, মানুষ বন্ধ) থামে, কারণ লেখা থাকে।
 */
final class ReportSubscriptions
{
    public function __construct(
        private readonly ReportBuilder $builder,
        private readonly NotificationService $notifications,
    ) {}

    /** নিজের জন্য নেওয়া, বদলানো বা ('off') থামানো */
    public function choose(User $user, int $reportId, string $frequency, ?CarbonImmutable $today = null): ?ReportSubscription
    {
        $today ??= CarbonImmutable::today();
        $report = $this->builder->savedFor($user)->findOrFail($reportId);
        if ($frequency !== 'off' && ! in_array($frequency, ReportSubscription::FREQUENCIES, true)) {
            throw new InvalidArgumentException(__('crm::builder.every_bad'));
        }

        return DB::transaction(function () use ($user, $report, $frequency, $today): ?ReportSubscription {
            SavedReport::query()->whereKey($report->id)->lockForUpdate()->first();
            $row = ReportSubscription::query()->where('report_id', $report->id)->where('user_id', $user->id)->first();
            if ($frequency === 'off') {
                $row?->delete();

                return null;
            }
            $row ??= new ReportSubscription(['company_id' => CompanyContext::id(), 'report_id' => $report->id, 'user_id' => $user->id]);
            $row->fill([
                'frequency' => $frequency,
                'weekday' => $frequency === 'weekly' ? $today->dayOfWeekIso : null,
                'monthday' => $frequency === 'monthly' ? min(28, $today->day) : null,
                'hour' => 8,
                'is_active' => true,
                'stopped_because' => null,
            ])->save();

            return $row;
        });
    }

    /** ঘড়ির কাজ — সময় হওয়া খবরগুলো পাঠানো; ফেরত: কয়টা গেল */
    public function sendDue(int $companyId, CarbonImmutable $now): int
    {
        $sent = 0;
        ReportSubscription::query()->where('company_id', $companyId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('last_sent_on')->orWhere('last_sent_on', '<', $now->toDateString()))
            ->orderBy('id')->limit(500)->get()
            ->filter(fn (ReportSubscription $s) => $this->isDue($s, $now))
            ->each(function (ReportSubscription $s) use ($now, &$sent): void {
                $sent += $this->sendOne($s, $now) ? 1 : 0;
            });

        return $sent;
    }

    public function isDue(ReportSubscription $s, CarbonImmutable $now): bool
    {
        if ($now->hour < $s->hour || ($s->last_sent_on !== null && $s->last_sent_on->toDateString() >= $now->toDateString())) {
            return false;
        }

        return match ($s->frequency) {
            'daily' => true,
            'weekly' => $now->dayOfWeekIso === (int) $s->weekday,
            'monthly' => $now->day === (int) $s->monthday,
            default => false,
        };
    }

    private function sendOne(ReportSubscription $s, CarbonImmutable $now): bool
    {
        $user = User::query()->find($s->user_id);
        if ($user === null || ! $user->is_active) {
            return $this->stop($s, 'person_off');
        }
        $report = SavedReport::query()->whereKey($s->report_id)->first();
        if ($report === null) {
            return $this->stop($s, 'report_gone');
        }

        $before = Auth::user();
        Auth::setUser($user);
        try {
            if (! $this->builder->savedFor($user)->whereKey($report->id)->exists()) {
                return $this->stop($s, 'report_hidden');
            }
            try {
                $settings = $this->builder->clean((array) $report->settings, $user);
            } catch (InvalidArgumentException) {
                return $this->stop($s, 'no_key');
            }
            $totals = $this->builder->totals($settings, $user);
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            if ($before !== null) {
                Auth::setUser($before);
            } else {
                Auth::forgetGuards();
            }
        }

        $count = (int) $totals['count'];
        $total = $totals['total'] !== null ? (string) $totals['total'] : null;
        $body = __('crm::builder.every_body', [
            'count' => $count,
            'before' => $s->last_count !== null ? __('crm::builder.every_before', ['n' => $s->last_count]) : '',
            'total' => $total !== null ? __('crm::builder.every_total', ['total' => Money::format($total)]) : '',
        ]);
        $this->notifications->send($user, 'crm.report_ready', __('crm::builder.every_title', ['name' => $report->name]), trim($body),
            route('crm.builder.open', $report->id), key: 'crm.report:'.$s->id.':'.$now->toDateString());
        $s->forceFill(['last_sent_on' => $now->toDateString(), 'last_count' => $count, 'last_total' => $total])->save();

        return true;
    }

    private function stop(ReportSubscription $s, string $why): bool
    {
        $s->forceFill(['is_active' => false, 'stopped_because' => $why])->save();

        return false;
    }
}
