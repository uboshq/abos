<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩ (১৯ ডিসেম্বর ২০২৬) — অখুশি গ্রাহকের খবর ম্যানেজারের কাছে, তখনই
 *   (ServiceTitan / Zendesk-এর "detractor alert": কম নম্বর দেওয়া গ্রাহককে দ্রুত ফোন করলে তাঁকে ধরে রাখা যায়)।
 *   ⛔ আগে নম্বর কেবল জমা থাকত — কেউ রিপোর্ট না খুললে জানত না।
 *
 * ⓘ সীমা সেটিং `service.csat.alert_below` (ডিফল্ট ২: ১ বা ২ তারা হলে খবর; ০ = বন্ধ)। খবর যায় `service.settings.manage`
 *   যাঁদের আছে তাঁদের কাছে, `can()` ধরে ([[SlaWatch]]-এর একই নিয়ম)। এক কাজে একবারই (key)।
 */
final class UnhappyCustomer
{
    public function __construct(private readonly SettingsService $settings, private readonly NotificationService $notify) {}

    public function heard(JobCard $job): void
    {
        $below = (int) $this->settings->get('service.csat.alert_below', 2);
        if ($below <= 0 || $job->csat_score === null || (int) $job->csat_score > $below) {
            return;
        }

        $title = __('service::notify.csat_low', ['no' => $job->document_no, 'score' => (int) $job->csat_score, 'name' => $job->customer_name, 'phone' => $job->customer_phone]);
        $url = Route::has('service.job.show') ? route('service.job.show', ['job' => $job->id]) : null;

        User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->get()->filter(fn (User $u): bool => $u->can('service.settings.manage'))
            ->each(fn (User $u) => $this->notify->send($u, 'service.csat_low', $title, $job->csat_note, $url,
                priority: 'high', key: 'svc-csat:'.$job->id, about: $job));
    }
}
