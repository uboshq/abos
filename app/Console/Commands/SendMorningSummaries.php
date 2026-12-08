<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Models\MorningMail;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Notifications\MorningSummaryMail;
use App\Modules\SalesIntel\Services\MorningSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সেলস ইন্টেলিজেন্সের রোজ সকালের সারাংশ — পরিকল্পনার গ-১০ (নমুনা v6: "রোজ সকালে ইমেইলে সারাংশ"; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ১৫ মিনিটে একবার দেখে: যে কোম্পানিতে সুইচ চালু (`sales_intel.morning_mail`) আর সময় পেরিয়েছে (`sales_intel.morning_mail_at`,
 *   ডিফল্ট 07:30), তার দলের AM থেকে উপরের প্রতিটা চালু মানুষ — লগইন আর ইমেইল থাকলে — গতকালের সারাংশ পান, নিজের দলের।
 * ⓘ দিন + মানুষ একবারই ([[MorningMail]]); এক কোম্পানি বা এক মানুষের ভুল অন্যদের থামায় না।
 */
final class SendMorningSummaries extends Command
{
    protected $signature = 'abos:si-morning-mail {--date= : কোন দিনের সারাংশ (Y-m-d); না দিলে গতকাল}';

    protected $description = 'Send the Sales Intelligence morning summary to AMs and above';

    public function handle(MorningSummary $summary, SettingsService $settings): int
    {
        $sent = 0;
        foreach (Company::query()->where('is_active', true)->orderBy('id')->get(['id', 'name_en', 'name_bn']) as $company) {
            try {
                $sent += (int) CompanyContext::forCompany((int) $company->id, fn () => $this->company($company, $summary, $settings));
            } catch (Throwable $e) {
                report($e);
                $this->error('company #'.$company->id.' failed');
            }
        }
        $this->line('morning summaries sent: '.$sent);

        return self::SUCCESS;
    }

    private function company(Company $company, MorningSummary $summary, SettingsService $settings): int
    {
        if (! (bool) $settings->get('sales_intel.morning_mail', false)) {
            return 0;
        }
        $at = (string) $settings->get('sales_intel.morning_mail_at', '07:30');
        if ($this->option('date') === null && now()->format('H:i') < (preg_match('/^\d{2}:\d{2}$/', $at) === 1 ? $at : '07:30')) {
            return 0;
        }
        $day = $this->option('date') ? Carbon::parse((string) $this->option('date'))->startOfDay() : Carbon::yesterday();

        $sent = 0;
        $members = TeamMember::query()->where('is_active', true)->where('position', '!=', 'sr')->whereNotNull('user_id')->orderBy('id')->get();
        foreach ($members as $member) {
            if (MorningMail::query()->where('team_member_id', $member->id)->whereDate('for_date', $day->toDateString())->exists()) {
                continue;
            }
            $user = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($company->id))->find((int) $member->user_id);
            if ($user === null || (string) $user->email === '') {
                continue;
            }
            try {
                $locale = in_array($user->locale, ['bn', 'en'], true) ? (string) $user->locale : 'bn';
                $name = (string) (($locale === 'bn' ? $company->name_bn : null) ?: $company->name_en);
                $user->notify(new MorningSummaryMail($summary->for($member, $day), $name, $locale));
                MorningMail::query()->create(['team_member_id' => $member->id, 'user_id' => $user->id, 'for_date' => $day->toDateString()]);
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }
}
