<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\VisitRecommendation;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৬১ — খোলা পরামর্শের খবর (ServiceTitan-এর "unsold recommendations follow-up"): সোমবার সকালে মাঠের ব্যবস্থাপকদের —
 *   কয়টা পরামর্শ ৭ দিনের বেশি খোলা পড়ে আছে আর তাদের আনুমানিক দামের মোট; লিংক পরামর্শের তালিকায় (ফাঁক ৩৫৪)।
 *   ⓘ কোম্পানির সুইচ `service.field.recommendation_notice` (ডিফল্ট বন্ধ); একই দিনে দুবার নয়।
 */
final class ServiceRecommendationsOpen extends Command
{
    protected $signature = 'service:recommendations-open';

    protected $description = 'Tell field managers how many technician recommendations are still unsold after a week (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.field.recommendation_notice', false)) {
                    return;
                }
                $open = VisitRecommendation::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('state', VisitRecommendation::OPEN)
                    ->where('created_at', '<', Carbon::now()->subDays(7))->get(['id', 'est_amount']);
                if ($open->isEmpty()) {
                    return;
                }
                $sum = $open->reduce(fn (string $s, VisitRecommendation $r): string => bcadd($s, (string) ($r->est_amount ?? '0'), 2), '0');
                $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                    ->filter(fn (User $u): bool => $u->can('service.field.manage'));
                foreach ($users as $user) {
                    try {
                        $notify->send($user, 'service.recommendations_open',
                            (string) __('service::notify.recommendations_open_title', ['n' => $open->count()]),
                            (string) __('service::notify.recommendations_open_body', ['n' => $open->count(), 'amount' => \App\Core\Support\Money::format($sum)]),
                            route('service.recommendation.index'),
                            key: 'service:recommendations_open:'.$user->id.':'.Carbon::today()->toDateString());
                        $told++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
        }
        $this->info("told={$told}");

        return self::SUCCESS;
    }
}
